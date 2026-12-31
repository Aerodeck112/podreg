<?php

namespace Tests\Feature\Crm;

use App\Domain\Crm\LeadExport;
use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadPipeline;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Offers\OfferEditor;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class LeadPipelineTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    public function test_status_change_writes_activity_and_lost_requires_a_reason(): void
    {
        $user = $this->staff();
        $this->actingAs($user);
        $lead = $this->lead();
        $p = app(LeadPipeline::class);

        $p->changeStatus($lead, 'contacted');
        $this->assertSame(LeadStatus::Contacted, $lead->fresh()->status);
        $this->assertNotNull($lead->fresh()->first_response_at);
        $a = Activity::where('lead_id', $lead->id)->where('type', 'status')->latest('id')->first();
        $this->assertSame(['from' => 'new', 'to' => 'contacted'], $a->meta);
        $this->assertSame($user->id, $a->user_id);

        try {
            $p->changeStatus($lead, 'lost');
            $this->fail('lost without a reason must be refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lost_reason', $e->errors());
        }
        $this->assertSame(LeadStatus::Contacted, $lead->fresh()->status);

        $p->changeStatus($lead, 'lost', 'Buget insuficient');
        $this->assertSame('Buget insuficient', $lead->fresh()->lost_reason);
        $p->changeStatus($lead, 'contacted');
        $this->assertNull($lead->fresh()->lost_reason, 'reopening clears the lost reason');
    }

    public function test_priority_override_is_audited_and_does_not_touch_the_computed_score(): void
    {
        $this->actingAs($this->staff());
        $lead = $this->lead(['score' => 2, 'priority' => 'explore']);
        app(LeadPipeline::class)->overridePriority($lead, 'priority', 'Client recomandat');

        $lead->refresh();
        $this->assertSame('priority', $lead->effectivePriority());
        $this->assertSame('explore', $lead->priority);
        $this->assertSame(2, $lead->score);
        $audit = AuditLog::where('action', 'lead.priority_override')->first();
        $this->assertSame('priority', $audit->after['priority_override']);
        $this->assertSame('Client recomandat', $audit->after['why']);
        $this->assertTrue(Activity::where('lead_id', $lead->id)->where('type', 'priority')->exists());

        app(LeadPipeline::class)->overridePriority($lead, null);
        $this->assertSame('explore', $lead->fresh()->effectivePriority());
    }

    public function test_quarantine_release_queues_the_held_notifications_once_and_discard_sends_nothing(): void
    {
        $owner = $this->staff();
        Settings::set('crm.notification_emails', ['vanzari@example.test'], 'crm');
        $spam = $this->lead(['quarantine' => 'spam', 'assigned_to' => $owner->id]);
        $this->assertSame(0, OutboxMessage::count());

        app(LeadPipeline::class)->releaseFromQuarantine($spam);
        app(LeadPipeline::class)->releaseFromQuarantine($spam->fresh()); // second click
        $this->assertNull($spam->fresh()->quarantine);
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        $this->assertEqualsCanonicalizing(['vanzari@example.test', $owner->email], OutboxMessage::where('type', 'lead.internal_notification')->pluck('recipient')->all());

        $other = $this->lead(['quarantine' => 'spam', 'email' => 'bot@example.test']);
        $before = OutboxMessage::count();
        app(LeadPipeline::class)->discardSpam($other);
        $this->assertSoftDeleted($other);
        $this->assertSame($before, OutboxMessage::count());
    }

    public function test_documents_are_private_and_download_requires_an_authenticated_crm_user(): void
    {
        $this->isolatedDisk('local');
        $this->isolatedDisk('public');
        $this->actingAs($sales = $this->staff());
        $lead = $this->lead();
        $doc = app(LeadPipeline::class)->attachDocument($lead, UploadedFile::fake()->createWithContent('plan teren.pdf', "%PDF-1.4\nplan"), 'plan');

        $this->assertSame('local', $doc->disk);
        Storage::disk('local')->assertExists($doc->path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertStringNotContainsString('plan teren', $doc->path, 'stored under a random name');

        $this->get(route('crm.files.document', $doc))->assertOk()->assertHeader('Cache-Control');
        auth()->logout();
        $this->get(route('crm.files.document', $doc))->assertRedirect();
        $this->actingAs($this->staff('editor'));
        $this->get(route('crm.files.document', $doc))->assertForbidden();
        $this->assertNotNull($sales);
    }

    public function test_tasks_notes_assignment_and_next_action_land_in_the_timeline(): void
    {
        $this->actingAs($user = $this->staff());
        $lead = $this->lead();
        $p = app(LeadPipeline::class);
        $p->assign($lead, $user->id);
        $p->addNote($lead, 'A sunat, revine joi.');
        $task = $p->addTask($lead, 'Sună clientul', 'call', now()->addDay(), $user->id);
        $p->setNextAction($lead, 'Trimite oferta', now()->addDays(2));
        $p->completeTask($task);

        $this->assertSame($user->id, $lead->fresh()->assigned_to);
        $this->assertSame('done', $task->fresh()->status);
        $this->assertSame('Trimite oferta', $lead->fresh()->next_action);
        $this->assertGreaterThanOrEqual(5, Activity::where('lead_id', $lead->id)->count());
        $this->assertSame(1, $lead->notes()->count());
    }

    public function test_csv_export_needs_the_export_ability_is_audited_and_neutralises_formulas(): void
    {
        $this->lead(['name' => '=HYPERLINK("http://evil.example";"x")', 'email' => 'a@example.test']);
        $this->lead(['name' => 'Ana Popescu', 'email' => 'ana@example.test', 'quarantine' => 'spam']);

        $this->actingAs($this->staff('finance'));
        $this->get(route('crm.files.export.leads'))->assertForbidden();

        $this->actingAs($this->staff('sales'));
        $res = $this->get(route('crm.files.export.leads'))->assertOk();
        $csv = $res->getContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'a cell starting with = must be prefixed');
        $this->assertStringNotContainsString('ana@example.test', $csv, 'quarantined requests are not exported by default');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame(1, AuditLog::where('action', 'lead.export')->count());
        $this->assertSame("'+cmd|x", LeadExport::safe('+cmd|x'));
        $this->assertSame('-12.5', LeadExport::safe('-12.5'), 'plain numbers stay numbers');
        $this->assertSame(count(LeadExport::HEADERS), count(str_getcsv(explode("\n", trim($csv))[1], ';')) ?: count(LeadExport::HEADERS));
    }

    public function test_offer_editor_saves_lines_and_keeps_internal_cost_for_roles_that_cannot_see_it(): void
    {
        $this->actingAs($this->staff());
        $offer = $this->offer($this->standardLines(), ['vat_mode' => 'excluded', 'vat_rate_bp' => 2100, 'currency' => 'EUR']);
        $editor = app(OfferEditor::class);

        $asSales = $editor->formData($offer, false);
        $this->assertArrayNotHasKey('cost', $asSales['lines'][0], 'cost must not even reach the form state of a role without the right');
        $this->assertStringNotContainsString('12000', json_encode($asSales));
        $this->assertStringNotContainsString('120,00', json_encode($asSales));

        // sales edits a price, removes a line and adds one; a forged cost is ignored
        $asSales['lines'][0]['unit_price'] = '210,50';
        $asSales['lines'][0]['cost'] = '1';
        unset($asSales['lines'][2]);
        $asSales['lines'][] = ['id' => null, 'chapter' => 'Servicii', 'code' => 'SV-01', 'description' => 'Proiect tehnic', 'unit' => 'buc', 'qty' => '1', 'unit_price' => '1500', 'is_optional' => false, 'is_selected' => true];
        $asSales['discount_type'] = 'percent';
        $asSales['discount_percent'] = '10';
        $asSales['transport_amount'] = '250,00';
        $saved = $editor->save($offer, $asSales, false);

        $items = $saved->items()->get();
        $this->assertCount(4, $items);
        $this->assertSame(21050, $items[0]->unit_price_minor);
        $this->assertSame(12000, $items[0]->cost_minor, 'existing cost survives an edit by a role that cannot see it');
        $this->assertNull($items->firstWhere('code', 'SV-01')->cost_minor);
        // 12.5 × 210.50 = 2631.25; + 10000 + 2 × 1250.50 = 2501.00 + 1500 → 16632.25; −10% = 1663.23 (half-up) → 14969.02 + 250 = 15219.02; VAT 21% = 3195.99
        $this->assertSame(1663225, $saved->subtotal_minor);
        $this->assertSame(166323, $saved->discount_minor);
        $this->assertSame(319599, $saved->vat_minor);
        $this->assertSame(1521902 + 319599, $saved->total_minor);

        $asFinance = $editor->formData($saved->fresh(), true);
        $this->assertSame('120,00', $asFinance['lines'][0]['cost']);
        $asFinance['lines'][0]['cost'] = '130,00';
        $this->assertSame(13000, $editor->save($saved->fresh(), $asFinance, true)->items()->first()->cost_minor);
    }

    public function test_offer_editor_rejects_malformed_money_instead_of_guessing(): void
    {
        $this->actingAs($this->staff());
        $offer = $this->offer($this->standardLines());
        $data = app(OfferEditor::class)->formData($offer, false);
        $data['lines'][0]['unit_price'] = '1.234,56';

        $this->expectException(ValidationException::class);
        app(OfferEditor::class)->save($offer, $data, false);
    }

    public function test_same_contact_two_projects_are_linked(): void
    {
        $a = $this->lead();
        $b = $this->lead(['contact_id' => $a->contact_id]);
        $this->assertNotNull($a->contact_id);
        $this->assertSame([$b->id], Lead::where('contact_id', $a->contact_id)->where('id', '!=', $a->id)->pluck('id')->all());
    }

    public function test_public_form_intent_is_stored_and_unknown_values_are_dropped(): void
    {
        $in = app(LeadIntake::class);
        $a = $in->submit(new LeadSubmission(source: 'model_form', name: 'Ion Test', email: 'ion@example.test', idempotencyKey: 'i-1', intent: 'send_quote'));
        $b = $in->submit(new LeadSubmission(source: 'model_form', name: 'Ion Test', email: 'ion@example.test', idempotencyKey: 'i-2', intent: '<script>'));
        $this->assertSame('send_quote', $a->fresh()->intent);
        $this->assertNull($b->fresh()->intent);
    }
}
