<?php

namespace Tests\Feature\Public;

use App\Domain\Seo\Meta;
use App\Models\Category;
use App\Models\Page;
use App\Models\Redirect;
use App\Support\Settings;

class SeoTest extends PublicTestCase
{
    private function publishPoianaInEnglish(bool $activateSiteLocale = true): void
    {
        if ($activateSiteLocale) {
            Settings::set('site.published_locales', ['ro', 'en']); // o limbă apare public doar dacă e activată la nivel de site
        }
        $item = $this->item('poiana-marului');
        $item->update(['slug' => ['ro' => 'poiana-marului', 'en' => 'poiana-marului-cabin'], 'title' => ['ro' => 'Cabana Poiana Mărului', 'en' => 'Poiana Mărului Cabin'], 'published_locales' => ['ro', 'en']]);
        Category::where('code', 'cabane-case')->first()->update(['slug' => ['ro' => 'cabane-case-lemn', 'en' => 'log-cabins'], 'title' => ['ro' => 'Cabane și case din lemn', 'en' => 'Log cabins and houses'], 'published_locales' => ['ro', 'en']]);
    }

    public function test_trailing_slash_is_canonical(): void
    {
        $res = $this->get('/contact')->assertStatus(301);
        $this->assertSame('/contact/', $res->headers->get('Location')); // exact, cu bara finală
        $res = $this->get('/cabane-case-lemn/poiana-marului?deviz=1')->assertStatus(301);
        $this->assertSame('/cabane-case-lemn/poiana-marului/?deviz=1', $res->headers->get('Location'));
        $this->get('/contact/')->assertOk();
        $this->get('/')->assertOk();
        $this->get('/robots.txt')->assertOk();
    }

    public function test_each_page_has_one_h1_unique_title_description_and_own_canonical(): void
    {
        $titles = [];
        $descriptions = [];
        foreach (['/', '/contact/', '/configurator-cabane-lemn/', '/proces/', '/servicii/', '/despre-noi/', '/proiecte/', '/cabane-case-lemn/', '/casute-de-lemn/', '/cabane-case-lemn/poiana-marului/', '/tiny-house-23/'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "un singur H1 pe {$path}");
            $this->assertSame(1, preg_match('#<title>(.*?)</title>#', $html, $t));
            $this->assertSame(1, preg_match('#<meta name="description" content="(.*?)">#', $html, $d), "description pe {$path}");
            $titles[] = $t[1];
            $descriptions[] = $d[1];
            $this->assertStringContainsString('<link rel="canonical" href="'.config('app.url').$path.'">', $html);
            $this->assertStringContainsString('property="og:title"', $html);
        }
        $this->assertCount(count($titles), array_unique($titles), 'titluri unice');
        $this->assertCount(count($descriptions), array_unique($descriptions), 'descrieri unice');
    }

    public function test_hreflang_only_between_published_equivalents(): void
    {
        $html = $this->get('/cabane-case-lemn/poiana-marului/')->getContent();
        $this->assertStringContainsString('hreflang="ro"', $html);
        $this->assertStringContainsString('hreflang="x-default"', $html);
        foreach (['en', 'fr', 'bg'] as $l) {
            $this->assertStringNotContainsString('hreflang="'.$l.'"', $html);
        }

        $this->publishPoianaInEnglish();
        $ro = $this->get('/cabane-case-lemn/poiana-marului/')->getContent();
        $en = $this->get('/en/log-cabins/poiana-marului-cabin/')->assertOk()->getContent();
        foreach ([$ro, $en] as $html) { // reciproc
            $this->assertStringContainsString('<link rel="alternate" hreflang="ro" href="'.config('app.url').'/cabane-case-lemn/poiana-marului/">', $html);
            $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="'.config('app.url').'/en/log-cabins/poiana-marului-cabin/">', $html);
            $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="'.config('app.url').'/cabane-case-lemn/poiana-marului/">', $html);
            $this->assertStringNotContainsString('hreflang="fr"', $html);
        }
        $this->assertStringContainsString('<html lang="en">', $en);
        $this->assertStringContainsString('Poiana Mărului Cabin', $en);
        $this->assertStringContainsString('<link rel="canonical" href="'.config('app.url').'/en/log-cabins/poiana-marului-cabin/">', $en);
    }

    /** Decizia lead-ului după QA M2/M3: limba neactivată nu servește nimic; adresele ei merg 302 către echivalentul RO. */
    public function test_unpublished_site_locale_redirects_temporarily_to_the_romanian_equivalent(): void
    {
        foreach (['/en/' => '/', '/en/contact/' => '/contact/', '/en/cabane-case-lemn/poiana-marului/' => '/cabane-case-lemn/poiana-marului/',
            '/fr/tiny-house-23/' => '/tiny-house-23/', '/bg/kontakt/' => '/contact/', '/en/log-cabin-configurator/' => '/configurator-cabane-lemn/',
            '/en/cabane-case-lemn/' => '/cabane-case-lemn/', '/en' => '/'] as $from => $to) {
            $res = $this->get($from)->assertStatus(302);
            $this->assertSame($to, $res->headers->get('Location'), $from);
            $this->get($to)->assertOk();
        }
        $html = $this->get('/en/nu-exista/')->assertNotFound()->getContent(); // cale necunoscută: 404, nu prima pagină
        $this->assertStringContainsString('<html lang="ro">', $html);
        $this->assertDoesNotMatchRegularExpression('#(href|data-contact|action)="/(en|fr|bg)(/[^"]*)?"#', $html); // nici măcar pagina 404 nu leagă spre limba neactivată
        $this->assertStringContainsString('data-locale="ro"', $html);
        $this->post('/en/cerere/', [])->assertNotFound(); // nimic nu se trimite într-o limbă neactivată
        $this->get('/nu-exista/')->assertNotFound()->assertSee('Pagina aceasta nu există');

        // publicarea entității NU ajunge: limba trebuie activată la nivel de site
        $this->publishPoianaInEnglish(false);
        $res = $this->get('/en/log-cabins/poiana-marului-cabin/')->assertStatus(302);
        $this->assertSame('/cabane-case-lemn/poiana-marului/', $res->headers->get('Location'));
        $this->assertStringNotContainsString('hreflang="en"', $this->get('/cabane-case-lemn/poiana-marului/')->getContent());
        $this->assertStringNotContainsString('/en/', $this->get('/cabane-case-lemn/poiana-marului/')->getContent());
        $this->get('/sitemap-en.xml')->assertNotFound();

        // la activare, redirecționarea dispare singură
        Settings::set('site.published_locales', ['ro', 'en']);
        $this->get('/en/')->assertOk();
        $this->get('/en/contact/')->assertOk();
        $this->get('/en/log-cabins/poiana-marului-cabin/')->assertOk();
        $this->get('/en/log-cabins/')->assertOk();
        $res = $this->get('/en/cabane-case-lemn/poiana-marului/')->assertStatus(301); // adresa veche EN → adresa actuală EN
        $this->assertSame('/en/log-cabins/poiana-marului-cabin/', $res->headers->get('Location'));
        $this->get('/en/tiny-house-23/')->assertNotFound(); // netradus: fără pagină EN
        $res = $this->get('/fr/log-cabins/poiana-marului-cabin/');
        $this->assertContains($res->status(), [302, 404]);
    }

    public function test_draft_and_scheduled_items_are_not_public(): void
    {
        $this->item('tiny-house-23')->update(['status' => 'draft']);
        $this->get('/tiny-house-23/')->assertNotFound();
        $this->item('poiana-marului')->update(['publish_at' => now()->addDay()]);
        $this->get('/cabane-case-lemn/poiana-marului/')->assertNotFound();
        $this->assertStringNotContainsString('poiana-marului', $this->get('/sitemap-ro.xml')->getContent());
    }

    public function test_json_ld_is_valid_and_offer_only_for_public_approved_price(): void
    {
        $html = $this->get('/cabane-case-lemn/poiana-marului/')->getContent();
        $nodes = collect($this->jsonLd($html));
        $product = $nodes->firstWhere('@type', 'Product');
        $this->assertNotNull($product);
        $this->assertSame('Cabana Poiana Mărului', $product['name']);
        $this->assertSame('AggregateOffer', $product['offers']['@type']); // „de la”
        $this->assertSame('56960.00', $product['offers']['lowPrice']);
        $this->assertSame('EUR', $product['offers']['priceCurrency']);
        $this->assertFalse($product['offers']['priceSpecification']['valueAddedTaxIncluded']);
        $this->assertArrayNotHasKey('aggregateRating', $product);
        $this->assertArrayNotHasKey('review', $product);
        $crumbs = $nodes->firstWhere('@type', 'BreadcrumbList');
        $this->assertCount(3, $crumbs['itemListElement']);
        $this->assertSame(config('app.url').'/cabane-case-lemn/', $crumbs['itemListElement'][1]['item']);
        $this->assertStringContainsString('aria-label="Ești aici"', $html); // breadcrumbs vizibile

        $fixed = collect($this->jsonLd($this->get('/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/')->getContent()))->firstWhere('@type', 'Product');
        $this->assertSame('Offer', $fixed['offers']['@type']);
        $this->assertSame('4100.00', $fixed['offers']['price']);

        $home = collect($this->jsonLd($this->get('/')->getContent()));
        $org = $home->first(fn ($n) => in_array('Organization', (array) $n['@type'], true));
        $this->assertSame('PODREG', $org['name']);
        $this->assertSame('Răstolița', $org['address']['addressLocality']);
        $this->assertArrayNotHasKey('streetAddress', $org['address']); // nu inventăm adresa
        $this->assertArrayNotHasKey('aggregateRating', $org);
    }

    public function test_sitemap_index_and_locale_sitemaps(): void
    {
        $index = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($index));
        $this->assertStringContainsString('/sitemap-ro.xml', $index);
        $this->assertStringNotContainsString('/sitemap-en.xml', $index);
        $this->get('/sitemap-en.xml')->assertNotFound();

        $ro = $this->get('/sitemap-ro.xml')->assertOk()->getContent();
        $this->assertNotFalse(simplexml_load_string($ro));
        foreach (['/', '/contact/', '/cabane-case-lemn/', '/cabane-case-lemn/poiana-marului/', '/tiny-house-23/', '/configurator-cabane-lemn/'] as $path) {
            $this->assertStringContainsString('<loc>'.config('app.url').$path.'</loc>', $ro);
        }
        $this->assertStringNotContainsString('compara', $ro);
        $this->assertStringNotContainsString('_styleguide', $ro);

        $this->publishPoianaInEnglish();
        $this->assertStringContainsString('/sitemap-en.xml', $this->get('/sitemap.xml')->getContent());
        $en = $this->get('/sitemap-en.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/en/log-cabins/poiana-marului-cabin/', $en);
        $this->assertStringContainsString('hreflang="ro"', $en);
        $this->assertStringNotContainsString('tiny-house-23', $en);
    }

    public function test_robots_blocks_everything_outside_production_and_lists_private_paths_in_production(): void
    {
        $res = $this->get('/robots.txt')->assertOk();
        $this->assertStringContainsString("User-agent: *\nDisallow: /\n", $res->getContent());
        $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->app['env'] = 'production';
        $body = $this->get('/robots.txt')->getContent();
        foreach (['Disallow: /admin', 'Disallow: /api/', 'Disallow: /cos', 'Disallow: /checkout', 'Disallow: /comenzi', 'Disallow: /cautare', 'Disallow: /*?*token=', 'Disallow: /en/cos', 'Sitemap: '.config('app.url').'/sitemap.xml'] as $line) {
            $this->assertStringContainsString($line, $body);
        }
        $this->assertStringNotContainsString("Disallow: /\n", $body);
        $this->assertNull($this->get('/')->headers->get('X-Robots-Tag'));
        $this->get('/_styleguide/')->assertNotFound(); // intern: doar în afara producției sau autentificat
        $this->app['env'] = 'testing';
    }

    public function test_filters_keep_canonical_without_parameters_and_internal_pages_are_noindex(): void
    {
        $html = $this->get('/proiecte/?tara=FR&tip=cabin')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.config('app.url').'/proiecte/">', $html);
        $this->assertStringContainsString('Cabana Saint-Denis', $html);
        $this->assertStringNotContainsString('Tiny House 23', $html);
        $html = $this->get('/cabane-case-lemn/?stadiu=kit')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.config('app.url').'/cabane-case-lemn/">', $html);
        $this->assertStringNotContainsString('Saint-Denis', $html);

        foreach (['/compara/?m=1,2', '/_styleguide/', '/nu-exista/'] as $path) {
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $this->get($path)->getContent());
        }
    }

    public function test_redirect_table_301_410_single_hop_and_hits(): void
    {
        Redirect::create(['from_path' => '/model-vechi/', 'to_path' => '/pas-intermediar/', 'status' => 301]);
        Redirect::create(['from_path' => '/pas-intermediar/', 'to_path' => '/cabane-case-lemn/poiana-marului/', 'status' => 301]);
        Redirect::create(['from_path' => '/produs-retras/', 'to_path' => null, 'status' => 410]);
        Redirect::create(['from_path' => '/inactiv/', 'to_path' => '/contact/', 'status' => 301, 'is_active' => false]);

        // fără lanț: direct la destinația finală, inclusiv pentru varianta fără bară finală
        $this->assertSame('/cabane-case-lemn/poiana-marului/', $this->get('/model-vechi/')->assertStatus(301)->headers->get('Location'));
        $this->assertSame('/cabane-case-lemn/poiana-marului/', $this->get('/model-vechi')->assertStatus(301)->headers->get('Location'));
        $this->assertSame(2, (int) Redirect::where('from_path', '/model-vechi/')->value('hits'));
        $this->get('/produs-retras/')->assertStatus(410)->assertSee('retrasă definitiv');
        $this->get('/inactiv/')->assertNotFound();
    }

    public function test_cms_page_blocks_render_sanitized_and_disabled_blocks_stay_hidden(): void
    {
        Page::create([
            'code' => 'ghid-teren', 'template' => 'free', 'slug' => ['ro' => 'ghid-teren'], 'title' => ['ro' => 'Ghid pentru teren'],
            'summary' => ['ro' => 'Ce pregătești pe teren înainte de livrare.'], 'status' => 'published', 'published_locales' => ['ro'],
            'blocks' => ['ro' => [
                ['type' => 'rich_text', 'enabled' => true, 'data' => ['html' => '<p>Text <strong>util</strong></p><script>alert(1)</script><p onclick="x()">curat</p>']],
                ['type' => 'specs_table', 'enabled' => true, 'data' => ['rows' => [['Fundație', 'Placă sau piloni']]]],
                ['type' => 'faq', 'enabled' => true, 'data' => ['items' => [['q' => 'Cât durează?', 'a' => '<p>Depinde de proiect.</p>']]]],
                ['type' => 'table', 'enabled' => true, 'data' => ['head' => ['A', 'B'], 'rows' => [['1', '2']]]],
                ['type' => 'cta', 'enabled' => true, 'data' => ['title' => 'Ai teren?', 'button_label' => 'Scrie-ne', 'button_url' => '/contact/', 'style' => 'primary']],
                ['type' => 'video', 'enabled' => true, 'data' => ['embed_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'title' => 'Montaj']],
                ['type' => 'price_note', 'enabled' => false, 'data' => ['text' => 'BLOC DEZACTIVAT']],
            ]],
        ]);

        $html = $this->get('/ghid-teren/')->assertOk()->getContent();
        $this->assertStringContainsString('<strong>util</strong>', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringContainsString('Placă sau piloni', $html);
        $this->assertStringContainsString('Cât durează?', $html);
        $this->assertStringContainsString('data-embed="https://www.youtube-nocookie.com/embed/abcdefghijk"', $html);
        $this->assertStringNotContainsString('<iframe', $html); // playerul apare doar la click
        $this->assertStringNotContainsString('BLOC DEZACTIVAT', $html);
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
        $this->get('/en/ghid-teren/')->assertNotFound();
        $this->assertStringContainsString('/ghid-teren/', $this->get('/sitemap-ro.xml')->getContent());
    }

    public function test_homepage_first_view_and_hidden_tiny_22_until_campaign_is_active(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Case din lemn masiv, făcute în Răstolița.', $html);
        $this->assertStringContainsString('Vreau o casă pe proiectul meu', $html);
        $this->assertStringContainsString('Am teren și caut o casă gata de livrare', $html);
        $this->assertStringContainsString('Explorează casele', $html);
        $this->assertStringContainsString('Din atelier până la casa montată', $html);
        $this->assertStringNotContainsString('22 m²', $html);
        $this->assertStringNotContainsString('Tiny House 22', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);

        Settings::set('tiny22.campaign_active', true);
        Settings::set('tiny22.url', '/tiny-house-22/');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('Vezi Tiny House 22 m²', $html);
        $this->assertStringContainsString('livrarea unei case de 22 m²', $html);
        $this->assertStringContainsString('href="/tiny-house-22/"', $html);
    }

    public function test_process_page_keeps_the_flow_and_marks_the_fee_as_unconfirmed(): void
    {
        $html = $this->get('/proces/')->assertOk()->getContent();
        foreach (['Estimare preliminară gratuită', 'Ne trimiți planurile', 'studiul tehnico-financiar', 'Deviz detaliat', 'Contract', '500 și 1.000 RON', 'se deduce integral din avans', 'de confirmat'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        Settings::set('process.study_fee_confirmed', true);
        $this->assertStringNotContainsString('de confirmat', $this->get('/proces/')->getContent());
    }

    /** QA m13: descrierile generate din conținut nu lipesc cuvintele blocurilor vecine; paginile indexabile au descriere. */
    public function test_generated_descriptions_keep_word_boundaries_and_key_pages_have_one(): void
    {
        $this->assertSame('Cabana Poiana Marului Cabana familiala, din grinzi.', Meta::clip('<h2>Cabana</h2><h3>Poiana Marului</h3><p>Cabana familiala<span>, din grinzi</span>.</p>'));
        $this->assertSame('Lemn & piatră', Meta::clip('<p>Lemn &amp; piatră</p>'));
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{40,}"/', $this->get('/compara/')->assertOk()->getContent());
    }
}
