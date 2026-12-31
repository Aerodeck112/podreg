<?php

namespace Tests\Feature\Public;

use App\Models\ItemOption;
use App\Models\Price;
use App\Models\Quote;

class ModelPageTest extends PublicTestCase
{
    public function test_poiana_marului_shows_model_price_and_never_the_generic_formula(): void
    {
        $html = $this->get('/cabane-case-lemn/poiana-marului/')->assertOk()->getContent();

        $this->assertStringContainsString('de la', $html);
        $this->assertStringContainsString('56.960 EUR', $html);
        $this->assertMatchesRegularExpression('/de la\s*(<[^>]+>\s*)*56\.960 EUR/u', $html);
        $this->assertStringContainsString('fără TVA', $html);
        $this->assertStringContainsString('EXW Răstolița', $html);
        $this->assertStringContainsString('114 m²', $html);
        foreach (['42.750', '42750', '4275000', '375'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, (string) preg_replace('#<style\b[^>]*>.*?</style>#si', '', $html), "„{$forbidden}” nu are voie să apară");
        }
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
        $this->assertStringContainsString('Vezi devizul rapid', $html);
        $this->assertStringContainsString('Ce ai vrea să schimbi sau să afli?', $html);
        // kit vs. cost complet apare în pagină înaintea întrebării despre buget
        $this->assertLessThan(strpos($html, 'name="budget"'), strpos($html, 'prețul kitului nu este costul complet'));
        $this->assertSame(0, Quote::count(), 'vizualizarea paginii nu înregistrează devize');
    }

    public function test_quick_quote_json_is_the_public_array(): void
    {
        $item = $this->item('poiana-marului');
        $json = $this->postJson('/api/quote', ['item_id' => $item->id])->assertOk()->json();

        $this->assertSame('public', $json['visibility']);
        $this->assertSame('56.960 EUR', $json['known']);
        $this->assertSame(5696000, $json['known_minor']);
        $this->assertTrue($json['is_from']);
        $this->assertFalse($json['requires_offer']);
        $this->assertSame('excluded', $json['vat_mode']);
        $this->assertSame('EXW Răstolița', $json['delivery_terms']);
        $this->assertSame('package', $json['lines'][0]['kind']);
        $this->assertArrayNotHasKey('internal', $json);
        $this->assertSame(0, Quote::count());
    }

    public function test_ticked_terrace_requires_offer_and_total_is_unchanged(): void
    {
        $item = $this->item('poiana-marului');
        $terrace = $item->options->firstWhere('code', 'terasa-30');

        $json = $this->postJson('/api/quote', ['item_id' => $item->id, 'option_ids' => [$terrace->id]])->assertOk()->json();
        $this->assertSame(5696000, $json['known_minor']);
        $this->assertTrue($json['requires_offer']);
        $line = collect($json['lines'])->firstWhere('code', 'terasa-30');
        $this->assertSame('quote_required', $line['kind']);
        $this->assertNull($line['amount']);

        // aceeași stare, randată pe server (fără JS)
        $html = $this->get('/cabane-case-lemn/poiana-marului/?opt[]='.$terrace->id)->assertOk()->getContent();
        $this->assertStringContainsString('Necesită ofertă', $html);
        $this->assertStringContainsString('Total cunoscut', $html);
        $this->assertStringContainsString('56.960 EUR', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.config('app.url').'/cabane-case-lemn/poiana-marului/">', $html);
    }

    public function test_foreign_option_ids_are_ignored_and_unknown_item_is_404(): void
    {
        $item = $this->item('poiana-marului');
        $other = ItemOption::create(['catalog_item_id' => $this->item('tiny-house-23')->id, 'code' => 'x', 'title' => ['ro' => 'X'], 'kind' => 'optional']);
        $json = $this->postJson('/api/quote', ['item_id' => $item->id, 'option_ids' => [$other->id, 999999]])->assertOk()->json();
        $this->assertSame([], $json['input']['option_ids']);
        $this->postJson('/api/quote', ['item_id' => 999999])->assertNotFound();
        $this->postJson('/api/quote', [])->assertStatus(422);
    }

    public function test_unconfirmed_price_is_shown_exactly_as_on_the_old_site_and_never_calculated(): void
    {
        // Decizia #13: șirul de pe site se afișează literal; nu intră în calcul, în deviz sau în date structurate.
        $html = $this->get('/cabane-case-lemn/cabana-saint-denis/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-price-raw>44,875 EUR</', $html);
        $this->assertStringContainsString('preț afișat ca pe site; devizul calculat necesită confirmare', $html);
        foreach (['44.875', '44875', '448,75', '4487500'] as $forbidden) { // nicio interpretare a valorii
            $this->assertStringNotContainsString($forbidden, $html);
        }
        $this->assertStringNotContainsString('data-price-amount', $html);
        $this->assertStringNotContainsString('price__from', $html);
        $this->assertStringContainsString('Necesită ofertă', $html);
        foreach ($this->jsonLd($html) as $node) {
            $this->assertNotSame('Product', $node['@type'] ?? null);
        }
        $raw = $this->postJson('/api/quote', ['item_id' => $this->item('cabana-saint-denis')->id])->assertOk();
        $this->assertNull($raw->json('known'));
        $this->assertTrue($raw->json('requires_offer'));
        $this->assertStringNotContainsString('44', $raw->getContent());

        $this->assertMatchesRegularExpression('/data-price-raw>44,875 EUR</', $this->get('/cabane-case-lemn/')->getContent());
    }

    public function test_without_any_source_string_an_unpriced_model_shows_price_by_offer(): void
    {
        $item = $this->item('cabana-saint-denis');
        Price::where('priceable_id', $item->id)->where('priceable_type', $item->getMorphClass())->delete();
        $html = $this->get('/cabane-case-lemn/cabana-saint-denis/')->assertOk()->getContent();
        $this->assertStringContainsString('Preț prin ofertă', $html);
        $this->assertStringNotContainsString('data-price-raw', $html);
    }

    public function test_email_only_model_exposes_no_amount_in_html_or_api(): void
    {
        $item = $this->item('casuta-de-gradina-din-lemn-profilat');
        $item->update(['price_display' => 'email_only']);

        $html = $this->get('/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/')->assertOk()->getContent();
        foreach (['4.100', '4100', '410000'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }
        $this->assertStringContainsString('Deviz pe e-mail', $html);
        foreach ($this->jsonLd($html) as $node) {
            $this->assertNotSame('Product', $node['@type'] ?? null);
        }
        $raw = $this->postJson('/api/quote', ['item_id' => $item->id])->assertOk()->getContent();
        foreach (['4.100', '4100', '410000'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }
        // nici în listă / homepage
        $this->assertStringNotContainsString('4.100', $this->get('/casute-de-lemn/')->getContent());
    }

    public function test_technical_sheet_lists_only_known_fields_and_hides_sources_from_visitors(): void
    {
        $html = $this->get('/cabane-case-lemn/poiana-marului/')->getContent();
        $this->assertStringContainsString('Suprafață construită', $html);
        $this->assertStringContainsString('Terasă (opțională)', $html);
        $this->assertStringNotContainsString('Suprafață utilă', $html);
        $this->assertStringNotContainsString('Suprafață desfășurată', $html);
        $this->assertStringNotContainsString('Mandat VITIM', $html);
    }

    public function test_category_cards_show_construction_type_and_delivery_stage_separately(): void
    {
        $html = $this->get('/cabane-case-lemn/')->assertOk()->getContent();
        $this->assertStringContainsString('Tip construcție', $html);
        $this->assertStringContainsString('Stadiu livrare', $html);
        $this->assertStringContainsString('Kit pentru automontaj', $html);
        $this->assertStringContainsString('Proiect executat', $html);
        $this->assertStringContainsString('de la', $html);
        $this->assertStringContainsString('56.960 EUR', $html);
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
    }

    public function test_root_level_legacy_paths_resolve(): void
    {
        $html = $this->get('/tiny-house-23/')->assertOk()->getContent();
        $this->assertStringContainsString('11.700 EUR', $html);
        $this->assertStringNotContainsString('22 m²', $html);
    }

    public function test_expired_price_is_not_shown(): void
    {
        $item = $this->item('casuta-de-gradina-din-lemn-profilat');
        Price::where('priceable_id', $item->id)->where('priceable_type', $item->getMorphClass())->update(['valid_until' => now()->subDay()->toDateString()]);
        $html = $this->get('/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/')->assertOk()->getContent();
        $this->assertStringNotContainsString('4.100', $html);
        $this->assertStringContainsString('Preț prin ofertă', $html);
    }
}
