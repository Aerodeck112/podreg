<?php

namespace Tests\Feature\Chat;

use App\Domain\Chat\Handoff;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Chat\Unanswered;
use App\Models\Lead;
use App\Models\OutboxMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Escaladare și lead: acord explicit, o singură intrare (LeadIntake), fără a cere din nou ce s-a spus deja. */
class ChatHandoffTest extends ChatTestCase
{
    public function test_does_not_ask_again_for_data_already_given_in_the_session(): void
    {
        $this->ask('Bună, mă numesc Ion Popescu și am teren lângă Brașov. Telefonul meu e 0744 111 222.');
        $res = $this->ask('Vreau să vorbesc cu cineva');

        $this->assertSame([], $res->json('handoff.fields'));
        $this->assertStringContainsString('Am deja datele tale de contact', $res->json('text'));
        foreach (['numele tău', 'un telefon sau un e-mail', 'localitatea'] as $asked) {
            $this->assertStringNotContainsString('Îmi trebuie doar '.$asked, $res->json('text'));
        }
        $this->assertStringNotContainsString('0744', $res->json('text')); // nu repetă datele în clar
        $this->assertSame(0, Lead::count());

        $res = $this->ask('Da, te rog');
        $lead = Lead::firstOrFail();
        $this->assertSame('done', $res->json('handoff.stage'));
        $this->assertSame('Ion Popescu', $lead->name);
        $this->assertSame('0744 111 222', $lead->phone);
        $this->assertSame('Brașov', $lead->location);
        $this->assertSame('chat', $lead->source);
        $this->assertNotNull($lead->consents['privacy'] ?? null);
    }

    public function test_asks_only_for_what_is_missing(): void
    {
        $this->ask('Îmi puteți scrie pe ana@example.test');
        $res = $this->ask('Vreau să vorbesc cu cineva');

        $this->assertSame(['name'], $res->json('handoff.fields'));
        $this->assertStringContainsString('Îmi trebuie doar numele tău', $res->json('text'));
        $this->assertStringContainsString('Am deja: e-mailul', $res->json('text'));
        $this->assertStringNotContainsString('un telefon sau un e-mail', $res->json('text'));

        $this->ask('Da');
        $res = $this->ask('Ana Pop');
        $lead = Lead::firstOrFail();
        $this->assertSame('Ana Pop', $lead->name);
        $this->assertSame('ana@example.test', $lead->email);
        $this->assertSame('email', $lead->preferred_channel);
        $this->assertSame($lead->reference, $res->json('lead_reference'));
    }

    public function test_no_lead_without_explicit_consent_and_decline_cancels(): void
    {
        $this->ask('Vreau să vorbesc cu cineva');
        $res = $this->ask('Nu, mulțumesc');
        $this->assertStringContainsString('nu trimit nimic', $res->json('text'));
        $this->assertSame(0, Lead::count());
        $this->assertNull($this->conversation()->stateGet('handoff.stage'));

        // formular fără bifa de acord: nimic
        $this->ask('', null, 'ro', ['action' => 'handoff_submit', 'fields' => ['name' => 'Ana Pop', 'phone' => '0722 123 456', 'consent' => false]]);
        $this->assertSame(0, Lead::count());
    }

    public function test_form_submit_with_consent_creates_exactly_one_lead_and_is_idempotent(): void
    {
        $this->ask('Vreau să fiu sunat', '/cabane-case-lemn/poiana-marului/');
        $payload = ['action' => 'handoff_submit', 'fields' => ['name' => 'Ana Pop', 'phone' => '0722 123 456', 'email' => 'nu-e-email', 'consent' => true]];
        $first = $this->ask('', null, 'ro', $payload);
        $again = $this->ask('', null, 'ro', $payload);                 // dublu click
        $third = $this->ask('Vreau să vorbesc cu cineva');            // aceeași intenție, aceeași conversație

        $this->assertSame(1, Lead::count());
        $lead = Lead::firstOrFail();
        $this->assertNull($lead->email); // e-mail invalid: ignorat, nu inventat
        $this->assertSame('chat:'.$this->conversation()->id.':handoff', $lead->idempotency_key);
        $this->assertSame($lead->reference, $first->json('lead_reference'));
        $this->assertSame($lead->reference, $again->json('lead_reference'));
        $this->assertStringContainsString($lead->reference, $third->json('text'));
        $this->assertSame($lead->id, app(Handoff::class)->create($this->conversation()->refresh())->id);
        $this->assertSame(1, Lead::count());
        // notificarea internă pleacă prin outbox, nu direct
        $this->assertGreaterThan(0, OutboxMessage::where('type', 'lead.internal_notification')->count());
    }

    public function test_no_answer_then_accepting_the_transfer_carries_summary_and_country(): void
    {
        $this->ask('Livrați în Franța o piscină din lemn?');
        $this->ask('Da');
        $this->ask('Sunt Marie Dupont, marie@example.test');

        $lead = Lead::firstOrFail();
        $this->assertSame('FR', $lead->country);
        $this->assertSame('Marie Dupont', $lead->name);
        $this->assertStringContainsString('asistentul nu a avut un răspuns cu sursă', $lead->message);
        $this->assertStringContainsString('piscină din lemn', $lead->message);
        $this->assertStringContainsString('De verificat', $lead->message);
        $this->assertTrue((bool) $lead->wants_call);
    }

    public function test_escalation_works_in_the_page_language(): void
    {
        $res = $this->ask('I want to talk to someone', '/en/', 'en');
        $this->assertStringContainsString('You can call us on +40 752 675 675', $res->json('text'));
        $this->assertSame('offered', $res->json('handoff.stage'));

        $this->token = null;
        $res = $this->ask('Je souhaite parler à quelqu\'un', '/fr/', 'fr');
        $this->assertStringContainsString('Vous pouvez nous appeler', $res->json('text'));

        $this->token = null;
        $res = $this->ask('Искам да говоря с някого', '/bg/', 'bg');
        $this->assertStringContainsString('Можете да ни се обадите', $res->json('text'));
        $this->assertSame('bg', $this->conversation()->locale);
    }

    public function test_conversation_is_anonymous_and_personal_data_is_encrypted_at_rest(): void
    {
        $res = $this->ask('Mă numesc Ion Popescu, 0744 111 222');
        $token = $res->json('token');
        $this->assertGreaterThanOrEqual(40, strlen($token));
        $row = DB::table('chat_conversations')->first();
        $this->assertNotSame($token, $row->token_hash);
        $this->assertStringNotContainsString('Popescu', (string) $row->state);
        $this->assertStringNotContainsString('0744', (string) $row->state);
        foreach (DB::table('chat_messages')->pluck('body') as $raw) {
            $this->assertStringNotContainsString('0744', $raw);
        }
        // un token necunoscut nu dă acces la altă conversație
        $this->token = str_repeat('x', 48);
        $this->ask('Vreau să vorbesc cu cineva');
        $this->assertSame(2, Conversation::count());
        $this->assertNull($this->conversation()->stateGet('contact.name'));
    }

    public function test_retention_job_deletes_old_conversations(): void
    {
        $this->ask('Vreau să vorbesc cu cineva');
        $old = $this->conversation();
        $old->forceFill(['last_activity_at' => now()->subDays(120)])->save();
        $this->token = null;
        $this->ask('Este montajul inclus la Poiana Mărului?');

        Artisan::call('chat:purge');
        $this->assertSame(1, Conversation::count());
        $this->assertSame(0, Message::where('conversation_id', $old->id)->count());
        $this->assertNotSame($old->id, Conversation::first()->id);
    }

    public function test_contact_details_in_a_question_do_not_prevent_the_answer(): void
    {
        foreach ([
            'Mă numesc Ion Exemplu, telefon 0700 000 000. Este montajul inclus?',
            'Este montajul inclus? Numărul meu de telefon este 0700 000 000, e-mailul: ion@example.test',
        ] as $question) {
            $this->token = null;
            $res = $this->ask($question, '/cabane-case-lemn/poiana-marului/');
            $this->assertTrue($res->json('answered'), $question);
            $this->assertStringContainsString('Nu este inclus', $res->json('text'));
            $this->assertStringNotContainsString('0700', $res->json('text'));
        }
        $this->assertSame(0, Unanswered::count());
    }
}
