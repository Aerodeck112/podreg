<?php

namespace Tests\Feature\Chat;

use App\Models\Chat\KnowledgeChunk;
use App\Models\Chat\Unanswered;
use App\Models\Lead;
use Database\Seeders\Tiny22DraftSeeder;

/** Cele 5 exemple din mandat (§10), cu furnizorul implicit (local, fără rețea). */
class ChatAcceptanceTest extends ChatTestCase
{
    private const PM = '/cabane-case-lemn/poiana-marului/';

    public function test_1_teren_langa_brasov_with_approved_answer_cites_source_and_remembers_the_town(): void
    {
        $this->approveFaq('Am teren. Ce trebuie pregătit?');
        $res = $this->ask('Am teren lângă Brașov, ce trebuie pregătit?')->assertOk();

        $this->assertTrue($res->json('answered'));
        $this->assertStringContainsString('acces pentru camion', $res->json('text'));
        $this->assertStringContainsString('fundația', $res->json('text'));
        $this->assertNotEmpty($res->json('sources'));
        $this->assertSame('Răspuns verificat de echipa PODREG', $res->json('sources.0.title'));
        // nu inventează cost de transport și nu dă sfaturi de autorizare
        $this->assertDoesNotMatchRegularExpression('/\d+\s*(EUR|lei|RON|€)/u', $res->json('text'));
        $this->assertStringNotContainsStringIgnoringCase('nu ai nevoie de autoriza', $res->json('text'));
        $this->assertSame('Brașov', $this->conversation()->stateGet('contact.location'));
    }

    public function test_1b_teren_langa_brasov_without_approved_content_says_what_must_be_checked_and_offers_transfer(): void
    {
        $res = $this->ask('Am teren lângă Brașov, ce trebuie pregătit?')->assertOk();

        $this->assertFalse($res->json('answered'));
        $this->assertStringContainsString('Nu pot confirma asta de aici', $res->json('text'));
        $this->assertStringContainsString('Trebuie verificat', $res->json('text'));
        $this->assertStringContainsString('Vrei să trimit', $res->json('text'));
        $this->assertSame('offered', $res->json('handoff.stage'));
        $this->assertSame([], $res->json('sources'));
        $this->assertSame(1, Unanswered::count());
        $this->assertSame(0, Lead::count()); // fără acord nu se creează nimic
    }

    public function test_2_montaj_poiana_marului_is_answered_from_the_kit_package_with_source(): void
    {
        $res = $this->ask('Este montajul inclus la Poiana Mărului?', self::PM)->assertOk();

        $this->assertTrue($res->json('answered'));
        $text = $res->json('text');
        $this->assertStringContainsString('Nu este inclus', $text);
        $this->assertStringContainsString('Montajul pe teren', $text);
        $this->assertStringContainsString('Transportul și montajul pe teren se calculează separat', $text);
        $this->assertSame(self::PM, $res->json('sources.0.url'));
        $this->assertSame('Cabana Poiana Mărului', $res->json('sources.0.title'));
        $this->assertSame('Cabana Poiana Mărului', $res->json('context'));
        // nu inventează un preț de montaj
        $this->assertDoesNotMatchRegularExpression('/\d[\d.]*\s*(EUR|lei|RON|€)/u', $text);
    }

    public function test_2b_montaj_works_from_the_model_page_context_without_naming_the_model(): void
    {
        $res = $this->ask('Este montajul inclus?', self::PM);
        $this->assertTrue($res->json('answered'));
        $this->assertSame(self::PM, $res->json('sources.0.url'));
        $this->assertSame($this->item('poiana-marului')->id, $this->conversation()->catalog_item_id);
    }

    public function test_2c_price_comes_only_from_the_pricing_service(): void
    {
        $res = $this->ask('Cât costă?', self::PM);
        $this->assertStringContainsString('de la 56.960 EUR, fără TVA, EXW Răstolița', $res->json('text'));
        $this->assertSame(self::PM, $res->json('sources.0.url'));
        $this->assertStringNotContainsString('42.750', $res->json('text')); // 114 × 375 nu apare niciodată
        $this->assertStringNotContainsString('375', $res->json('text'));
    }

    public function test_3_casa_22_in_franta_without_validated_sheet_promises_nothing(): void
    {
        $this->seed(Tiny22DraftSeeder::class);
        $res = $this->ask('Pot primi casa de 22 m² în Franța?')->assertOk();

        $this->assertFalse($res->json('answered'));
        $text = $res->json('text');
        $this->assertStringContainsString('Nu pot confirma asta de aici', $text);
        $this->assertStringContainsString('fișa Tiny House 22 m²', $text);
        $this->assertStringContainsString('în curs de validare', $text);
        $this->assertStringContainsString('condițiile de livrare în afara României', $text);
        $this->assertStringContainsString('Vrei să trimit', $text);
        $this->assertSame('offered', $res->json('handoff.stage'));
        $this->assertSame([], $res->json('sources'));
        foreach (['Da,', 'livrăm în Franța', 'putem livra', 'EUR', '23'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $text);
        }
        $this->assertSame('FR', $this->conversation()->stateGet('contact.country'));
        $this->assertSame('unpublished', Unanswered::first()->reason);
    }

    public function test_4_diferenta_fata_de_23_does_not_mix_products_or_reveal_the_draft_sku(): void
    {
        $this->seed(Tiny22DraftSeeder::class);
        $this->assertSame(0, KnowledgeChunk::where('title', 'like', '%22%')->count()); // SKU-ul draft nu este în index

        $this->ask('Pot primi casa de 22 m² în Franța?');
        $res = $this->ask('Care este diferența față de 23?')->assertOk();

        $text = $res->json('text');
        $this->assertFalse($res->json('answered'));
        $this->assertStringContainsString('Nu pot compara', $text);
        $this->assertStringContainsString('datele unui model nu se aplică altuia', $text);
        $this->assertStringContainsString('Tiny House 23', $text); // trimite la ce este publicat
        $this->assertSame('/tiny-house-23/', $res->json('sources.0.url'));
        // nimic din fișa nepublicată și niciun preț/suprafață atribuit
        foreach (['11.700', 'EUR', 'm²', 'stoc', 'avans'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $text);
        }
        $this->assertSame('offered', $res->json('handoff.stage'));
    }

    public function test_4b_question_about_22_never_gets_tiny_house_23_data_even_on_the_23_page(): void
    {
        $res = $this->ask('Cât costă casa de 22 m²?', '/tiny-house-23/');
        $this->assertFalse($res->json('answered'));
        $this->assertStringNotContainsString('11.700', $res->json('text'));
        $this->assertSame([], $res->json('sources'));

        // iar despre 23, pe pagina lui, prețul public apare normal
        $this->token = null;
        $res = $this->ask('Cât costă?', '/tiny-house-23/');
        $this->assertStringContainsString('11.700 EUR', $res->json('text'));
    }

    public function test_5_vreau_sa_vorbesc_cu_cineva_escalates_and_creates_the_lead_only_with_consent(): void
    {
        $res = $this->ask('Vreau să vorbesc cu cineva', self::PM)->assertOk();
        $this->assertStringContainsString('+40 752 675 675', $res->json('text'));
        $this->assertSame('offered', $res->json('handoff.stage'));
        $this->assertSame(['name', 'contact'], $res->json('handoff.fields'));
        $this->assertSame(0, Lead::count());

        $res = $this->ask('Da');
        $this->assertSame('collecting', $res->json('handoff.stage'));
        $this->assertSame(0, Lead::count());

        $res = $this->ask('Mă numesc Ana Pop, 0722 123 456');
        $this->assertSame('done', $res->json('handoff.stage'));
        $lead = Lead::firstOrFail();
        $this->assertSame($lead->reference, $res->json('lead_reference'));
        $this->assertStringContainsString($lead->reference, $res->json('text'));
        $this->assertSame('chat', $lead->source);
        $this->assertTrue((bool) $lead->wants_call);
        $this->assertSame('Ana Pop', $lead->name);
        $this->assertSame('0722 123 456', $lead->phone);
        $this->assertSame('phone', $lead->preferred_channel);
        $this->assertSame('ro', $lead->locale);
        $this->assertSame($this->item('poiana-marului')->id, $lead->catalog_item_id);
        $this->assertStringContainsString('a cerut să vorbească cu cineva', $lead->message);
        $this->assertStringContainsString('Cabana Poiana Mărului', $lead->message);
        $this->assertSame($lead->id, $this->conversation()->lead_id);
        // nu promite o oră
        $this->assertDoesNotMatchRegularExpression('/\d+\s*(minute|ore|h)\b/u', $res->json('text'));
    }
}
