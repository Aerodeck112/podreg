<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Reports\AnomalyScanner;
use App\Domain\Import\Wp\PageExtractor;
use Tests\TestCase;

class PageExtractorTest extends TestCase
{
    private function extract(string $fixture, string $url): array
    {
        config(['import.base_url' => 'https://legacy.test/']);

        return app(PageExtractor::class)->extract((string) file_get_contents(database_path("fixtures/import/site/$fixture")), $url);
    }

    public function test_extracts_semantics_from_a_builder_page(): void
    {
        $x = $this->extract('item.html', 'https://legacy.test/cabane-case-lemn/model-test/');

        $this->assertSame('MODEL TEST', $x['title']);
        $this->assertSame(['MODEL TEST'], $x['h1']);
        $this->assertSame('https://legacy.test/cabane-case-lemn/model-test/', $x['seo']['canonical']);
        $this->assertSame('ro', $x['locale']);
        $this->assertSame('https://legacy.test/en/cabane-case-lemn/model-test/', $x['seo']['hreflang']['en']);
        $this->assertFalse($x['is_challenge']);
        $this->assertSame(64, strlen($x['extract_hash']));

        // imaginea mare câștigă în fața miniaturii; lazy-load, fundal CSS și og:image sunt văzute
        $byKey = collect($x['images'])->keyBy('key');
        $this->assertStringEndsWith('/foto-1.jpg', $byKey['wpmedia:/wp-content/uploads/2026/01/foto-1.jpg']['url']);
        $this->assertSame('Fațada principală', $byKey['wpmedia:/wp-content/uploads/2026/01/foto-1.jpg']['caption']);
        $this->assertSame('plan', $byKey['wpmedia:/wp-content/uploads/2026/01/plan-parter.png']['role']);
        $this->assertSame('Plan parter', $byKey['wpmedia:/wp-content/uploads/2026/01/plan-parter.png']['alt']);
        $this->assertSame('background', $byKey['wpmedia:/wp-content/uploads/2026/01/fundal-model.jpg']['role']);
        $this->assertFalse($byKey->has('wpmedia:/wp-content/themes/plank/images/decor.png'), 'Decorul temei nu este media editorială.');

        $this->assertStringEndsWith('/tur.mp4', $x['videos'][0]['url']);
        $this->assertStringEndsWith('/fisa-tehnica.pdf', $x['documents'][0]['url']);
        $this->assertSame('tours.example.test', $x['embeds'][0]['provider']);
        $this->assertContains('telefon', $x['forms'][0]['fields']);
        $this->assertSame('post', $x['forms'][0]['method'], 'Formularul este doar inventariat, niciodată trimis.');

        // prețul rămâne text brut, cu contextul lui
        $this->assertSame('44,875 Euro*', $x['prices'][0]['raw']);
        $this->assertSame('EUR', $x['prices'][0]['currency']);
        $this->assertSame('excluded', $x['prices'][0]['vat_mode']);
        $this->assertTrue($x['prices'][0]['is_from']);
        $this->assertTrue($x['prices'][0]['has_asterisk']);
        $this->assertNull($x['prices'][0]['amount_minor'], 'Separatorul ambiguu nu se convertește.');
        $this->assertNotNull($x['prices'][0]['ambiguity']);
        $this->assertStringStartsWith('*', $x['asterisk_notes'][0]);

        // scripturile vechi nu ajung în blocuri sau în text
        $all = json_encode($x['blocks'], JSON_UNESCAPED_UNICODE).$x['text'];
        $this->assertStringNotContainsString('alert(', $all);
        $this->assertStringNotContainsString('<script', $all);
        $this->assertStringNotContainsString('onclick', $all);
        $this->assertGreaterThan(0.9, $x['raw_text_length'] ? mb_strlen($x['text']) / $x['raw_text_length'] : 1);

        // extragerea este deterministă (aceeași pagină → același hash)
        $this->assertSame($x['extract_hash'], $this->extract('item.html', 'https://legacy.test/cabane-case-lemn/model-test/')['extract_hash']);
    }

    public function test_extracts_menu_footer_and_site_level_anomalies(): void
    {
        $x = $this->extract('home.html', 'https://legacy.test/');

        $labels = array_column($x['menu'], 'label');
        $this->assertContains('CABANE', $labels);
        $cabane = collect($x['menu'])->firstWhere('label', 'CABANE');
        $this->assertContains('https://legacy.test/cabana-radacina/', array_column($cabane['children'], 'url'));
        $this->assertNotEmpty($x['logo']);
        $this->assertNotEmpty($x['footer']['links']);

        $codes = array_column(app(AnomalyScanner::class)->site($x), 'code');
        $this->assertContains('footer_cookie_link_wrong', $codes);
        $this->assertContains('footer_demo_social', $codes);
    }

    public function test_price_finder_keeps_raw_text_and_ignores_non_prices(): void
    {
        $found = PageExtractor::findPrices("Preț pornind de la (fără TVA): 11.700 Euro*\nSuprafață 23 m², an 2024, tel. 0752 675 675\nFoișor: 7,468 lei* | Terasă 5,339 € | tarif între 500 și 1000 RON | 56.960 EUR");
        $this->assertSame(['11.700 Euro*', '7,468 lei*', '5,339 €', '1000 RON', '56.960 EUR'], array_column($found, 'raw'));
        $this->assertSame(['EUR', 'RON', 'EUR', 'RON', 'EUR'], array_column($found, 'currency'));
        $this->assertSame([], PageExtractor::findPrices('Suprafață construită 50 m², 3 camere, cod 2024-11.'));
    }
}
