<?php

namespace Tests\Feature\Public;

use App\Domain\Cms\BlockRegistry;
use App\Http\Controllers\Cms\PreviewController;
use App\Models\Category;
use App\Models\Lead;
use App\Models\Page;
use App\Models\Quote;
use App\Support\Settings;
use App\View\Content;
use App\View\ItemPresenter;
use App\View\Nav;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * „Datele identic cum sunt pe site” (decizia #13): conținutul importat din snapshot apare literal și în aceeași ordine.
 * Baza de test are ȘI datele pilot (aceleași coduri), ca regresiile de preț să fie verificate împreună cu importul.
 */
class SnapshotFidelityTest extends PublicTestCase
{
    private const DIR = 'database/fixtures/import/site-snapshot/';

    private static array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('podreg:import:load-snapshot')->assertExitCode(0);
        Content::flush();
        ItemPresenter::flush();
        Nav::flush();
    }

    private function snap(string $file): array
    {
        return self::$files[$file] ??= json_decode(file_get_contents(base_path(self::DIR.$file.'.json')), true);
    }

    private function entity(string $file, string $code): array
    {
        return collect($this->snap($file))->firstWhere('code', $code);
    }

    private function pathOf(array $e): string
    {
        return substr($e['source_key'], 3); // "wp:/a/b/" → "/a/b/"
    }

    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    private function pageText(string $html): string
    {
        return $this->text(preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $html));
    }

    private function h1(string $html): string
    {
        $this->assertSame(1, preg_match_all('#<h1[^>]*>(.*?)</h1>#s', $html, $m), 'exact un H1');

        return $this->text($m[1][0]);
    }

    /** First level-1 heading of the snapshot blocks (the old page's H1), else the title. */
    private function expectedH1(array $e): string
    {
        foreach ($e['blocks']['ro'] as $b) {
            if ($b['type'] === 'rich_text' && ($b['heading']['level'] ?? 0) === 1) {
                return $this->text($b['heading']['text']);
            }
        }

        return $this->text($e['title']['ro']);
    }

    /** @return string[] the first paragraphs of the original text, in order */
    private function paragraphs(array $e, int $n = 4): array
    {
        $out = [];
        foreach ($e['blocks']['ro'] as $b) {
            if ($b['type'] !== 'rich_text') {
                continue;
            }
            preg_match_all('#<(p|li)>(.*?)</\1>#su', $b['html'] ?? '', $m);
            foreach ($m[2] as $p) {
                $t = $this->text($p);
                if (mb_strlen($t) > 40 && ! str_contains($t, '{{')) {
                    $out[] = $t;
                }
                if (count($out) >= $n) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /** @return string[] library paths of the gallery pictures, in the order of the old page */
    private function expectedImages(array $e): array
    {
        $paths = collect($this->snap('media'))->whereIn('kind', ['image', 'plan'])->pluck('path', 'source_key');
        $out = [];
        foreach ($e['blocks']['ro'] as $b) {
            foreach ($b['type'] === 'gallery' ? $b['images'] : [] as $im) {
                if (isset($paths[$im['media_key']])) {
                    $out[] = $paths[$im['media_key']];
                }
            }
        }

        return $out;
    }

    /** @return string[] */
    private function renderedImages(string $html): array
    {
        preg_match_all('#<!--content-->(.*?)<!--/content-->#s', $html, $parts);
        preg_match_all('#data-m="([^"]+)"#', implode(' ', $parts[1]), $m);

        return array_map('html_entity_decode', $m[1]);
    }

    private function assertInOrder(array $needles, string $haystack, string $what): void
    {
        $pos = 0;
        foreach ($needles as $needle) {
            $found = mb_strpos($haystack, $needle, $pos);
            $this->assertNotFalse($found, "{$what}: lipsește sau nu e în ordine: „".mb_substr($needle, 0, 80).'…”');
            $pos = $found + mb_strlen($needle);
        }
    }

    private function assertMatchesSnapshot(array $e, string $html, string $what): void
    {
        $this->assertSame($this->expectedH1($e), $this->h1($html), "{$what}: H1");
        $paragraphs = $this->paragraphs($e);
        $this->assertNotEmpty($paragraphs, "{$what}: snapshotul are text");
        $this->assertInOrder($paragraphs, $this->pageText($html), $what);
        $this->assertSame($this->expectedImages($e), $this->renderedImages($html), "{$what}: numărul și ordinea imaginilor");
    }

    public static function models(): array
    {
        return [['poiana-marului'], ['tiny-house-23'], ['tiny-house-caransebes'], ['cabana-saint-denis'], ['cabana-comandau'], ['foisor-gradina-medias'], ['scara-gornesti']];
    }

    /** @dataProvider models */
    #[DataProvider('models')]
    public function test_model_page_matches_the_old_site(string $code): void
    {
        $e = $this->entity('catalog_items', $code);
        $html = $this->get($this->pathOf($e))->assertOk()->getContent();
        $this->assertMatchesSnapshot($e, $html, $code);
        $this->assertStringContainsString('<title>'.e($e['seo']['ro']['title']).'</title>', $html);

        $price = collect($this->snap('prices'))->firstWhere('entity_key', $e['source_key']);
        if ($price) {
            // șirul exact de pe site apare în textul paginii
            $this->assertStringContainsString(rtrim($price['raw_source_value'], '*'), $this->pageText($html), "{$code}: șirul de preț");
        }
        $this->assertStringNotContainsString('podreg.ro/wp-content', $html, 'nicio imagine sau fișier servit de pe site-ul vechi');
    }

    public function test_unapproved_imported_price_is_display_only(): void
    {
        $e = $this->entity('catalog_items', 'tiny-house-caransebes');
        $html = $this->get('/tiny-house-caransebes/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-price-raw>10\.970 €</', $html);
        $this->assertStringContainsString('preț afișat ca pe site; devizul calculat necesită confirmare', $html);
        $this->assertStringContainsString('Necesită ofertă', $html);
        $this->assertStringNotContainsString('data-price-amount', $html);
        foreach (['1097000', '10970.00', '"Offer"', 'lowPrice', 'priceCurrency'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }
        foreach ($this->jsonLd($html) as $node) {
            $this->assertNotSame('Product', $node['@type'] ?? null);
        }
        $this->assertSame(0, Quote::count());
        // cererea pornește fără nicio sumă calculată
        $this->postJson('/api/leads', $this->leadPayload(['form' => 'model', 'intent' => 'modify', 'item_id' => $this->item('tiny-house-caransebes')->id, 'message' => 'Vreau detalii.']))->assertCreated();
        $this->assertNull(Lead::first()->quote?->total_minor);
    }

    public function test_approved_pilot_prices_keep_their_behaviour_next_to_imported_content(): void
    {
        // Încărcarea snapshotului nu atinge câmpurile comerciale ale unei entități existente (prețul aprobat din pilot rămâne public).
        $this->assertSame('public', $this->item('poiana-marului')->price_display);
        ItemPresenter::flush();

        $html = $this->get('/cabane-case-lemn/poiana-marului/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/de la\s*(<[^>]+>\s*)*56\.960 EUR/u', $html);
        $this->assertStringContainsString('fără TVA', $html);
        $this->assertStringContainsString('EXW Răstolița', $html);
        $this->assertDoesNotMatchRegularExpression('/data-price-raw>56\.960 EUR</', $html);
        foreach (['42.750', '42750'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }
        $product = collect($this->jsonLd($html))->firstWhere('@type', 'Product');
        $this->assertSame('56960.00', $product['offers']['lowPrice']);
        $json = $this->postJson('/api/quote', ['item_id' => $this->item('poiana-marului')->id])->assertOk()->json();
        $this->assertSame(5696000, $json['known_minor']);

        // turul virtual și filmul pornesc doar la click
        $this->assertStringContainsString('data-script-embed', $html);
        $this->assertStringContainsString('data-video', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('<script src="https://app.cloudpano.com', $html);
        $this->assertStringNotContainsString('<video', $html);
    }

    public function test_category_page_matches_the_old_site(): void
    {
        foreach (['casute', 'cabane-case'] as $code) {
            $e = $this->entity('categories', $code);
            $html = $this->get($this->pathOf($e))->assertOk()->getContent();
            $this->h1($html);
            $this->assertInOrder($this->paragraphs($e), $this->pageText($html), $code);
            $this->assertSame($this->expectedImages($e), $this->renderedImages($html), "{$code}: imagini");
            $this->assertStringContainsString('<title>'.e($e['seo']['ro']['title']).'</title>', $html);
            // numele modelelor din lista originală, în ordine
            $names = [];
            foreach ($e['blocks']['ro'] as $b) {
                if ($b['type'] === 'rich_text' && ($b['heading']['level'] ?? 0) === 1) {
                    $names[] = $this->text($b['heading']['text']);
                }
            }
            $this->assertInOrder($names, $this->pageText($html), $code);
            $this->assertStringContainsString('Tip construcție', $html);
            $this->assertStringNotContainsString('{{', $html);
        }
    }

    public function test_homepage_keeps_the_new_first_screen_over_the_original_content(): void
    {
        $e = $this->entity('pages', 'home');
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame('Case din lemn masiv, făcute în Răstolița.', $this->h1($html));
        $this->assertStringContainsString('Vreau o casă pe proiectul meu', $html);
        $this->assertStringContainsString('Am teren și caut o casă gata de livrare', $html);
        $text = $this->pageText($html);
        $this->assertInOrder($this->paragraphs($e, 6), $text, 'home');
        $this->assertInOrder(['Construcții solide, eficiente și durabile', 'Construim oriunde', 'Cine suntem?', 'Cel mai vizualizat produs', 'Produsele noastre', 'Scări Interioare', 'Terase și foișoare', 'Hai să discutăm despre proiectul tău'], $text, 'home');
        // prima imagine din sliderul vechi este imaginea primului ecran; restul rămân în ordine
        $images = $this->expectedImages($e);
        $this->assertStringContainsString(pathinfo($images[0], PATHINFO_FILENAME), $html);
        $this->assertSame(array_slice($images, 1), $this->renderedImages($html));
        $this->assertStringContainsString('<title>'.e($e['seo']['ro']['title']).'</title>', $html);
        $this->assertStringNotContainsString('Kitul nu este costul complet al casei', $html); // textele proprii au fost înlocuite
        $this->assertStringContainsString('name="idempotency_key"', $html);
    }

    public static function pages(): array
    {
        return [['servicii'], ['despre-noi'], ['proces'], ['contact'], ['configurator-cabane-lemn'], ['politica-de-cookie']];
    }

    #[DataProvider('pages')]
    public function test_page_matches_the_old_site(string $code): void
    {
        $e = $this->entity('pages', $code);
        $html = $this->get($this->pathOf($e))->assertOk()->getContent();
        $this->assertMatchesSnapshot($e, $html, $code);
        if (in_array($code, ['contact', 'configurator-cabane-lemn'], true)) {
            $this->assertStringContainsString('name="idempotency_key"', $html); // formularul nou, peste textul original
        }
        foreach (['375', 'EUR/m', '€/m'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $this->pageText($html));
        }
    }

    public function test_every_published_snapshot_entity_answers_with_one_h1_and_its_title(): void
    {
        $checked = 0;
        foreach (['categories', 'catalog_items', 'pages'] as $file) {
            foreach ($this->snap($file) as $e) {
                if ($e['status'] !== 'published' || ! in_array('ro', $e['published_locales'] ?? [], true)) {
                    continue;
                }
                $path = $this->pathOf($e);
                $res = $this->get($path);
                $this->assertSame(200, $res->getStatusCode(), "{$path} răspunde 200");
                $html = $res->getContent();
                $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "{$path}: un singur H1");
                $title = $this->text($e['title']['ro']);
                $this->assertStringContainsString($title, $this->pageText($html), "{$path}: titlul „{$title}”");
                $this->assertStringNotContainsString('podreg.ro/wp-content', $html, $path);
                $this->assertStringNotContainsString('ai.vitim.ro', $html, $path);
                $checked++;
            }
        }
        $this->assertGreaterThanOrEqual(55, $checked);
        $this->get('/termeni-si-conditii/')->assertNotFound(); // rămâne ciornă: conține un tarif pe m²
    }

    public function test_theme_demo_pages_are_served_but_never_indexed_or_listed(): void
    {
        $sitemap = $this->get('/sitemap-ro.xml')->assertOk()->getContent();
        $home = $this->get('/')->getContent();
        foreach (['/our-clients/', '/service-plus/', '/privacy-policy/', '/404-page/', '/layouts/header-default/'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html, $path);
            $this->assertStringNotContainsString('<loc>'.config('app.url').$path.'</loc>', $sitemap);
            $this->assertStringNotContainsString('href="'.$path.'"', $home);
        }
        $this->assertStringContainsString('<loc>'.config('app.url').'/servicii/</loc>', $sitemap);
        $this->assertSame(1, substr_count($sitemap, '<loc>'.config('app.url').'/contact/</loc>'));
        $this->assertStringContainsString('<image:loc>', $sitemap);
        $this->assertNotFalse(simplexml_load_string($sitemap));
    }

    public function test_english_is_served_only_where_the_old_site_had_a_translation(): void
    {
        $en = $this->entity('catalog_items', 'cabana-saint-denis');
        $this->assertContains('en', $en['published_locales']);
        // EN neactivată la nivel de site (decizia 20): nimic public, 302 către RO
        $this->assertSame('/cabane-case-lemn/cabana-saint-denis/', $this->get('/en/cabane-case-lemn/cabana-saint-denis/')->assertStatus(302)->headers->get('Location'));
        $this->assertStringNotContainsString('hreflang="en"', $this->get('/cabane-case-lemn/cabana-saint-denis/')->getContent());
        Settings::set('site.published_locales', ['ro', 'en']);
        $html = $this->get('/en/cabane-case-lemn/cabana-saint-denis/')->assertOk()->getContent();
        $this->assertStringContainsString('<html lang="en">', $html);
        $this->assertStringContainsString('hreflang="ro"', $html);
        $this->get('/en/cabane-case-lemn/poiana-marului/')->assertNotFound(); // doar RO pe site
        $this->assertStringNotContainsString('hreflang="en"', $this->get('/cabane-case-lemn/poiana-marului/')->getContent());
    }

    public function test_blocks_saved_by_the_cms_in_contract_shape_render_the_same_content(): void
    {
        $e = $this->entity('catalog_items', 'tiny-house-caransebes');
        $before = $this->get('/tiny-house-caransebes/')->getContent();
        $item = $this->item('tiny-house-caransebes');
        $item->update(['blocks' => ['ro' => BlockRegistry::normalize($item->blocks['ro'])]]); // ce face CMS-ul la salvare
        $this->assertArrayHasKey('data', $item->fresh()->blocks['ro'][0]);

        $after = $this->get('/tiny-house-caransebes/')->assertOk()->getContent();
        $this->assertMatchesSnapshot($e, $after, 'contract');
        $this->assertSame($this->renderedImages($before), $this->renderedImages($after));

        // un bloc editat în CMS se citește din `data`; unul dezactivat dispare
        $blocks = $item->fresh()->blocks['ro'];
        $idx = collect($blocks)->search(fn ($b) => $b['type'] === 'rich_text' && str_contains($b['data']['html'], '<p>'));
        $blocks[$idx]['data']['html'] = '<h2>Titlu editat în CMS</h2><p>Paragraf editat în CMS.</p>';
        $gallery = collect($blocks)->search(fn ($b) => $b['type'] === 'gallery');
        $blocks[$gallery]['enabled'] = false;
        $item->update(['blocks' => ['ro' => $blocks]]);
        $html = $this->get('/tiny-house-caransebes/')->getContent();
        $this->assertStringContainsString('Titlu editat în CMS</h2>', $html);
        $this->assertStringContainsString('Paragraf editat în CMS.', $html);
        $this->assertLessThan(count($this->renderedImages($before)), count($this->renderedImages($html)));
    }

    public function test_cms_preview_uses_the_public_template_for_a_draft_and_is_never_indexable(): void
    {
        $item = $this->item('tiny-house-caransebes');
        $item->update(['status' => 'draft']);
        $this->get('/tiny-house-caransebes/')->assertNotFound();

        $res = $this->get(PreviewController::url($item, 'ro'))->assertOk();
        $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $html = $res->getContent();
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertSame($this->expectedH1($this->entity('catalog_items', 'tiny-house-caransebes')), $this->h1($html));
        $this->assertStringContainsString('class="site-header', $html); // șablonul public real

        $page = Page::where('code', 'servicii')->firstOrFail();
        $this->get(PreviewController::url($page, 'ro'))->assertOk()->assertSee('Servicii PODREG');
        $cat = Category::where('code', 'casute')->firstOrFail();
        $this->get(PreviewController::url($cat, 'ro'))->assertOk();
    }
}
