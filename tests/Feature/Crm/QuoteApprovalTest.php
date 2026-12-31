<?php

namespace Tests\Feature\Crm;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Offers\OfferEditor;
use App\Domain\Offers\QuoteApproval;
use App\Domain\Outbox\Outbox;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteRecorder;
use App\Enums\LeadStatus;
use App\Filament\Pages\Crm\CrmSettings;
use App\Filament\Pages\Crm\Today;
use App\Filament\Resources\Crm\Leads\Pages\ViewLead;
use App\Filament\Resources\Crm\Offers\Pages\ViewOffer;
use App\Mail\OutboxMail;
use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OutboxMessage;
use App\Models\Quote;
use App\Support\Settings;
use Database\Seeders\PilotSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

/** Owner's decision (2026-12-31): a quote is never e-mailed without a person pressing „Aprob trimiterea". */
class QuoteApprovalTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolatedDisk('local');
        $this->seed(PilotSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function quote(): Quote
    {
        $item = CatalogItem::where('code', 'poiana-marului')->firstOrFail();

        return app(QuoteRecorder::class)->record(app(PricingService::class)->quoteForItem($item), $item->id, 'ro');
    }

    private function request(?Quote $quote = null, array $over = []): Lead
    {
        $quote ??= $this->quote();

        return app(LeadIntake::class)->submit(new LeadSubmission(...$over + [
            'source' => 'model_form', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0700 000 000',
            'catalogItemId' => $quote->catalog_item_id, 'quoteId' => $quote->id, 'privacyAcknowledged' => true, 'idempotencyKey' => 'k-'.uniqid(), 'intent' => 'send_quote',
        ]));
    }

    public function test_send_quote_request_prepares_one_pending_draft_with_the_snapshot_figures_and_sends_nothing(): void
    {
        $quote = $this->quote();
        $lead = $this->request($quote);

        $offer = Offer::where('auto_for_lead_id', $lead->id)->firstOrFail();
        $this->assertSame('quick_quote', $offer->type);
        $this->assertSame('draft', $offer->status);
        $this->assertSame(QuoteApproval::PENDING, $offer->approval_status);
        $this->assertFalse($offer->isLocked());
        $this->assertSame($quote->total_minor, $offer->subtotal_minor, 'same figure as the recorded quote');
        $this->assertSame(5696000, $offer->subtotal_minor);
        $this->assertSame($quote->currency, $offer->currency);
        $this->assertSame($quote->id, $offer->meta['quote_id']);

        // the client got only the usual confirmation; no offer e-mail exists, not even queued
        $this->assertSame(0, OutboxMessage::where('type', 'offer.sent')->count());
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        $this->assertSame(LeadStatus::New, $lead->fresh()->status, 'still a new request: nobody has handled it yet');
        $this->assertTrue(Activity::where('lead_id', $lead->id)->where('type', 'quote.prepared')->exists());

        // processing the queue for a long time still sends no quote
        Mail::fake();
        app(Outbox::class)->processDue();
        Mail::assertNotSent(OutboxMail::class, fn (OutboxMail $m) => $m->message->type === 'offer.sent');
    }

    public function test_reprocessing_is_idempotent_one_request_one_automatic_draft(): void
    {
        $lead = $this->request();
        $svc = app(QuoteApproval::class);
        $first = $svc->prepareFor($lead->fresh());
        $second = $svc->prepareFor($lead->fresh());
        $svc->prepareMissing();
        $svc->prepareMissing();

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Offer::where('lead_id', $lead->id)->count());

        // same form submitted twice (same idempotency key) → same request, same draft
        $q = $this->quote();
        $a = $this->request($q, ['idempotencyKey' => 'same-key', 'email' => 'dan@example.test']);
        $b = $this->request($q, ['idempotencyKey' => 'same-key', 'email' => 'dan@example.test']);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Offer::where('lead_id', $a->id)->count());
    }

    public function test_no_automatic_draft_without_a_computable_price_or_without_the_intent_or_when_switched_off(): void
    {
        $noPrice = $this->quote();
        $noPrice->forceFill(['requires_offer' => true, 'total_minor' => null])->save();
        $lead = $this->request($noPrice);
        $this->assertSame(0, Offer::where('lead_id', $lead->id)->count());
        $this->assertSame('send_quote', $lead->fresh()->intent, 'the request is there, labelled with the intent');
        $this->assertStringContainsString('necesită ofertă', app(QuoteApproval::class)->blocker($lead->fresh()));

        $other = $this->request(null, ['intent' => 'modify', 'email' => 'm@example.test']);
        $none = $this->request(null, ['intent' => null, 'email' => 'n@example.test']);
        $spam = $this->request(null, ['suspectedSpam' => true, 'email' => 's@example.test']);
        $this->assertSame(0, Offer::whereIn('lead_id', [$other->id, $none->id, $spam->id])->count());

        Settings::set(QuoteApproval::SETTING, false, 'crm');
        $off = $this->request(null, ['email' => 'off@example.test']);
        $this->assertSame(0, Offer::where('lead_id', $off->id)->count());
        $this->assertSame(0, app(QuoteApproval::class)->prepareMissing());

        // switched back on: the catch-up prepares what was skipped (but never for spam or other intents)
        Settings::set(QuoteApproval::SETTING, true, 'crm');
        $this->assertSame(1, app(QuoteApproval::class)->prepareMissing());
        $this->assertSame(1, Offer::where('lead_id', $off->id)->count());
        $this->assertSame(0, Offer::whereIn('lead_id', [$lead->id, $other->id, $none->id, $spam->id])->count());
    }

    public function test_figures_that_do_not_reproduce_the_snapshot_block_the_automatic_draft(): void
    {
        $quote = $this->quote();
        $quote->forceFill(['total_minor' => $quote->total_minor + 1])->save();
        $lead = $this->request($quote);

        $this->assertSame(0, Offer::where('lead_id', $lead->id)->count());
        $this->assertSame(1, Activity::where('lead_id', $lead->id)->where('type', 'quote.not_prepared')->count());
        app(QuoteApproval::class)->prepareMissing();
        $this->assertSame(1, Activity::where('lead_id', $lead->id)->where('type', 'quote.not_prepared')->count(), 'not retried forever');
    }

    public function test_approval_sends_exactly_one_email_with_the_pdf_and_double_click_changes_nothing(): void
    {
        $this->actingAs($user = $this->staff('sales'));
        $lead = $this->request();
        $offer = Offer::where('auto_for_lead_id', $lead->id)->firstOrFail();

        Livewire::test(ViewOffer::class, ['record' => $offer->id])
            ->assertSee('Așteaptă aprobarea trimiterii')
            ->assertActionVisible('approveSend')->assertActionVisible('editBeforeSend')->assertActionVisible('declineSend')
            ->assertActionHidden('send')
            ->callAction('approveSend', ['recipient' => 'ana@example.test'])->assertHasNoActionErrors();
        app(QuoteApproval::class)->approve($offer->fresh());   // the second click
        app(QuoteApproval::class)->approve($offer->fresh());

        $offer->refresh();
        $this->assertSame('sent', $offer->status);
        $this->assertTrue($offer->isLocked());
        $this->assertSame(QuoteApproval::APPROVED, $offer->approval_status);
        $this->assertSame($user->id, $offer->approval_decided_by);
        $this->assertSame(LeadStatus::OfferSent, $lead->fresh()->status);

        $messages = OutboxMessage::where('type', 'offer.sent')->get();
        $this->assertCount(1, $messages);
        $att = $messages[0]->payload['attachments'][0];
        $this->assertSame('application/pdf', $att['mime']);
        $bytes = Storage::disk($att['disk'])->get($att['path']);
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertNotEmpty($messages[0]->payload['link_token']);
        $this->assertSame(1, Activity::where('lead_id', $lead->id)->where('type', 'quote.approved')->count());

        Mail::fake();
        app(Outbox::class)->processDue();
        app(Outbox::class)->processDue();
        Mail::assertSent(OutboxMail::class, fn (OutboxMail $m) => $m->message->type === 'offer.sent' && $m->hasTo('ana@example.test') && count($m->attachments()) === 1);
        $this->assertSame(1, Mail::sent(OutboxMail::class, fn (OutboxMail $m) => $m->message->type === 'offer.sent')->count());

        // confidentiality: neither the PDF text nor the e-mail body carries a per-m² rate, cost or margin
        $text = $this->pdfText($bytes).' '.(new OutboxMail($messages[0]))->render();
        foreach (['/m²', 'EUR/m', '€/m', 'Cost intern', 'Marjă', 'cost_minor'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $text);
        }
        $this->assertStringContainsString('56.960', $text);

        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertActionHidden('approveSend')->assertActionHidden('declineSend');
    }

    public function test_do_not_send_needs_a_reason_and_then_nothing_can_be_approved_by_mistake(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->request();
        $offer = Offer::where('auto_for_lead_id', $lead->id)->firstOrFail();

        Livewire::test(ViewLead::class, ['record' => $lead->id])->assertSee('Deviz de aprobat')
            ->assertActionVisible('approveSend')
            ->callAction('declineSend', ['reason' => ''])->assertHasActionErrors(['reason']);
        $this->assertSame(QuoteApproval::PENDING, $offer->fresh()->approval_status);

        Livewire::test(ViewLead::class, ['record' => $lead->id])->callAction('declineSend', ['reason' => 'Clientul a sunat: vrea alt model'])->assertHasNoActionErrors();
        $offer->refresh();
        $this->assertSame(QuoteApproval::DECLINED, $offer->approval_status);
        $this->assertSame('Clientul a sunat: vrea alt model', $offer->approval_note);
        $this->assertSame('draft', $offer->status);
        $this->assertSame(0, OutboxMessage::where('type', 'offer.sent')->count());
        $this->assertTrue(Activity::where('lead_id', $lead->id)->where('type', 'quote.declined')->exists());

        Livewire::test(ViewLead::class, ['record' => $lead->id])->assertDontSee('Deviz de aprobat')->assertActionHidden('approveSend');
        try {
            app(QuoteApproval::class)->approve($offer);
            $this->fail('a declined quote must not be approvable');
        } catch (ValidationException) {
            $this->assertSame(0, OutboxMessage::where('type', 'offer.sent')->count());
        }
        // and no second automatic draft appears for the same request
        app(QuoteApproval::class)->prepareMissing();
        $this->assertSame(1, Offer::where('lead_id', $lead->id)->count());
    }

    public function test_edit_before_sending_keeps_the_draft_pending_and_the_edited_figures_are_the_ones_sent(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->request();
        $offer = Offer::where('auto_for_lead_id', $lead->id)->firstOrFail();
        $editor = app(OfferEditor::class);
        $data = $editor->formData($offer, false);
        $first = array_key_first($data['lines']);
        $data['lines'][$first]['unit_price'] = '57000,00';
        $editor->save($offer, $data, false);

        $this->assertTrue(QuoteApproval::isPending($offer->fresh()));
        app(QuoteApproval::class)->approve($offer->fresh());
        $this->assertSame(5700000, $offer->fresh()->snapshot['document']['totals']['subtotal_minor']);
    }

    public function test_role_without_the_send_right_sees_the_queue_but_not_the_buttons(): void
    {
        $lead = $this->request();
        $offer = Offer::where('auto_for_lead_id', $lead->id)->firstOrFail();

        $this->actingAs($this->staff('finance')); // offers.view, no offers.send
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertOk()
            ->assertActionHidden('approveSend')->assertActionHidden('declineSend')->assertActionHidden('editBeforeSend')->assertActionHidden('send');
        Livewire::test(ViewLead::class, ['record' => $lead->id])->assertActionHidden('approveSend')->assertActionHidden('declineSend');

        $this->actingAs($this->staff('editor'));
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertForbidden();
    }

    public function test_today_lists_quotes_to_approve_oldest_first_with_their_age(): void
    {
        $this->actingAs($this->staff('sales'));
        $old = $this->request(null, ['email' => 'vechi@example.test', 'name' => 'Client Vechi']);
        $new = $this->request(null, ['email' => 'nou@example.test', 'name' => 'Client Recent']);
        Offer::where('auto_for_lead_id', $old->id)->update(['approval_requested_at' => now()->subDays(2)]);

        $page = Livewire::test(Today::class)->assertOk()->assertSee('Devize de aprobat')->assertSeeInOrder(['Client Vechi', 'Client Recent'])->assertSee('așteaptă de 2 zile');
        $this->assertSame([$old->id, $new->id], $page->instance()->data()['toApprove']->pluck('lead_id')->all());

        app(QuoteApproval::class)->approve(Offer::where('auto_for_lead_id', $old->id)->first());
        $this->assertSame([$new->id], Livewire::test(Today::class)->instance()->data()['toApprove']->pluck('lead_id')->all());
    }

    public function test_setting_is_on_by_default_and_can_be_switched_off_from_crm_settings(): void
    {
        $this->assertTrue(QuoteApproval::enabled());
        $this->actingAs($this->staff('admin'));
        Livewire::test(CrmSettings::class)->assertSee('Pregătește automat devizul')->set('data.auto_quote_enabled', false)->call('save')->assertHasNoErrors();
        Settings::flush();
        $this->assertFalse(QuoteApproval::enabled());
    }

    public function test_client_confirmation_does_not_promise_an_instant_automatic_quote(): void
    {
        $lead = $this->request();
        $html = (new OutboxMail(OutboxMessage::where('type', 'lead.client_confirmation')->firstOrFail()))->render();
        foreach (['în câteva minute', 'imediat', 'automat', 'pe loc', 'atașat'] as $promise) {
            $this->assertStringNotContainsStringIgnoringCase($promise, strip_tags($html));
        }
        $this->assertStringContainsString($lead->reference, $html);
        $this->assertStringContainsString('după ce este verificat de echipa noastră', $html);
    }
}
