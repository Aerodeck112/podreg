<?php

namespace Tests\Feature\Legal;

use App\Domain\Shop\CartService;
use App\Domain\Shop\ShopPdf;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Revision;
use App\Models\Shop\Order;
use App\Models\Shop\TermsVersion;
use App\Models\User;
use App\Support\Settings;
use App\View\Nav;
use Database\Seeders\CompanySeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LegalPagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    /** tariful privat pe m² (aceeași expresie ca în testele CRM) + orice „sumă pe m²” */
    private const RATE = '/(?<![\\d.,])375(?:[.,]00)?(?![\\d.,])\\s*(?:EUR|€|euro|\\/|pe m)|(?<!\\d)37500(?!\\d)|\\d\\s*(?:EUR|€|euro|lei|RON)\\s*(?:\\/|pe)\\s*m(?:²|2|p\\b)|(?:EUR|€|lei|RON)\\/m/iu';

    private const URLS = ['/termeni-si-conditii/', '/politica-de-confidentialitate/', '/politica-de-cookie/'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        Nav::flush();
    }

    /** URL-urile publice sunt canonice CU bara finală. */
    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;

        return Str::startsWith($uri, ['http://', 'https://']) ? $uri : rtrim((string) config('app.url'), '/').'/'.ltrim($uri, '/');
    }

    private function text(string $html): string
    {
        preg_match('#<main.*?</main>#su', $html, $m);

        return html_entity_decode(trim((string) preg_replace('/\s+/u', ' ', strip_tags($m[0] ?? $html))));
    }

    public function test_company_seeder_fills_only_empty_keys_and_invents_nothing(): void
    {
        $this->assertSame('PODREG SRL', setting('company.legal_name'));
        $this->assertSame('6501442', setting('company.cui'));
        $this->assertSame('J1994001132262', setting('company.reg_com'));
        $this->assertSame('ROONRC.J1994001132262', setting('company.euid'));
        $this->assertSame('547480', setting('company.postal_code'));
        $this->assertSame(1994, (int) setting('company.founding_year'));

        // nimic inventat: fără e-mail, conturi sociale, statut de TVA, capital, reprezentant
        foreach (['company.email', 'company.social_urls', 'company.vat_code', 'company.share_capital', 'company.legal_representative'] as $key) {
            $this->assertNull(Settings::get($key), $key);
            $this->assertArrayHasKey($key, CompanySeeder::missing());
        }
        $this->assertStringStartsNotWith('RO', (string) setting('company.cui'));

        // o valoare editată de om nu este suprascrisă
        Settings::set('company.phone', '+40 000 000 000', 'company');
        Settings::set('company.email', 'om@example.test', 'company');
        $this->seed(CompanySeeder::class);
        $this->assertSame('+40 000 000 000', setting('company.phone'));
        $this->assertSame('om@example.test', setting('company.email'));
        $this->assertArrayNotHasKey('company.email', CompanySeeder::missing());
    }

    public function test_footer_shows_company_data_and_no_social_links_while_none_are_set(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<footer.*?</footer>#su', $html, $m);
        $footer = $m[0];
        $this->assertStringContainsString('PODREG SRL', $footer);
        $this->assertStringContainsString('CUI: 6501442', $footer);
        $this->assertStringContainsString('J1994001132262', $footer);
        $this->assertDoesNotMatchRegularExpression('#facebook\.|instagram\.|twitter\.|x\.com|youtube\.|tiktok\.|linkedin\.|pinterest\.|themerex#i', $footer);
        $this->assertStringNotContainsString('sameAs', $html);
    }

    public function test_legal_pages_answer_at_the_old_urls_with_one_h1_company_data_and_no_rate(): void
    {
        foreach (self::URLS as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "{$url}: un singur H1");
            $text = $this->text($html);
            $this->assertStringContainsString('PODREG SRL', $text, $url);
            $this->assertStringContainsString('6501442', $text, $url);
            $this->assertStringContainsString('Sat Răstolița nr. 345/B, cod poștal 547480, județul Mureș', $text, $url);
            $this->assertStringContainsString('Ultima actualizare: 31 decembrie 2026', $text, $url);
            $this->assertStringNotContainsString('[[', $html, $url);
            $this->assertStringNotContainsString('RO6501442', $html, $url);     // statutul de TVA nu este afirmat
            $this->assertStringNotContainsString('office@', $html, $url);       // niciun e-mail inventat
            $this->assertDoesNotMatchRegularExpression(self::RATE, $text, "{$url}: tarif pe m²");
            $this->assertStringNotContainsString('noindex', $html, $url);
        }
        $terms = $this->text($this->get('/termeni-si-conditii/')->getContent());
        foreach (['EXW Răstolița', 'Comandă cu obligație de plată', 'în 14 zile', 'confecționate după specificațiile', 'nr. 34/2014', 'nr. 140/2021', 'anpc.ro', 'model de formular de retragere', 'taxa plătită se deduce integral din avansul'] as $needle) {
            $this->assertStringContainsString($needle, $terms);
        }
        $this->assertStringNotContainsString('ec.europa.eu/consumers/odr', $this->get('/termeni-si-conditii/')->getContent()); // platforma SOL este închisă
        // niciun preț concret în termeni
        $this->assertDoesNotMatchRegularExpression('/\d[\d.\s]*\s*(EUR|€|euro\b|lei\b|RON)/iu', $terms);
    }

    public function test_company_data_in_the_pages_comes_from_settings(): void
    {
        Settings::set('company.legal_name', 'PODREG TEST SRL', 'company');
        Settings::set('company.email', 'contact@example.test', 'company');
        $this->seed(LegalPagesSeeder::class);

        foreach (self::URLS as $url) {
            $text = $this->text($this->get($url)->assertOk()->getContent());
            $this->assertStringContainsString('PODREG TEST SRL', $text, $url);
            $this->assertStringContainsString('contact@example.test', $text, $url);
        }
        // sursele nu conțin datele firmei scrise direct
        foreach (array_keys(LegalPagesSeeder::PAGES) as $code) {
            $source = LegalPagesSeeder::source($code);
            $this->assertStringNotContainsString('6501442', $source, $code);
            $this->assertStringNotContainsString('J1994', $source, $code);
            $this->assertStringNotContainsString('345/B', $source, $code);
        }
    }

    public function test_policies_describe_what_the_application_really_does(): void
    {
        $cookies = $this->text($this->get('/politica-de-cookie/')->getContent());
        foreach ([config('session.cookie'), 'XSRF-TOKEN', 'podreg_consent', 'podreg_cart', 'podreg_fav', 'podreg_cmp', 'podreg.chat.', 'podreg_ab_t22', 'Setări cookies', 'Doar necesare', 'Accept toate'] as $name) {
            $this->assertStringContainsString($name, $cookies);
        }
        // numele din politică există în cod
        $this->assertStringContainsString("'podreg_consent'", (string) file_get_contents(resource_path('js/core/consent.js')));
        $this->assertStringContainsString('180 * 86400', (string) file_get_contents(resource_path('js/core/consent.js')));
        $this->assertSame('podreg_cart', CartService::COOKIE);
        $this->assertSame('podreg_ab_t22', CartService::AB_COOKIE);

        // duratele de păstrare urmează setările reale
        Settings::set('privacy.retention.lost_leads_months', 18, 'privacy');
        Settings::set('chat.retention_days', 45, 'chat');
        $this->seed(LegalPagesSeeder::class);
        $privacy = $this->text($this->get('/politica-de-confidentialitate/')->getContent());
        $this->assertStringContainsString('18 de luni de la ultima activitate', $privacy);
        $this->assertStringContainsString('45 de zile, apoi se șterg', $privacy);
        $this->assertStringContainsString(config('ops.privacy.defaults')['privacy.retention.inactive_leads_months'].' de luni', $privacy);
        foreach (['art. 6 alin. (1) lit. b)', 'ANSPDCP', 'dataprotection.ro', 'dovada de plată', 'furnizor extern de inteligență artificială', 'numai dacă această funcție este activată'] as $needle) {
            $this->assertStringContainsString($needle, $privacy);
        }
    }

    public function test_links_from_footer_forms_and_between_pages_work(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<div class="footer-legal">.*?</div>#su', $html, $m);
        foreach (self::URLS as $url) {
            $this->assertStringContainsString('href="'.$url.'"', $m[0]);
        }
        $this->assertStringContainsString('data-cookie-settings', $m[0]);
        $this->assertSame(3, MenuItem::where('menu', 'legal')->count());

        // formularul de cerere trimite la politica de confidențialitate și reține versiunea ei
        $this->assertSame('/politica-de-confidentialitate/', setting('legal.privacy_url'));
        $this->assertSame(LegalPagesSeeder::VERSION, setting('legal.privacy_version'));
        $this->assertStringContainsString('href="/politica-de-confidentialitate/"', $this->get('/contact/')->assertOk()->getContent());

        // toate linkurile interne din paginile legale răspund 200
        foreach (self::URLS as $url) {
            preg_match('#<main.*?</main>#su', $this->get($url)->getContent(), $main);
            preg_match_all('#href="(/[^"]*)"#', $main[0], $links);
            foreach (array_unique($links[1]) as $href) {
                $this->get($href)->assertOk();
            }
        }
        $sitemap = $this->get('/sitemap-ro.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/termeni-si-conditii/', $sitemap);
    }

    public function test_seeder_is_idempotent_and_adds_a_revision_only_when_the_text_changes(): void
    {
        $pages = Page::whereIn('code', array_keys(LegalPagesSeeder::PAGES))->get();
        $this->assertCount(3, $pages);
        foreach ($pages as $page) {
            $this->assertSame('legal', $page->template);
            $this->assertTrue($page->isPublishedIn('ro'));
            $this->assertSame(['ro'], $page->published_locales);   // textele legale există doar în română
            $this->assertSame(1, $page->revisions()->count());
        }
        $revisions = Revision::count();
        $menu = MenuItem::count();

        $this->seed(LegalPagesSeeder::class);
        $this->seed(LegalPagesSeeder::class);
        $this->assertSame(3, Page::whereIn('code', array_keys(LegalPagesSeeder::PAGES))->count());
        $this->assertSame($revisions, Revision::count());
        $this->assertSame($menu, MenuItem::count());
        $this->assertSame(1, TermsVersion::where('code', 'shop_terms')->count());

        // datele firmei se schimbă ⇒ textul se actualizează și apare o revizie nouă pe fiecare pagină
        Settings::set('company.email', 'contact@example.test', 'company');
        $this->seed(LegalPagesSeeder::class);
        $this->assertSame($revisions + 3, Revision::count());
    }

    public function test_seeder_does_not_overwrite_a_page_edited_by_a_person(): void
    {
        $user = User::factory()->create();
        $page = Page::where('code', 'termeni-si-conditii')->firstOrFail();
        $this->travel(1)->minutes();
        $page->setT('blocks', 'ro', [['type' => 'rich_text', 'enabled' => true, 'data' => ['html' => '<p>Text aprobat de avocat.</p>']]]);
        $page->save();
        $page->revisions()->create(['kind' => 'manual', 'status' => 'applied', 'data' => ['blocks' => $page->blocks], 'user_id' => $user->id]);

        Settings::set('company.email', 'contact@example.test', 'company'); // ar schimba textul însămânțat
        $this->seed(LegalPagesSeeder::class);

        $this->assertStringContainsString('Text aprobat de avocat.', $this->get('/termeni-si-conditii/')->assertOk()->getContent());
        // celelalte pagini, neatinse de om, s-au actualizat
        $this->assertStringContainsString('contact@example.test', $this->get('/politica-de-cookie/')->getContent());
    }

    public function test_seeder_takes_over_an_imported_page_keeps_the_original_and_restores_after_a_snapshot_reload(): void
    {
        $page = Page::where('code', 'politica-de-confidentialitate')->firstOrFail();
        $page->revisions()->delete();
        Settings::set('legal.seeded.politica-de-confidentialitate', null, 'legal');
        $imported = ['ro' => [['type' => 'rich_text', 'heading' => ['level' => 1, 'text' => 'Politica veche'], 'html' => '<p>Text importat de pe site-ul vechi.</p>']]];
        Page::where('id', $page->id)->update(['blocks' => json_encode($imported), 'source_key' => 'wp:/politica-de-confidentialitate/', 'status' => 'draft', 'published_locales' => '[]']);
        Settings::flush();

        $this->seed(LegalPagesSeeder::class);
        $page->refresh();
        $this->assertTrue($page->isPublishedIn('ro'));
        $html = $this->get('/politica-de-confidentialitate/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Text importat de pe site-ul vechi.', $html);
        $original = $page->revisions()->where('kind', 'original')->first();
        $this->assertNotNull($original, 'starea importată rămâne recuperabilă');
        $this->assertStringContainsString('Text importat de pe site-ul vechi.', json_encode($original->data, JSON_UNESCAPED_UNICODE));

        // reîncărcarea snapshotului rescrie pagina fără revizie de utilizator ⇒ seederul readuce textul legal
        $this->travel(1)->minutes();
        Page::where('id', $page->id)->update(['blocks' => json_encode($imported)]);
        $this->seed(LegalPagesSeeder::class);
        $this->assertStringNotContainsString('Text importat de pe site-ul vechi.', $this->get('/politica-de-confidentialitate/')->getContent());
    }

    public function test_shop_terms_are_only_a_draft_awaiting_human_approval(): void
    {
        $terms = TermsVersion::where('code', 'shop_terms')->where('locale', 'ro')->firstOrFail();
        $this->assertSame('draft', $terms->status);
        $this->assertNull($terms->approved_at);
        $this->assertNull(TermsVersion::current('shop_terms', 'ro'));          // nimic aprobat ⇒ magazinul nu poate vinde încă
        $this->assertStringContainsString('PODREG SRL', $terms->body);
        $this->assertStringContainsString('Dreptul de retragere', $terms->body);
        $this->assertStringNotContainsString('**', $terms->body);
        $this->assertStringNotContainsString('[[', $terms->body);
        $this->assertDoesNotMatchRegularExpression(self::RATE, $terms->body);
    }

    public function test_proforma_template_is_informative_and_stays_switched_off(): void
    {
        // comutatorul există, este oprit implicit și nicio rută nu generează proforma
        $this->assertFalse((bool) Schema::getConnection()->table('skus')->where('proforma_enabled', true)->exists());
        foreach (app('router')->getRoutes() as $route) {
            $this->assertStringNotContainsString('proform', strtolower($route->uri().' '.$route->getName()));
        }

        $order = new Order([
            'number' => 'PC-2027-00001', 'locale' => 'ro', 'qty' => 1, 'currency' => 'EUR', 'price_currency' => 'EUR',
            'total_minor' => 1210000, 'deposit_minor' => 1210000, 'paid_minor' => 0, 'payment_reference' => 'PC-2027-00001', 'fulfillment_status' => 'reserved',
            'customer' => ['name' => 'Ion Test', 'email' => 'ion@example.test', 'phone' => '0700 000 000'],
            'billing' => ['street' => 'Str. Exemplu 1', 'city' => 'Târgu Mureș', 'county' => 'Mureș', 'postal_code' => '540000'],
            'product_snapshot' => ['title' => 'Produs de test'],
            'price_snapshot' => ['qty' => 1, 'currency' => 'EUR', 'product_minor' => 1000000, 'options_minor' => null, 'transport_minor' => null, 'crane_minor' => null,
                'assembly_minor' => null, 'vat_mode' => 'excluded', 'vat_rate_bp' => 2100, 'net_minor' => 1000000, 'vat_minor' => 210000, 'gross_minor' => 1210000],
            'terms_snapshot' => ['title' => 'Termeni de test', 'version' => 1],
            'bank_snapshot' => null,
        ]);
        $data = ['order' => $order, 'number' => 'PF-2027-00001', 'issuedAt' => now(), 'dueAt' => now()->addDays(5)];

        $html = view('pdf.proforma', $data)->render();
        $text = html_entity_decode(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) preg_replace('#<style.*?</style>#su', '', $html)))));
        foreach (['Factură proforma', 'PF-2027-00001', 'Acest document nu este document fiscal și nu ține loc de factură.', 'Vânzător', 'PODREG SRL', 'CUI: 6501442',
            'J1994001132262', 'Cumpărător', 'Ion Test', 'Produs de test', 'Total fără TVA', 'TVA (21%)', 'Scadența', 'Suma de virat acum'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringContainsString('10.000,00', $text);
        $this->assertStringContainsString('2.100,00', $text);
        $this->assertStringContainsString('12.100,00', $text);
        // fără cont bancar aprobat nu apar instrucțiuni de plată; statutul de TVA al vânzătorului nu este afirmat
        $this->assertStringNotContainsString('IBAN', $text);
        $this->assertStringNotContainsString('RO6501442', $text);
        $this->assertStringNotContainsString('Cod de înregistrare în scopuri de TVA', $text);
        $this->assertDoesNotMatchRegularExpression(self::RATE, $text);

        // cu snapshotul unui cont aprobat apar datele de plată
        $order->bank_snapshot = ['beneficiary' => 'TEST BENEFICIAR', 'bank_name' => 'BANCA DE TEST', 'iban' => 'RO49AAAA1B31007593840000'];
        $withBank = view('pdf.proforma', $data)->render();
        $this->assertStringContainsString('RO49 AAAA 1B31 0075 9384 0000', $withBank);
        $this->assertStringContainsString('TEST BENEFICIAR', $withBank);

        // șablonul se randează ca PDF valid
        $this->assertStringStartsWith('%PDF-', app(ShopPdf::class)->render('pdf.proforma', $data, 'Factură proforma PF-2027-00001'));
    }
}
