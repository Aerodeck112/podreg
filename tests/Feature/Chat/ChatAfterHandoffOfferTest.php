<?php

namespace Tests\Feature\Chat;

use App\Models\Lead;

/** QA M4: oferta de transfer nu blochează conversația — o întrebare nouă primește răspuns normal, iar oferta rămâne disponibilă. */
class ChatAfterHandoffOfferTest extends ChatTestCase
{
    private const PAGE = '/cabane-case-lemn/poiana-marului/';

    public function test_a_new_question_after_the_handoff_offer_gets_a_normal_answer_and_the_offer_stays_open(): void
    {
        $offer = $this->ask('Am teren lângă Brașov, ce trebuie pregătit?', self::PAGE);
        $this->assertFalse($offer->json('answered'));
        $this->assertSame('offered', $offer->json('handoff.stage'));

        foreach (['Este montajul inclus la Poiana Mărului?' => 'Montajul pe teren', 'Cât costă Poiana Mărului?' => '56.960 EUR'] as $question => $expected) {
            $res = $this->ask($question, self::PAGE);
            $this->assertTrue($res->json('answered'), $question);
            $this->assertStringContainsString($expected, $res->json('text'));
            $this->assertStringNotContainsString('Nu pot confirma', $res->json('text'));
            $this->assertNotEmpty($res->json('sources'));
            $this->assertNull($res->json('handoff'), 'răspunsul normal nu repetă întrebarea de transfer');
            $this->assertSame(['stage' => 'offered', 'fields' => ['name', 'contact']], $res->json('handoff_open'), 'oferta rămâne disponibilă');
        }
        $this->assertSame('offered', $this->conversation()->stateGet('handoff.stage'));
        $this->assertSame(0, Lead::count());

        // oferta încă funcționează după răspunsurile normale
        $this->assertSame('collecting', $this->ask('Da, te rog')->json('handoff.stage'));
    }

    public function test_a_question_while_contact_details_are_being_collected_is_answered_too(): void
    {
        $this->ask('Vreau să vorbesc cu cineva', self::PAGE);
        $this->assertSame('collecting', $this->ask('Da')->json('handoff.stage'));

        $res = $this->ask('Este montajul inclus la Poiana Mărului?', self::PAGE);
        $this->assertTrue($res->json('answered'));
        $this->assertStringContainsString('Montajul pe teren', $res->json('text'));
        $this->assertSame('collecting', $res->json('handoff_open.stage'));
        $this->assertNotSame('Poiana Mărului', $this->conversation()->stateGet('contact.name'));
        $this->assertSame(0, Lead::count());

        // datele cerute, date după aceea, încheie transferul
        $this->ask('Ion Popescu');
        $done = $this->ask('0744 111 222');
        $this->assertSame('done', $done->json('handoff.stage'));
        $this->assertSame(1, Lead::count());
        $this->assertNull($this->ask('Cât costă Poiana Mărului?', self::PAGE)->json('handoff_open'));
    }

    public function test_declining_closes_the_offer(): void
    {
        $this->ask('Am teren lângă Brașov, ce trebuie pregătit?', self::PAGE);
        $this->postJson('/chat/message', ['token' => $this->token, 'locale' => 'ro', 'action' => 'handoff_cancel'])->assertOk();
        $this->assertNull($this->ask('Cât costă Poiana Mărului?', self::PAGE)->json('handoff_open'));
    }
}
