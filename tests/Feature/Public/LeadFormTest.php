<?php

namespace Tests\Feature\Public;

use App\Http\Requests\Public\LeadRequest;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\OutboxMessage;
use App\Models\Price;
use App\Models\Quote;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class LeadFormTest extends PublicTestCase
{
    private function modelPayload(array $extra = []): array
    {
        $item = $this->item('poiana-marului');
        $quote = $this->postJson('/api/quote', ['item_id' => $item->id])->json();

        return $this->leadPayload($extra + ['form' => 'model', 'intent' => 'send_quote', 'item_id' => $item->id, 'price_hash' => $quote['price_hash']]);
    }

    public function test_model_form_lead_is_stored_once_on_double_submit(): void
    {
        $payload = $this->modelPayload();

        $first = $this->postJson('/api/leads', $payload)->assertCreated()->json();
        $second = $this->postJson('/api/leads', $payload)->assertOk()->json();

        $this->assertSame($first['reference'], $second['reference']);
        $this->assertTrue($second['duplicate']);
        $this->assertSame(1, Lead::count());
        $this->assertSame(1, Quote::count());
        $lead = Lead::first();
        $this->assertSame('model_form', $lead->source);
        $this->assertSame('send_quote', $lead->intent);
        $this->assertStringNotContainsString('[', (string) $lead->message);
        $this->assertSame($this->item('poiana-marului')->id, $lead->catalog_item_id);
        $this->assertSame(5696000, $lead->quote->total_minor);
        $this->assertSame('ro', $lead->locale);
        $this->assertNull($lead->quarantine);
        $this->assertNotEmpty($lead->consents['privacy']);
        $this->assertEmpty($lead->consents['marketing']); // acordul de marketing e separat și opțional
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        // răspunsul confirmă înregistrarea, nu livrarea e-mailului
        $this->assertStringNotContainsString('am trimis', mb_strtolower($first['message'].' '.$first['note']));
    }

    public function test_same_person_can_request_two_models(): void
    {
        $this->postJson('/api/leads', $this->modelPayload())->assertCreated();
        $t23 = $this->item('tiny-house-23');
        $this->postJson('/api/leads', $this->leadPayload(['form' => 'model', 'intent' => 'modify', 'item_id' => $t23->id, 'message' => 'Vreau o fereastră în plus.']))->assertCreated();

        $this->assertSame(2, Lead::count());
        $this->assertSame(1, Lead::query()->distinct()->count('contact_id'));
    }

    public function test_changed_price_asks_for_reconfirmation(): void
    {
        $payload = $this->modelPayload();
        $item = $this->item('poiana-marului');
        Price::where('priceable_id', $item->id)->where('priceable_type', $item->getMorphClass())->update(['amount_minor' => 5800000]);

        $res = $this->postJson('/api/leads', $payload)->assertStatus(409)->json();
        $this->assertSame('price_changed', $res['error']);
        $this->assertSame('58.000 EUR', $res['quote']['known']);
        $this->assertSame(0, Lead::count());

        $payload['price_hash'] = $res['quote']['price_hash'];
        $this->postJson('/api/leads', $payload)->assertCreated();
        $this->assertSame(5800000, Lead::first()->quote->total_minor);
    }

    public function test_validation_is_server_side_and_marketing_never_conditions_the_answer(): void
    {
        $this->postJson('/api/leads', $this->leadPayload(['name' => '', 'email' => '', 'phone' => '', 'privacy' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'phone', 'privacy']);
        $this->postJson('/api/leads', $this->modelPayload(['intent' => 'modify', 'message' => '']))->assertStatus(422)->assertJsonValidationErrors(['message']);
        $this->assertSame(0, Lead::count());

        $this->postJson('/api/leads', $this->leadPayload(['marketing' => '1', 'budget' => 'EUR:b3', 'timeline' => 'under_90_days', 'land_status' => 'confirmed', 'utilities' => ['water']]))->assertCreated();
        $lead = Lead::first();
        $this->assertNotEmpty($lead->consents['marketing']);
        $this->assertSame([5000000, 10000000, 'EUR'], [$lead->budget_min_minor, $lead->budget_max_minor, $lead->budget_currency]);
        $this->assertSame('under_90_days', $lead->timeline);
    }

    public function test_budget_unknown_is_neutral(): void
    {
        $this->postJson('/api/leads', $this->leadPayload(['budget' => 'EUR:b3', 'budget_unknown' => '1']))->assertCreated();
        $lead = Lead::first();
        $this->assertTrue((bool) $lead->budget_unknown);
        $this->assertNull($lead->budget_max_minor);
    }

    public function test_honeypot_and_too_fast_submissions_go_to_quarantine(): void
    {
        $this->postJson('/api/leads', $this->leadPayload(['website' => 'http://spam.test']))->assertCreated();
        $this->postJson('/api/leads', $this->leadPayload(['_t' => LeadRequest::token(time())]))->assertCreated();
        $this->postJson('/api/leads', $this->leadPayload(['_t' => 'invalid']))->assertCreated();

        $this->assertSame(3, Lead::where('quarantine', 'spam_suspected')->count());
        $this->assertSame(0, OutboxMessage::count());
    }

    public function test_private_attachment_is_stored_outside_public_and_linked_to_the_lead(): void
    {
        Storage::fake('local');
        $payload = $this->modelPayload(['attachment' => UploadedFile::fake()->create('schita.pdf', 200, 'application/pdf')]);

        $this->post('/api/leads', $payload, ['Accept' => 'application/json'])->assertCreated();

        $doc = LeadDocument::firstOrFail();
        $this->assertSame('local', $doc->disk);
        $this->assertSame('schita.pdf', $doc->original_name);
        $this->assertStringStartsWith('leads/'.Lead::first()->id.'/', $doc->path);
        Storage::disk('local')->assertExists($doc->path);
        $this->assertStringNotContainsString('public', $doc->path);

        $bad = $this->leadPayload(['attachment' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')]);
        $this->post('/api/leads', $bad, ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_classic_post_without_js_redirects_with_reference_and_keeps_state_on_error(): void
    {
        $from = '/cabane-case-lemn/poiana-marului/';
        $bad = $this->modelPayload(['name' => '', 'message' => 'Text care trebuie păstrat']);
        $res = $this->from($from)->post('/cerere/', $bad);
        $res->assertRedirect()->assertSessionHasErrors(['name']);
        $this->assertStringEndsWith($from.'#cerere-model', $res->headers->get('Location'));
        $html = $this->get($from)->getContent();
        $this->assertStringContainsString('Text care trebuie păstrat', $html);
        $this->assertStringContainsString($bad['idempotency_key'], $html); // aceeași cheie la retrimitere

        $good = ['name' => 'Ion Test'] + $bad;
        $res = $this->from($from)->post('/cerere/', $good);
        $res->assertRedirect()->assertSessionHas('lead_ok');
        $html = $this->get($from)->getContent();
        $this->assertStringContainsString(Lead::first()->reference, $html);
        $this->assertStringContainsString('Cererea a fost înregistrată', $html);
        $this->from($from)->post('/cerere/', $good);
        $this->assertSame(1, Lead::count());
    }

    public function test_contact_page_and_form(): void
    {
        $html = $this->get('/contact/')->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
        $this->assertStringContainsString('name="idempotency_key"', $html);
        $this->postJson('/api/leads', $this->leadPayload())->assertCreated();
        $this->assertSame('contact', Lead::first()->source);
        $this->assertSame(0, Quote::count());
    }
}
