<?php

namespace Tests\Feature\Import;

use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Reports\SourceDestinations;
use App\Domain\Seo\Urls;
use App\Support\Settings;
use App\View\Content;
use App\View\ItemPresenter;
use App\View\Nav;
use Tests\Feature\Public\PublicTestCase;

/**
 * QA M2/M3 — „fiecare URL sursă are destinație sau excepție explicită”: toate URL-urile site-ului vechi din snapshot sunt
 * cerute pe rând. Acceptat: 200, redirecționare către o țintă care răspunde 200, sau excepție listată în reconciliere.
 */
class SourceUrlCoverageTest extends PublicTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('podreg:import:load-snapshot')->assertExitCode(0);
        Content::flush();
        ItemPresenter::flush();
        Nav::flush();
    }

    /** @return array{0:int,1:string,2:int[]} status final, cale finală, statusurile salturilor */
    private function follow(string $path): array
    {
        $hops = [];
        for ($i = 0; $i < 5; $i++) {
            $res = $this->get($path);
            if (! in_array($res->status(), [301, 302, 307, 308], true)) {
                return [$res->status(), $path, $hops];
            }
            $hops[] = $res->status();
            $path = (string) parse_url((string) $res->headers->get('Location'), PHP_URL_PATH);
        }

        return [0, $path, $hops];
    }

    public function test_every_source_url_answers_200_or_redirects_to_200_or_is_a_listed_exception(): void
    {
        $this->assertSame(['ro'], Urls::siteLocales());
        $sources = ImportSource::where('type', 'page')->orderBy('source_key')->get();
        $this->assertGreaterThanOrEqual(130, $sources->count());
        $lost = [];
        $served = 0;
        foreach ($sources as $src) {
            [$status, $final, $hops] = $this->follow($src->path());
            if ($status === 200) {
                $served++;
                $this->assertStringStartsNotWith('/en/', $final, "{$src->path()}: o limbă neactivată nu servește pagini");
                if ($src->locale !== 'ro') {
                    $this->assertSame(302, $hops[0] ?? null, "{$src->path()}: limba neactivată se redirecționează temporar (302), nu permanent");
                    $this->assertCount(1, $hops, "{$src->path()}: un singur salt");
                }
            } elseif (! SourceDestinations::isException($src)) {
                $lost[] = "{$src->path()} → {$status}";
            } else {
                $this->assertNotEmpty($src->exception_reason, $src->path());
            }
            if ($src->state === 'imported' && ! SourceDestinations::isException($src)) {
                $this->assertSame(200, $status, "{$src->path()} este importat și trebuie să ajungă la o pagină");
            }
        }
        $this->assertSame([], $lost, 'URL-uri sursă fără destinație și fără excepție explicită');
        $this->assertGreaterThanOrEqual(90, $served); // fără paginile demo ale temei, eliminate la cererea proprietarului (410)

        // cazurile numite în raportul QA
        $this->assertSame([200, '/', [302]], $this->follow('/en/'));
        $this->assertSame([200, '/contact/', [302]], $this->follow('/en/contact/'));
        $this->assertSame([200, '/foisor-gradina-medias/', [302]], $this->follow('/en/foisor-gradina-medias/'));
        $this->assertSame(410, $this->follow('/layouts/footer-main-style-1/')[0]); // pagină demo a temei: eliminată
        $this->assertSame(410, $this->follow('/our-clients/')[0]);
        // vechii termeni nu se mai preiau: pagina este rescrisă (alt modul); sursa rămâne o excepție explicită, fără 410
        $terms = $sources->firstWhere('source_key', 'wp:/termeni-si-conditii/');
        $this->assertTrue(SourceDestinations::isException($terms));
        $this->assertStringContainsString('Înlocuită cu text nou la cererea proprietarului', $terms->exception_reason);
        $this->assertNotSame(410, $this->get('/termeni-si-conditii/')->status());
        $withheld = $sources->filter(fn ($s) => $s->state === 'imported' && SourceDestinations::isException($s))->map->path()->values()->all();
        $this->assertSame([], $withheld);
    }

    public function test_no_sitemap_hreflang_or_internal_link_points_to_an_unpublished_locale(): void
    {
        $this->assertStringNotContainsString('sitemap-en', $this->get('/sitemap.xml')->getContent());
        $this->get('/sitemap-en.xml')->assertNotFound();
        $sitemap = $this->get('/sitemap-ro.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('/en/', $sitemap);
        $this->assertStringNotContainsString('hreflang="en"', $sitemap);
        preg_match_all('#<loc>[^<]*?//[^/]+(/[^<]*)</loc>#', $sitemap, $m);
        $this->assertGreaterThan(40, count($m[1]));
        foreach ($m[1] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('#hreflang="(en|fr|bg)"#', $html, $path);
            $this->assertDoesNotMatchRegularExpression('#href="(?:'.preg_quote(rtrim((string) config('app.url'), '/'), '#').')?/(en|fr|bg)(/[^"]*)?"#', $html, $path); // linkuri interne
        }
    }

    public function test_when_the_locale_is_activated_the_redirect_disappears_and_old_urls_reach_the_translated_page(): void
    {
        Settings::set('site.published_locales', ['ro', 'en']);
        foreach (ImportSource::where('type', 'page')->where('locale', 'en')->where('state', 'imported')->get() as $src) {
            [$status, $final, $hops] = $this->follow($src->path());
            $this->assertSame(200, $status, $src->path());
            $this->assertSame($src->new_path, $final, $src->path());
            $this->assertNotContains(302, $hops, $src->path());
            $this->assertLessThanOrEqual(1, count($hops), $src->path());
        }
        $this->assertSame([200, '/en/terase-foisoare/foisor-gradina-medias/', [301]], $this->follow('/en/foisor-gradina-medias/'));
        $this->assertSame([200, '/en/', []], $this->follow('/en/'));
    }
}
