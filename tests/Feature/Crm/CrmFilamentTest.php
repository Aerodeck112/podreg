<?php

namespace Tests\Feature\Crm;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Offers\OfferSender;
use App\Enums\LeadStatus;
use App\Filament\Pages\Crm\CrmSettings;
use App\Filament\Pages\Crm\ImportOffer;
use App\Filament\Pages\Crm\Kanban;
use App\Filament\Pages\Crm\Today;
use App\Filament\Resources\Crm\Catalog\Pages\ManageCatalogEntries;
use App\Filament\Resources\Crm\Contacts\Pages\ListContacts;
use App\Filament\Resources\Crm\Contracts\Pages\ListContracts;
use App\Filament\Resources\Crm\ContractTemplates\Pages\ManageContractTemplates;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Leads\Pages\CreateLead;
use App\Filament\Resources\Crm\Leads\Pages\ListLeads;
use App\Filament\Resources\Crm\Leads\Pages\ViewLead;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Filament\Resources\Crm\Offers\Pages\EditOffer;
use App\Filament\Resources\Crm\Offers\Pages\ListOffers;
use App\Filament\Resources\Crm\Offers\Pages\ViewOffer;
use App\Filament\Resources\Crm\Outbox\OutboxResource;
use App\Filament\Resources\Crm\Outbox\Pages\ListOutbox;
use App\Filament\Resources\Crm\Templates\Pages\ManageOfferTemplates;
use App\Http\Controllers\Crm\LegacyApiController;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OfferCatalogEntry;
use App\Models\OutboxMessage;
use App\Models\Task;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class CrmFilamentTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_sales_pages_load_for_sales_and_are_forbidden_for_a_role_without_crm_rights(): void
    {
        $lead = $this->lead();
        $offer = $this->offer($this->standardLines(), [], $lead);
        $pages = [
            [Today::class, []], [Kanban::class, []], [ListLeads::class, []], [ViewLead::class, ['record' => $lead->id]], [ListContacts::class, []],
            [ListOffers::class, []], [ViewOffer::class, ['record' => $offer->id]], [EditOffer::class, ['record' => $offer->id]], [ListOutbox::class, []],
            [ManageCatalogEntries::class, []], [ManageOfferTemplates::class, []], [ManageContractTemplates::class, []], [ListContracts::class, []], [ImportOffer::class, []],
        ];

        $this->actingAs($this->staff('sales'));
        foreach ($pages as [$class, $params]) {
            Livewire::test($class, $params)->assertOk();
        }

        $this->actingAs($this->staff('editor'));
        foreach ($pages as [$class, $params]) {
            Livewire::test($class, $params)->assertForbidden();
        }
    }

    public function test_settings_page_is_only_for_settings_managers_and_saves_audited_values(): void
    {
        $this->actingAs($this->staff('sales'));
        Livewire::test(CrmSettings::class)->assertForbidden();

        $this->actingAs($admin = $this->staff('admin'));
        Livewire::test(CrmSettings::class)->assertOk()
            ->set('data.default_assignee_id', $admin->id)
            ->set('data.notification_emails', ['Vanzari@Example.test'])
            ->set('data.offer_followup_days', 3)
            ->set('data.study_fee_min', '500')->set('data.study_fee_max', '1000,00')
            ->set('data.study_fee_confirmed', true)
            ->set('data.company.cui', 'RO00000000')
            ->call('save')->assertHasNoErrors();

        Settings::flush();
        $this->assertSame($admin->id, Settings::get('crm.default_assignee_id'));
        $this->assertSame(['vanzari@example.test'], Settings::get('crm.notification_emails'));
        $this->assertSame(3, Settings::get('crm.offer_followup_days'));
        $this->assertSame(100000, Settings::get('crm.study_fee_max_minor'));
        $this->assertTrue(Settings::get('crm.study_fee_confirmed'));
        $this->assertSame('RO00000000', Settings::get('company.cui'));
        $this->assertSame(1, AuditLog::where('action', 'crm.settings.updated')->count());

        Livewire::test(CrmSettings::class)->set('data.study_fee_min', '2000')->call('save')->assertHasErrors('data.study_fee_max');
        Settings::flush();
        $this->assertSame(50000, Settings::get('crm.study_fee_min_minor'));
    }

    public function test_legacy_token_is_shown_once_and_only_its_hash_is_stored(): void
    {
        $this->actingAs($this->staff('admin'));
        $page = Livewire::test(CrmSettings::class)->callAction('rotateToken');
        $token = $page->get('newToken');

        $this->assertSame(64, strlen($token));
        Settings::flush();
        $this->assertSame(hash('sha256', $token), Settings::get(LegacyApiController::TOKEN_SETTING));
        $this->assertDatabaseMissing('settings', ['value' => json_encode($token)]);
        $this->assertStringNotContainsString($token, (string) json_encode(AuditLog::all()->toArray()));
        $this->assertNull(Livewire::test(CrmSettings::class)->get('newToken'), 'a later visit cannot show the token again');
    }

    public function test_requests_from_contact_form_and_configurator_appear_in_the_list_and_spam_only_in_quarantine(): void
    {
        $intake = app(LeadIntake::class);
        $contact = $intake->submit(new LeadSubmission(source: 'contact', name: 'Maria Ionescu', email: 'maria@example.test', message: 'Bună ziua', privacyAcknowledged: true, idempotencyKey: 'c-1'));
        $config = $intake->submit(new LeadSubmission(source: 'configurator', name: 'Dan Pop', phone: '0700000001', sqm: '120', privacyAcknowledged: true, idempotencyKey: 'c-2'));
        $spam = $intake->submit(new LeadSubmission(source: 'contact', name: 'Bot', email: 'bot@example.test', suspectedSpam: true, idempotencyKey: 'c-3'));

        $this->actingAs($this->staff('sales'));
        Livewire::test(ListLeads::class)->assertCanSeeTableRecords([$contact, $config])->assertCanNotSeeTableRecords([$spam]);
        Livewire::test(ListLeads::class)->set('activeTab', 'spam')->assertCanSeeTableRecords([$spam])->assertCanNotSeeTableRecords([$contact]);
        Livewire::test(ListLeads::class)->filterTable('source', 'configurator')->assertCanSeeTableRecords([$config])->assertCanNotSeeTableRecords([$contact]);
        Livewire::test(ListLeads::class)->searchTable('Ionescu')->assertCanSeeTableRecords([$contact])->assertCanNotSeeTableRecords([$config]);

        // quarantine review from the list
        Livewire::test(ListLeads::class)->set('activeTab', 'spam')->callTableAction('notSpam', $spam);
        $this->assertNull($spam->fresh()->quarantine);
        $this->assertTrue(OutboxMessage::where('type', 'lead.client_confirmation')->where('recipient', 'bot@example.test')->exists());
    }

    public function test_export_button_is_visible_only_with_the_export_ability(): void
    {
        $this->actingAs($this->staff('sales'));
        Livewire::test(ListLeads::class)->assertActionVisible('export');
        $this->actingAs($this->staff('finance'));
        Livewire::test(ListLeads::class)->assertActionHidden('export');
    }

    public function test_manual_request_goes_through_intake_without_client_email(): void
    {
        $this->actingAs($user = $this->staff('sales'));
        Livewire::test(CreateLead::class)
            ->fillForm(['name' => 'Elena Țăran', 'phone' => '0722 000 111', 'email' => 'elena@example.test', 'locale' => 'ro', 'message' => 'A sunat pentru o cabană.'])
            ->call('create')->assertHasNoFormErrors();

        $lead = Lead::where('name', 'Elena Țăran')->firstOrFail();
        $this->assertSame('manual', $lead->source);
        $this->assertNotNull($lead->contact_id);
        $this->assertMatchesRegularExpression('/^[A-Z]+-\d{4}-\d+$/', $lead->reference);
        $this->assertNotNull($lead->assigned_to);
        $this->assertSame(0, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        $this->assertNotNull($user);
    }

    public function test_kanban_moves_a_card_with_activity_and_demands_a_reason_for_lost(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->lead();

        $page = Livewire::test(Kanban::class)->assertSee($lead->reference);
        foreach (LeadStatus::cases() as $s) {
            $page->assertSee($s->label());
        }
        $this->assertCount(9, LeadStatus::cases());

        $page->call('moveLead', $lead->id, 'qualified');
        $this->assertSame(LeadStatus::Qualified, $lead->fresh()->status);
        $this->assertTrue(Activity::where('lead_id', $lead->id)->where('type', 'status')->exists());

        $page->call('moveLead', $lead->id, 'lost');
        $this->assertSame(LeadStatus::Qualified, $lead->fresh()->status, 'not lost until a reason is given');
        $page->assertActionMounted('markLost')->setActionData(['lost_reason' => 'Buget insuficient'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(LeadStatus::Lost, $lead->fresh()->status);
        $this->assertSame('Buget insuficient', $lead->fresh()->lost_reason);

        $page->call('moveLead', $lead->id, 'nonsense');
        $this->assertSame(LeadStatus::Lost, $lead->fresh()->status);
    }

    public function test_kanban_is_read_only_for_a_role_that_can_only_view(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->staff('finance'));
        Livewire::test(Kanban::class)->assertOk()->call('moveLead', $lead->id, 'contacted')->assertForbidden();
        $this->assertSame(LeadStatus::New, $lead->fresh()->status);
    }

    public function test_lead_card_shows_the_whole_story_and_warns_when_nobody_owns_it(): void
    {
        $this->actingAs($user = $this->staff('sales'));
        $lead = $this->lead(['assigned_to' => null, 'score' => 7, 'priority' => 'priority', 'score_breakdown' => [['why' => 'Teren confirmat', 'points' => 2]],
            'utm' => ['utm_source' => 'google'], 'page_url' => 'https://podreg.test/case/', 'consents' => ['privacy' => ['at' => now()->toIso8601String(), 'version' => '2027-01']]]);
        $second = $this->lead(['contact_id' => $lead->contact_id]);
        $offer = $this->offer($this->standardLines(), [], $lead);

        $page = Livewire::test(ViewLead::class, ['record' => $lead->id])
            ->assertSee('Cererea nu are responsabil')
            ->assertSee('Teren confirmat')->assertSee('google')->assertSee('https://podreg.test/case/')
            ->assertSee($second->reference)->assertSee($offer->number)->assertSee('2027-01');

        $page->callAction('addNote', ['note' => 'Vrea ofertă până vineri.'])->assertSee('Vrea ofertă până vineri.');
        $page->callAction('addTask', ['title' => 'Sună pentru detalii', 'type' => 'call', 'due_at' => now()->addHour()->toDateTimeString(), 'user_id' => $user->id])->assertSee('Sună pentru detalii');
        $page->call('completeTask', Task::where('lead_id', $lead->id)->value('id'));
        $this->assertSame('done', Task::where('lead_id', $lead->id)->value('status'));

        $page->callAction('assign', ['assigned_to' => $user->id])->assertDontSee('Cererea nu are responsabil');
        $page->callAction('priority', ['priority_override' => 'explore', 'why' => 'Doar se informează'])->assertSee('corectat manual');
        $this->assertSame(1, AuditLog::where('action', 'lead.priority_override')->count());

        Livewire::test(ViewLead::class, ['record' => $lead->id])->callAction('changeStatus', ['status' => 'lost'])->assertHasActionErrors(['lost_reason']);
        $this->assertNotSame(LeadStatus::Lost, $lead->fresh()->status);
        $page->callAction('changeStatus', ['status' => 'lost', 'lost_reason' => 'A ales alt furnizor'])->assertHasNoActionErrors();
        $this->assertSame('A ales alt furnizor', $lead->fresh()->lost_reason);

        $page->callAction('addDocument', ['kind' => 'plan', 'file' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nx")]);
        $doc = $lead->documents()->first();
        $this->assertNotNull($doc);
        Storage::disk('local')->assertExists($doc->path);
    }

    public function test_create_offer_from_the_lead_card_takes_over_the_client_and_opens_the_editor(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->lead();

        Livewire::test(ViewLead::class, ['record' => $lead->id])->callAction('createOffer', ['type' => 'offer'])->assertHasNoActionErrors();
        $offer = Offer::where('lead_id', $lead->id)->firstOrFail();
        $this->assertStringStartsWith('OF-', $offer->number);
        $this->assertSame('draft', $offer->status);
        $this->assertGreaterThan(0, $offer->sections()->count());
    }

    public function test_offer_editor_form_hides_cost_for_sales_shows_it_for_roles_with_the_right_and_saves_totals(): void
    {
        $offer = $this->offer($this->standardLines(), ['vat_mode' => 'excluded', 'vat_rate_bp' => 2100]);

        $this->actingAs($this->staff('sales'));
        $page = Livewire::test(EditOffer::class, ['record' => $offer->id])->assertOk();
        $page->assertDontSee('Cost intern');
        $state = $page->get('data');
        foreach ($state['lines'] as $line) {
            $this->assertNull($line['cost'] ?? null, 'no cost value may reach the browser state of a role without the right');
        }
        $this->assertStringNotContainsString('120,00', json_encode($state));
        $first = array_key_first($state['lines']);
        $page->set("data.lines.{$first}.unit_price", '300,00')->call('save')->assertHasNoFormErrors();
        $offer->refresh();
        $this->assertSame(30000, $offer->items()->first()->unit_price_minor);
        $this->assertSame(12000, $offer->items()->first()->cost_minor);
        // 12.5 × 300 = 3750 + 10000 + 2501 = 16251.00; VAT 21% = 3412.71
        $this->assertSame(1625100, $offer->subtotal_minor);
        $this->assertSame(341271, $offer->vat_minor);

        $page->set("data.lines.{$first}.unit_price", '1.000,00')->call('save')->assertHasFormErrors();

        $this->actingAs($this->staff('admin'));
        Livewire::test(EditOffer::class, ['record' => $offer->id])->assertSee('Cost intern');
    }

    public function test_offer_card_hides_internal_cost_and_margin_from_sales(): void
    {
        $offer = $this->offer($this->standardLines());

        $this->actingAs($this->staff('sales'));
        $html = Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertOk()->assertDontSee('Cost intern')->assertDontSee('Marjă')->html();
        $this->assertStringNotContainsString('7.000,00', $html, 'the internal cost of a line must not be anywhere in the page');
        $this->assertStringNotContainsString('data-internal', $html);

        $this->actingAs($this->staff('finance'));
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertOk()->assertSee('Cost intern și marjă')->assertSee('7.000,00')
            ->assertActionHidden('send')->assertActionHidden('edit');
    }

    public function test_send_from_the_offer_card_locks_the_version_and_double_click_queues_one_email(): void
    {
        $this->actingAs($this->staff('sales'));
        $offer = $this->offer($this->standardLines());

        $page = Livewire::test(ViewOffer::class, ['record' => $offer->id]);
        $page->callAction('send', ['recipient' => 'client@example.test'])->assertHasNoActionErrors();
        app(OfferSender::class)->send($offer->fresh(), 'client@example.test'); // the second click of a double click

        $this->assertTrue($offer->fresh()->isLocked());
        $this->assertSame(1, OutboxMessage::where('type', 'offer.sent')->count());
        $this->assertSame(LeadStatus::OfferSent, $offer->lead->fresh()->status);
        $this->assertFalse(OfferResource::canEdit($offer->fresh()));

        // the editor refuses a sent version and offers "new version" instead
        Livewire::test(EditOffer::class, ['record' => $offer->id])->assertRedirect(OfferResource::getUrl('view', ['record' => $offer]));
        $view = Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertSee('Versiune blocată')->assertActionHidden('send')->assertActionVisible('newVersion');
        $view->callAction('newVersion');
        $v2 = Offer::where('number', $offer->number)->where('version_no', 2)->firstOrFail();
        $this->assertSame('draft', $v2->status);
        Livewire::test(ViewOffer::class, ['record' => $v2->id, 'compare' => $offer->id])->assertSee('Comparație v1 → v2');
    }

    public function test_unsent_emails_screen_lists_failures_and_resends_on_request(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->lead();
        $dead = OutboxMessage::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'lead.internal_notification', 'recipient' => 'office@example.test', 'locale' => 'ro', 'payload' => ['lead_id' => $lead->id],
            'status' => 'dead', 'attempts' => 6, 'last_error' => 'Connection could not be established with host smtp.example.test', 'idempotency_key' => 'k-dead']);
        $sent = OutboxMessage::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'lead.client_confirmation', 'recipient' => 'ok@example.test', 'locale' => 'ro', 'payload' => ['lead_id' => $lead->id],
            'status' => 'sent', 'sent_at' => now(), 'idempotency_key' => 'k-sent']);

        $this->assertSame('1', OutboxResource::getNavigationBadge());
        Livewire::test(Today::class)->assertSee('Deschide „Netrimise”')->assertSee('smtp.example.test');
        Livewire::test(ListOutbox::class)->assertCanSeeTableRecords([$dead])->assertCanNotSeeTableRecords([$sent])
            ->callTableAction('retry', $dead);
        Livewire::test(ListOutbox::class)->set('activeTab', 'sent')->assertCanSeeTableRecords([$sent])->assertTableActionHidden('retry', $sent);

        $dead->refresh();
        $this->assertSame('pending', $dead->status);
        $this->assertSame(1, OutboxMessage::where('idempotency_key', 'k-dead')->count(), 'resend reuses the same row: no duplicate');
        $this->assertTrue(Activity::where('lead_id', $lead->id)->where('type', 'outbox.retry')->exists());
        $this->assertNull(OutboxResource::getNavigationBadge());
    }

    public function test_today_screen_lists_new_requests_due_tasks_silent_offers_and_unassigned(): void
    {
        $this->actingAs($me = $this->staff('sales'));
        Settings::set('crm.offer_followup_days', 4, 'crm');
        $new = $this->lead(['name' => 'Client Nou', 'assigned_to' => null]);
        $mine = $this->lead(['name' => 'Client Vechi', 'assigned_to' => $me->id, 'status' => 'contacted']);
        Task::create(['lead_id' => $mine->id, 'user_id' => $me->id, 'title' => 'Sună azi clientul', 'type' => 'call', 'status' => 'open', 'due_at' => now()->subHour()]);
        Task::create(['lead_id' => $mine->id, 'user_id' => $me->id, 'title' => 'Sarcină de săptămâna viitoare', 'type' => 'todo', 'status' => 'open', 'due_at' => now()->addDays(7)]);
        $silent = $this->offer($this->standardLines(), [], $mine);
        Offer::whereKey($silent->id)->update(['status' => 'sent', 'sent_at' => now()->subDays(6), 'locked_at' => now()->subDays(6)]);
        $fresh = $this->offer($this->standardLines(), [], $mine);
        Offer::whereKey($fresh->id)->update(['status' => 'sent', 'sent_at' => now()->subDays(2), 'locked_at' => now()->subDays(2)]);

        $page = Livewire::test(Today::class)->assertOk()
            ->assertSee('Client Nou')->assertSee('Sună azi clientul')->assertDontSee('Sarcină de săptămâna viitoare')
            ->assertSee($silent->number)->assertSee('peste 4 zile')
            ->assertSee('nu are responsabil');
        $data = $page->instance()->data();
        $this->assertSame([$silent->id], $data['silentOffers']->pluck('id')->all());
        $this->assertSame(1, $data['unassignedCount']);

        // "only mine" narrows my work lists, but errors (requests nobody owns) stay visible to everyone
        $page->set('mine', true)->assertSee('Nicio cerere nouă')->assertSee('Sună azi clientul')->assertSee('Cereri fără responsabil');
        $this->assertCount(0, $page->instance()->data()['newLeads']);
        $this->assertSame($new->id, $page->instance()->data()['unassigned']->first()->id);
    }

    public function test_catalog_entry_keeps_cost_private_and_is_stored_in_minor_units(): void
    {
        $this->actingAs($this->staff('admin'));
        Livewire::test(ManageCatalogEntries::class)
            ->callAction('create', ['code' => 'ST-10', 'chapter' => 'Structură', 'description' => 'Grindă lamelară', 'unit' => 'ml', 'currency' => 'EUR', 'unit_price' => '45,50', 'cost' => '30', 'is_active' => true])
            ->assertHasNoActionErrors();
        $entry = OfferCatalogEntry::where('code', 'ST-10')->firstOrFail();
        $this->assertSame(4550, $entry->unit_price_minor);
        $this->assertSame(3000, $entry->cost_minor);

        $this->actingAs($this->staff('sales'));
        $page = Livewire::test(ManageCatalogEntries::class)->assertCanSeeTableRecords([$entry])->assertDontSee('Cost intern');
        $page->callTableAction('edit', $entry, ['unit_price' => '50,00'])->assertHasNoTableActionErrors();
        $this->assertSame(5000, $entry->fresh()->unit_price_minor);
        $this->assertSame(3000, $entry->fresh()->cost_minor, 'cost survives an edit by a role that cannot see it');
    }
}
