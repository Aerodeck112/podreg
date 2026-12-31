<?php

namespace Tests\Feature\Crm;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferLink;
use App\Domain\Offers\OfferLockedException;
use App\Domain\Offers\OfferSender;
use App\Domain\Offers\OfferTotals;
use App\Domain\Offers\OfferVersions;
use App\Domain\Outbox\Outbox;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteRecorder;
use App\Enums\LeadStatus;
use App\Mail\OutboxMail;
use App\Models\CatalogItem;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\Offer;
use App\Models\OfferTemplate;
use App\Models\OutboxMessage;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\PilotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class OfferFlowTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolatedDisk('local');
        $this->seed(PilotSeeder::class);
    }

    private function intakeLead(array $over = []): Lead
    {
        $item = CatalogItem::where('code', 'poiana-marului')->first();
        $quote = app(QuoteRecorder::class)->record(app(PricingService::class)->quoteForItem($item), $item->id, 'ro');

        return app(LeadIntake::class)->submit(new LeadSubmission(...$over + [
            'source' => 'model_form', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0752 000 000', 'location' => 'Brașov',
            'catalogItemId' => $item->id, 'quoteId' => $quote->id, 'privacyAcknowledged' => true, 'idempotencyKey' => 'k-'.uniqid(),
        ]));
    }

    private function token(OutboxMessage $m): string
    {
        return Crypt::decryptString($m->payload['link_token']);
    }

    public function test_one_click_offer_from_lead_takes_client_model_quote_and_default_sections(): void
    {
        $lead = $this->intakeLead();
        $offer = app(OfferBuilder::class)->createFromLead($lead);

        $this->assertMatchesRegularExpression('/^OF-\d{4}-00001$/', $offer->number);
        $this->assertSame(1, $offer->version_no);
        $this->assertSame('draft', $offer->status);
        $this->assertSame('EUR', $offer->currency);
        $this->assertSame('excluded', $offer->vat_mode);
        $this->assertSame($lead->catalog_item_id, $offer->catalog_item_id);
        $this->assertSame(5696000, $offer->total_minor); // package line from the quote snapshot
        $this->assertSame('Ofertă Cabana Poiana Mărului', $offer->title);
        $this->assertSame(['1. DESCRIERE GENERALĂ', '2. DESCRIEREA TEHNICĂ A ELEMENTELOR CONSTRUCTIVE', '3. DELIMITAREA OBIECTULUI OFERTEI', '6. CONDIȚII CONTRACTUALE', '7. VALABILITATE OFERTĂ', '8. MENȚIUNI FINALE'],
            $offer->sections->pluck('title')->all());
        $this->assertSame('EXW Răstolița', $offer->meta['delivery_terms']);
        $this->assertSame(LeadStatus::OfferDraft, $lead->fresh()->status);
        $this->assertSame(1, $lead->activities()->where('type', 'offer.created')->count());
    }

    public function test_generic_estimate_becomes_one_package_line_and_the_private_rate_never_appears(): void
    {
        config(['podreg.pricing.generic_test_mode' => true]);
        $quote = app(QuoteRecorder::class)->record(app(PricingService::class)->quoteGeneric('60'), null, 'ro');
        $lead = app(LeadIntake::class)->submit(new LeadSubmission(source: 'configurator', name: 'Ion Generic', email: 'ion@example.test', phone: '0752000111', quoteId: $quote->id, sqm: '60', idempotencyKey: 'g1'));
        $offer = app(OfferBuilder::class)->createFromLead($lead, null, 'quick_quote');
        $this->assertCount(1, $offer->items);
        $this->assertSame(2250000, $offer->items[0]->unit_price_minor);
        $this->assertSame('1.000', OfferTotals::qty($offer->items[0]->qty));
        $this->assertStringContainsString('60 m²', $offer->items[0]->description);
        $this->assertDoesNotMatchRegularExpression('/(?<![\\d.,])375(?:[.,]00)?(?![\\d.,])\\s*(?:EUR|€|euro|\\/|pe m)|(?<!\\d)37500(?!\\d)/iu', json_encode($offer->items->toArray())); // tariful privat pe m² (nu un „375” întâmplător dintr-un token)
        $this->assertSame('quick_quote', $offer->type);
    }

    public function test_model_template_is_picked_automatically(): void
    {
        $lead = $this->intakeLead();
        OfferTemplate::create(['name' => 'Poiana standard', 'catalog_item_id' => $lead->catalog_item_id, 'type' => 'offer', 'locale' => 'ro',
            'sections' => [['title' => '1. ȘABLON', 'body' => 'Text']],
            'items' => [['chapter' => 'Kit', 'code' => 'PM-KIT', 'description' => 'Kit Poiana', 'unit' => 'buc', 'qty' => '1', 'unit_price_minor' => 5696000, 'cost_minor' => 4000000],
                ['chapter' => 'Montaj', 'code' => 'PM-M', 'description' => 'Montaj', 'unit' => 'zile', 'qty' => '4.5', 'unit_price_minor' => 80000, 'is_optional' => true, 'is_selected' => false]],
            'meta' => ['payment_terms' => '30% avans', 'vat_rate_bp' => 2100, 'financial_after' => 1]]);
        $offer = app(OfferBuilder::class)->createFromLead($lead);
        $this->assertSame(['PM-KIT', 'PM-M'], $offer->items->pluck('code')->all());
        $this->assertSame('30% avans', $offer->meta['payment_terms']);
        $this->assertSame(5696000 + 1196160, $offer->total_minor); // optional not counted; 21% VAT
        $this->assertSame(4000000, $offer->items[0]->cost_minor);
    }

    public function test_send_locks_version_stores_pdf_queues_one_localized_mail_and_syncs_lead(): void
    {
        $lead = $this->intakeLead();
        $offer = app(OfferBuilder::class)->createFromLead($lead);
        $m = app(OfferSender::class)->send($offer);

        $offer->refresh();
        $this->assertSame('sent', $offer->status);
        $this->assertNotNull($offer->locked_at);
        $this->assertSame(5696000, $offer->snapshot['document']['totals']['total_minor']);
        $this->assertSame(LeadStatus::OfferSent, $lead->fresh()->status);
        $this->assertSame('offer.sent', $m->type);
        $this->assertSame('ana@example.test', $m->recipient);
        $this->assertSame('pending', $m->status);
        $this->assertSame('Oferta PODREG '.$offer->number, $m->payload['subject']);

        // PDF on the PRIVATE disk + lead document
        $path = $m->payload['attachments'][0]['path'];
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($path));
        $this->assertSame(1, LeadDocument::where('lead_id', $lead->id)->where('kind', 'offer_pdf')->count());

        // token: 32 random bytes, DB keeps only the hash, payload keeps it encrypted
        $token = $this->token($m);
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $offer->public_token_hash);
        $this->assertStringNotContainsString($token, json_encode($m->payload));
        $this->assertStringNotContainsString($token, json_encode($offer->getAttributes()));

        // delivery
        Mail::fake();
        $realHtml = (new OutboxMail($m))->render();
        $this->assertStringContainsString('/oferta/'.$token, $realHtml);
        $this->assertStringContainsString('56.960,00 EUR', $realHtml);
        $this->assertStringContainsString('nu reprezintă semnarea contractului', $realHtml);
        app(Outbox::class)->processDue();
        $this->assertSame('sent', $m->fresh()->status);
        Mail::assertSent(OutboxMail::class, fn (OutboxMail $mail) => $mail->hasTo('ana@example.test') && count($mail->attachments()) === 1);
    }

    public function test_double_click_on_send_sends_once(): void
    {
        $offer = app(OfferBuilder::class)->createFromLead($this->intakeLead());
        $a = app(OfferSender::class)->send($offer);
        $b = app(OfferSender::class)->send($offer->fresh());
        $c = app(OfferSender::class)->send($offer); // stale model instance (second browser tab)
        $this->assertSame($a->id, $b->id);
        $this->assertSame($a->id, $c->id);
        $this->assertSame(1, OutboxMessage::where('type', 'offer.sent')->count());
        $this->assertSame(1, LeadDocument::where('kind', 'offer_pdf')->count());
        $this->assertSame(hash('sha256', $this->token($a)), $offer->fresh()->public_token_hash); // link not rotated by the second click
    }

    public function test_smtp_down_keeps_the_offer_shows_it_in_undelivered_and_manual_resend_works(): void
    {
        $offer = app(OfferBuilder::class)->createFromLead($this->intakeLead());
        OutboxMessage::query()->delete(); // only the offer mail matters here
        $m = app(OfferSender::class)->send($offer);
        $outbox = app(Outbox::class);
        $real = Mail::getFacadeRoot();

        config(['podreg.outbox.max_attempts' => 1]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP connection refused'));
        $this->assertSame([0, 1], $outbox->processDue());

        $this->assertSame('sent', $offer->fresh()->status); // the offer itself is safe and stays locked
        $this->assertNotNull($offer->fresh()->locked_at);
        $failed = OutboxMessage::whereIn('status', ['failed', 'dead'])->get();
        $this->assertSame([$m->id], $failed->pluck('id')->all()); // what the "Netrimise" tab lists
        $this->assertSame('dead', $m->fresh()->status);
        $this->assertStringContainsString('SMTP', $m->fresh()->last_error);
        $this->assertSame(1, $outbox->undeliveredCount());

        Mail::swap(new MailFake($real));
        $outbox->retry($m->fresh()); // "Retrimite"
        $this->assertSame('pending', $m->fresh()->status);
        $outbox->processDue();
        $this->assertSame('sent', $m->fresh()->status);
        Mail::assertSent(OutboxMail::class, 1);
        $this->assertSame(0, $outbox->undeliveredCount());
    }

    public function test_sent_version_cannot_be_modified_by_any_path(): void
    {
        $offer = app(OfferBuilder::class)->createFromLead($this->intakeLead());
        app(OfferSender::class)->send($offer);
        $offer->refresh();
        $frozen = $offer->snapshot;

        $attempts = [
            fn () => $offer->update(['title' => 'Alt titlu']),
            fn () => $offer->forceFill(['total_minor' => 1])->save(),
            fn () => $offer->forceFill(['snapshot' => []])->save(),
            fn () => $offer->forceFill(['locked_at' => null])->save(),
            fn () => $offer->items()->first()->update(['unit_price_minor' => 1]),
            fn () => $offer->items()->first()->delete(),
            fn () => $offer->items()->create(['description' => 'Strecurat', 'qty' => 1, 'unit_price_minor' => 1]),
            fn () => $offer->sections()->first()->update(['body' => 'x']),
            fn () => $offer->delete(),
            fn () => app(OfferTotals::class)->recalculate($offer),
            fn () => app(OfferBuilder::class)->reorderItems($offer, []),
        ];
        foreach ($attempts as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Modificarea #{$i} a unei versiuni trimise a trecut.");
            } catch (OfferLockedException $e) {
                $this->assertStringContainsString('versiune nouă', $e->getMessage());
            }
        }
        $fresh = Offer::find($offer->id);
        $this->assertSame('Ofertă Cabana Poiana Mărului', $fresh->title);
        $this->assertSame(5696000, $fresh->total_minor);
        $this->assertSame(5696000, $fresh->items()->first()->unit_price_minor);
        $this->assertEquals($frozen, $fresh->snapshot);
    }

    public function test_change_after_send_creates_new_version_and_versions_can_be_compared(): void
    {
        $lead = $this->intakeLead();
        $v1 = app(OfferBuilder::class)->createFromLead($lead);
        app(OfferSender::class)->send($v1);
        $v1->refresh();

        $v2 = app(OfferBuilder::class)->newVersion($v1);
        $this->assertSame($v1->number, $v2->number);
        $this->assertSame(2, $v2->version_no);
        $this->assertSame($v1->id, $v2->parent_offer_id);
        $this->assertSame('draft', $v2->status);
        $this->assertNull($v2->locked_at);
        $this->assertNull($v2->public_token_hash);
        $this->assertSame('superseded', $v1->fresh()->status);
        $this->assertSame($v2->id, app(OfferBuilder::class)->newVersion($v1->fresh())->id); // no parallel drafts

        $first = $v2->items()->first();
        $first->update(['unit_price_minor' => 5500000]);
        $v2->items()->create(app(OfferBuilder::class)->lineAttributes(['code' => 'TR', 'description' => 'Transport la șantier', 'unit' => 'cursă', 'qty' => '2', 'unit_price_minor' => 75000], 9));
        $v2->update(['meta' => ($v2->meta ?? []) + ['discount_type' => 'amount', 'discount_value_minor' => 50000]]);
        app(OfferTotals::class)->recalculate($v2);

        $diff = app(OfferVersions::class)->diff($v1->fresh(), $v2->fresh());
        $by = collect($diff['lines'])->groupBy('change');
        $this->assertCount(1, $by['changed']);
        $this->assertSame(['unit_price_minor', 'line_total_minor'], $by['changed'][0]['fields']);
        $this->assertSame('TR', $by['added'][0]['to']['code']);
        $this->assertSame(['from' => 5696000, 'to' => 5600000, 'changed' => true], $diff['totals']['total_minor']);
        $this->assertSame(['from' => 0, 'to' => 50000, 'changed' => true], $diff['totals']['discount_minor']);
        $this->assertFalse($diff['totals']['currency']['changed']);
        $this->assertSame(5696000, $v1->fresh()->total_minor); // v1 untouched

        // sending v2 gives it its own lock, number stays, lead stays offer_sent
        app(OfferSender::class)->send($v2->fresh());
        $this->assertSame(['superseded', 'sent'], Offer::where('number', $v1->number)->orderBy('version_no')->pluck('status')->all());
        $this->assertSame(2, OutboxMessage::where('type', 'offer.sent')->count());
    }

    public function test_duplicate_makes_an_independent_draft_with_a_new_number(): void
    {
        $v1 = app(OfferBuilder::class)->createFromLead($this->intakeLead());
        app(OfferSender::class)->send($v1);
        $copy = app(OfferBuilder::class)->duplicate($v1->fresh());
        $this->assertNotSame($v1->number, $copy->number);
        $this->assertSame(1, $copy->version_no);
        $this->assertSame('draft', $copy->status);
        $this->assertNull($copy->snapshot);
        $this->assertSame(5696000, $copy->total_minor);
        $this->assertSame('sent', $v1->fresh()->status);
    }

    public function test_same_client_with_two_projects_gets_two_independent_offers(): void
    {
        $a = $this->intakeLead();
        $tiny = CatalogItem::where('code', 'tiny-house-23')->first();
        $b = $this->intakeLead(['catalogItemId' => $tiny->id, 'quoteId' => null, 'email' => ' ANA@example.test']);
        $this->assertSame($a->contact_id, $b->contact_id);
        $this->assertSame(1, Contact::count());

        $oa = app(OfferBuilder::class)->createFromLead($a);
        $ob = app(OfferBuilder::class)->createFromLead($b);
        app(OfferSender::class)->send($oa);
        $this->assertNotSame($oa->number, $ob->number);
        $this->assertSame(LeadStatus::OfferSent, $a->fresh()->status);
        $this->assertSame(LeadStatus::OfferDraft, $b->fresh()->status); // histories stay separate
        $this->assertSame(0, $b->activities()->where('type', 'offer.sent')->count());
        $this->assertSame(2, $a->contact->leads()->count());
    }

    public function test_private_link_shows_offer_noindex_without_internal_cost_and_records_response(): void
    {
        $lead = $this->intakeLead();
        $offer = app(OfferBuilder::class)->createFromLead($lead);
        $offer->items()->first()->update(['cost_minor' => 4123456]);
        $token = $this->token(app(OfferSender::class)->send($offer));

        $r = $this->get('/oferta/'.$token);
        $r->assertOk();
        $this->assertStringContainsString('noindex', $r->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $r->assertSee('name="robots" content="noindex', false);
        $r->assertSee($offer->number)->assertSee('56.960,00 EUR')->assertSee('Sunt interesat')->assertSee('Cer modificări');
        $r->assertSee('NU reprezintă semnarea contractului');
        $r->assertDontSee('41.234,56')->assertDontSee('4123456')->assertDontSee('cost', false)->assertDontSee('marj', false);

        $this->get('/oferta/'.$token.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Robots-Tag');

        // "Cer modificări" needs a message
        $this->from('/oferta/'.$token)->post('/oferta/'.$token.'/raspuns', ['response' => 'changes_requested'])->assertSessionHasErrors('message');
        $this->post('/oferta/'.$token.'/raspuns', ['response' => 'changes_requested', 'message' => 'Aș vrea <b>terasă</b> mai mare.'])->assertRedirect('/oferta/'.$token);
        $offer->refresh();
        $this->assertSame('changes_requested', $offer->client_response);
        $this->assertSame('Aș vrea terasă mai mare.', $offer->client_response_note);
        $this->assertSame('sent', $offer->status); // a response is NOT an acceptance
        $task = Task::where('lead_id', $lead->id)->latest('id')->first();
        $this->assertSame($lead->assigned_to, $task->user_id);
        $this->assertStringContainsString('cere modificări', $task->title);
        $this->assertSame(1, $lead->activities()->where('type', 'offer.client_response')->count());
        // QA m17: vânzătorul primește și e-mail (prin outbox), cu mesajul clientului și fără costuri interne
        $owner = User::find($lead->assigned_to);
        $mails = OutboxMessage::where('type', 'offer.client_response_internal')->get();
        $this->assertNotNull($owner);
        $this->assertContains($owner->email, $mails->pluck('recipient')->all());
        $mail = new OutboxMail($mails->firstWhere('recipient', $owner->email));
        $html = $mail->render();
        $this->assertStringContainsString($offer->number, $mail->envelope()->subject);
        $this->assertStringContainsString('Clientul cere modificări', $html);
        $this->assertStringContainsString('Aș vrea terasă mai mare.', $html);
        $this->assertStringContainsString('nu reprezintă acceptarea ofertei', $html);
        $this->assertStringNotContainsString('41.234,56', $html);
        $perResponse = $mails->count();

        $this->post('/oferta/'.$token.'/raspuns', ['response' => 'interested'])->assertRedirect();
        $this->post('/oferta/'.$token.'/raspuns', ['response' => 'interested'])->assertRedirect(); // refresh: no duplicate task
        $this->assertSame(2, Task::where('lead_id', $lead->id)->count());
        $this->assertSame(2 * $perResponse, OutboxMessage::where('type', 'offer.client_response_internal')->count()); // nici e-mail dublu
        $this->assertSame('sent', $offer->fresh()->status);
        $this->get('/oferta/'.$token)->assertSee('Mulțumim! Am notat că ești interesat');
    }

    public function test_expired_link_is_410_revoked_is_403_unknown_is_404_and_reissue_replaces_the_token(): void
    {
        $offer = app(OfferBuilder::class)->createFromLead($this->intakeLead());
        $token = $this->token(app(OfferSender::class)->send($offer));
        $offer->refresh();

        $this->get('/oferta/'.str_repeat('a', 64))->assertNotFound();
        $this->get('/oferta/not-a-token')->assertNotFound();

        $this->travelTo($offer->public_token_expires_at->copy()->addMinute());
        $this->get('/oferta/'.$token)->assertStatus(410)->assertSee('Linkul a expirat')->assertHeader('X-Robots-Tag');
        $this->post('/oferta/'.$token.'/raspuns', ['response' => 'interested'])->assertStatus(410);
        $this->get('/oferta/'.$token.'/pdf')->assertStatus(410);
        $this->assertNull($offer->fresh()->client_response);

        // reissue: new token works, the old one is gone
        $m2 = app(OfferSender::class)->resendLink($offer);
        $token2 = $this->token($m2);
        $this->assertNotSame($token, $token2);
        $this->get('/oferta/'.$token2)->assertOk();
        $this->get('/oferta/'.$token)->assertNotFound();

        app(OfferLink::class)->revoke($offer->fresh());
        $this->get('/oferta/'.$token2)->assertStatus(403)->assertSee('Link indisponibil');
        $this->post('/oferta/'.$token2.'/raspuns', ['response' => 'interested'])->assertStatus(403);
    }

    public function test_link_of_a_superseded_version_no_longer_shows_old_figures(): void
    {
        $offer = app(OfferBuilder::class)->createFromLead($this->intakeLead());
        $token = $this->token(app(OfferSender::class)->send($offer));
        app(OfferBuilder::class)->newVersion($offer->fresh());
        $this->get('/oferta/'.$token)->assertStatus(410)->assertSee('Ofertă înlocuită')->assertDontSee('56.960');
    }

    public function test_offer_cannot_be_sent_without_lines_or_without_a_valid_recipient(): void
    {
        $lead = $this->lead(['email' => null]);
        $empty = $this->offer([], [], $lead);
        foreach ([[$empty, null], [$this->offer([['description' => 'X', 'qty' => 1, 'unit_price_minor' => 100]], [], $lead), null], [$empty, 'client@example.test']] as [$offer, $to]) {
            try {
                app(OfferSender::class)->send($offer, $to);
                $this->fail('Trimiterea ar fi trebuit refuzată.');
            } catch (ValidationException) {
                $this->assertSame('draft', $offer->fresh()->status);
            }
        }
        $this->assertSame(0, OutboxMessage::where('type', 'offer.sent')->count());
    }
}
