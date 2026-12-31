<?php

namespace Tests\Feature\Crm;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Outbox\Outbox;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteRecorder;
use App\Enums\ProjectStage;
use App\Mail\OutboxMail;
use App\Models\CatalogItem;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\OutboxMessage;
use Database\Seeders\PilotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Tests\TestCase;

class LeadIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PilotSeeder::class);
    }

    private function submission(array $over = []): LeadSubmission
    {
        return new LeadSubmission(...array_merge([
            'source' => 'model_form', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0752 000 000',
            'location' => 'Brașov', 'country' => 'RO', 'privacyAcknowledged' => true, 'idempotencyKey' => 'k-1',
        ], $over));
    }

    public function test_model_quote_to_single_lead_with_outbox_and_snapshot(): void
    {
        $item = CatalogItem::where('code', 'poiana-marului')->first();
        $quote = app(QuoteRecorder::class)->record(app(PricingService::class)->quoteForItem($item), $item->id, 'ro');
        $lead = app(LeadIntake::class)->submit($this->submission(['catalogItemId' => $item->id, 'quoteId' => $quote->id, 'projectStage' => 'land_and_project', 'wantsCall' => true]));

        $this->assertMatchesRegularExpression('/^POD-\d{4}-00001$/', $lead->reference);
        $this->assertSame(5696000, $lead->estimate_total_minor);
        $this->assertSame('EUR', $lead->estimate_currency);
        $this->assertNotNull($lead->assigned_to);
        $this->assertSame(5, $lead->score); // land +2, project +2, call +1 ; budget unknown = neutral
        $this->assertSame('normal', $lead->priority);
        $this->assertTrue($lead->needs_human);
        $this->assertSame(5696000, $lead->quote->snapshot['known_minor']);
        $this->assertSame(1, $lead->activities()->where('type', 'created')->count());
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'lead.internal_notification')->count());
        $this->assertNull($lead->consents['marketing']); // reply never depends on marketing consent
    }

    public function test_double_click_creates_one_lead(): void
    {
        $a = app(LeadIntake::class)->submit($this->submission());
        $b = app(LeadIntake::class)->submit($this->submission());
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Lead::count());
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->count());
    }

    public function test_same_person_two_models_are_two_linked_requests(): void
    {
        $i1 = CatalogItem::where('code', 'poiana-marului')->first();
        $i2 = CatalogItem::where('code', 'tiny-house-23')->first();
        $a = app(LeadIntake::class)->submit($this->submission(['catalogItemId' => $i1->id, 'idempotencyKey' => 'a']));
        $b = app(LeadIntake::class)->submit($this->submission(['catalogItemId' => $i2->id, 'idempotencyKey' => 'b', 'email' => 'ANA@example.test ']));
        $this->assertNotSame($a->id, $b->id);
        $this->assertSame($a->contact_id, $b->contact_id);
        $this->assertSame(1, Contact::count());
        $this->assertSame(1, $b->activities()->where('type', 'linked')->count());
        $this->assertNotSame($a->reference, $b->reference);
    }

    public function test_smtp_down_keeps_lead_and_retries_then_delivers(): void
    {
        $lead = app(LeadIntake::class)->submit($this->submission());
        $outbox = app(Outbox::class);
        $realManager = Mail::getFacadeRoot();

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP connection refused'));
        [$sent, $failed] = $outbox->processDue();
        $this->assertSame(0, $sent);
        $this->assertGreaterThanOrEqual(1, $failed);
        $m = OutboxMessage::where('type', 'lead.client_confirmation')->first();
        $this->assertSame('failed', $m->status);
        $this->assertSame(1, $m->attempts);
        $this->assertTrue($m->next_attempt_at->isFuture());
        $this->assertStringContainsString('SMTP', $m->last_error);
        $this->assertNotNull(Lead::find($lead->id)); // the request is safe regardless of e-mail
        $this->assertGreaterThanOrEqual(1, $outbox->undeliveredCount());

        // not retried before its time
        $this->assertSame([0, 0], $outbox->processDue());

        Mail::swap(new MailFake($realManager));
        $this->travel(2)->minutes();
        $outbox->processDue();
        $this->assertSame('sent', $m->fresh()->status);
        Mail::assertSent(OutboxMail::class, fn ($mail) => $mail->hasTo('ana@example.test'));
    }

    public function test_message_dies_after_max_attempts_and_can_be_resent_manually(): void
    {
        config(['podreg.outbox.max_attempts' => 2]);
        app(LeadIntake::class)->submit($this->submission());
        $outbox = app(Outbox::class);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('down'));
        $outbox->processDue();
        $this->travel(10)->minutes();
        $outbox->processDue();
        $m = OutboxMessage::where('type', 'lead.client_confirmation')->first();
        $this->assertSame('dead', $m->status);
        $outbox->retry($m);
        $this->assertSame('pending', $m->fresh()->status);
    }

    public function test_client_email_renders_total_but_never_the_generic_rate(): void
    {
        config(['podreg.pricing.generic_test_mode' => true]);
        $quote = app(QuoteRecorder::class)->record(app(PricingService::class)->quoteGeneric('60'), null, 'ro');
        $lead = app(LeadIntake::class)->submit($this->submission(['source' => 'configurator', 'quoteId' => $quote->id, 'sqm' => '60']));
        $html = (new OutboxMail(OutboxMessage::where('type', 'lead.client_confirmation')->first()))->render();
        $this->assertStringContainsString('22.500 EUR', $html);
        $this->assertStringContainsString($lead->reference, $html);
        $this->assertDoesNotMatchRegularExpression('/(?<![\\d.,])375(?:[.,]00)?(?![\\d.,])\\s*(?:EUR|€|euro|\\/|pe m)|(?<!\\d)37500(?!\\d)/iu', $html); // tariful privat pe m² (nu un „375” întâmplător dintr-un token)
        $this->assertStringContainsString('Transportul și montajul la amplasament nu sunt incluse', $html);
    }

    public function test_spam_goes_to_quarantine_without_notifications(): void
    {
        $lead = app(LeadIntake::class)->submit($this->submission(['suspectedSpam' => true]));
        $this->assertSame('spam_suspected', $lead->quarantine);
        $this->assertSame(0, OutboxMessage::count());
    }

    /** QA m6: e-mailul intern arată stadiul proiectului cu eticheta lui, nu valoarea brută din bază. */
    public function test_internal_notification_shows_the_project_stage_label(): void
    {
        app(LeadIntake::class)->submit($this->submission(['projectStage' => 'land_and_project', 'idempotencyKey' => 'k-m6']));
        $message = OutboxMessage::where('type', 'lead.internal_notification')->firstOrFail();
        $html = (new OutboxMail($message))->render();
        $this->assertStringContainsString(ProjectStage::from('land_and_project')->label(), $html);
        $this->assertStringNotContainsString('land_and_project', $html);
    }
}
