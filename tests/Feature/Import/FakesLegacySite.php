<?php

namespace Tests\Feature\Import;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Support\ImportJournal;
use App\Domain\Import\Wp\Classifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Site vechi simulat integral local (Http::fake) — testele nu ating rețeaua. */
trait FakesLegacySite
{
    protected string $importRoot;

    /** @var array<string,array{0:int,1:string,2?:array<string,string>}> suprascrieri pe cale */
    protected array $siteOverrides = [];

    protected function setUpLegacySite(): void
    {
        $this->importRoot = sys_get_temp_dir().'/podreg-import-test-'.bin2hex(random_bytes(5));
        File::ensureDirectoryExists($this->importRoot);
        $csv = $this->importRoot.'/urls.csv';
        file_put_contents($csv, implode("\n", [
            'id,url_sursa,verificare,semnal_pret_de_verificat',
            '0,"https://legacy.test/","recontrol la import",""',
            '1,"https://legacy.test/cabane-case-lemn/","recontrol la import",""',
            '2,"https://legacy.test/cabane-case-lemn/model-test/","recontrol la import","45.000 EUR"',
            '3,"https://legacy.test/pagina-protejata/","verificare necesara",""',
        ])."\n");
        config([
            'import.base_url' => 'https://legacy.test/',
            'import.delay_ms' => 0,
            'import.storage_root' => $this->importRoot,
            'import.csv_path' => $csv,
            'import.ca_bundle' => null,
            'import.mandate_paths' => ['/', '/contact/', '/en/'],
            'import.sitemap_candidates' => ['/wp-sitemap.xml', '/sitemap_index.xml'],
            'import.rest_types' => ['pages', 'media'],
        ]);
        // discuri izolate per test (nu directorul comun al Storage::fake, pe care îl golesc alte rulări paralele de teste)
        foreach (['public', 'local'] as $disk) {
            config(["filesystems.disks.$disk.root" => $this->importRoot.'/disk-'.$disk]);
            Storage::forgetDisk($disk);
        }
        Classifier::reset();
        $this->app->forgetInstance(PoliteClient::class);
        $this->app->forgetInstance(ImportJournal::class);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->respond($request));
    }

    protected function tearDownLegacySite(): void
    {
        File::deleteDirectory($this->importRoot);
        Storage::forgetDisk(['public', 'local']);
    }

    protected function fixture(string $name): string
    {
        return (string) file_get_contents(database_path('fixtures/import/site/'.$name));
    }

    protected function simplePage(string $title, string $url, string $body = 'Text simplu de test pentru pagina aceasta, suficient de lung.'): string
    {
        return str_replace(['{{TITLE}}', '{{URL}}', '{{BODY}}'], [$title, $url, $body], $this->fixture('simple.html'));
    }

    protected function image(int $w, int $h, int $seed, string $format = 'jpeg'): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, ($seed * 53) % 255, ($seed * 97) % 255, ($seed * 31) % 255));
        imagefilledrectangle($img, 10, 10, (int) ($w / 2), (int) ($h / 2), imagecolorallocate($img, 200, 170, 120));
        ob_start();
        $format === 'png' ? imagepng($img) : imagejpeg($img, null, 80);

        return (string) ob_get_clean();
    }

    private function respond(Request $request)
    {
        if ($request->method() !== 'GET') {
            return Http::response('metodă interzisă în teste', 405);
        }
        $p = parse_url($request->url());
        $host = $p['host'] ?? '';
        $path = $p['path'] ?? '/';
        parse_str($p['query'] ?? '', $query);
        $html = ['Content-Type' => 'text/html; charset=UTF-8'];
        if (isset($this->siteOverrides[$path])) {
            $o = $this->siteOverrides[$path];

            return Http::response($o[1], $o[0], $o[2] ?? $html);
        }
        if ($host === 'www.legacy.test') {
            return Http::response('', 301, ['Location' => 'https://legacy.test'.$path]);
        }
        if ($host !== 'legacy.test') {
            return Http::response('extern', 404);
        }
        $json = ['Content-Type' => 'application/json; charset=UTF-8', 'X-WP-TotalPages' => '1'];
        $img = fn (string $bytes, string $type = 'image/jpeg') => Http::response($bytes, 200, ['Content-Type' => $type]);

        return match (true) {
            $path === '/robots.txt' => Http::response("User-agent: *\nDisallow: /wp-admin/\nDisallow: /privat/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: https://legacy.test/wp-sitemap.xml\n", 200, ['Content-Type' => 'text/plain']),
            $path === '/wp-sitemap.xml' => Http::response('<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://legacy.test/wp-sitemap-posts-page-1.xml</loc></sitemap></sitemapindex>', 200, ['Content-Type' => 'application/xml']),
            $path === '/wp-sitemap-posts-page-1.xml' => Http::response('<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', array_map(fn ($u) => "<url><loc>https://legacy.test$u</loc></url>", ['/', '/cabane-case-lemn/', '/cabane-case-lemn/model-test/', '/cabana-radacina/', '/contact/', '/pagina-orfana/', '/privat/secret/'])).'</urlset>', 200, ['Content-Type' => 'application/xml']),
            $path === '/sitemap_index.xml' => Http::response('', 404),
            $path === '/wp-json/wp/v2/types' => Http::response(['page' => ['slug' => 'page', 'rest_base' => 'pages'], 'attachment' => ['slug' => 'attachment', 'rest_base' => 'media']], 200, $json),
            $path === '/wp-json/wp/v2/pages' => Http::response((int) ($query['page'] ?? 1) > 1 ? [] : [
                ['id' => 3, 'link' => 'https://legacy.test/cabane-case-lemn/model-test/', 'slug' => 'model-test', 'type' => 'page', 'modified' => '2026-05-01T10:00:00', 'parent' => 2, 'title' => ['rendered' => 'Model Test']],
                ['id' => 77, 'link' => 'https://legacy.test/doar-in-rest/', 'slug' => 'doar-in-rest', 'type' => 'page', 'modified' => '2026-05-02T10:00:00', 'parent' => 0, 'title' => ['rendered' => 'Doar în REST']],
            ], 200, $json),
            $path === '/wp-json/wp/v2/media' => Http::response([
                ['id' => 501, 'source_url' => 'https://legacy.test/wp-content/uploads/2026/01/foto-1.jpg', 'alt_text' => 'Alt din WP', 'mime_type' => 'image/jpeg', 'post' => 3, 'title' => ['rendered' => 'foto-1']],
                ['id' => 502, 'source_url' => 'https://legacy.test/wp-content/uploads/2026/01/nefolosit.jpg', 'alt_text' => '', 'mime_type' => 'image/jpeg', 'post' => null, 'title' => ['rendered' => 'nefolosit']],
            ], 200, $json),
            $path === '/' => Http::response($this->fixture('home.html'), 200, $html),
            $path === '/en/' => Http::response(str_replace(['<html lang="ro-RO">', 'rel="canonical" href="https://legacy.test/"'], ['<html lang="en-GB">', 'rel="canonical" href="https://legacy.test/en/"'], $this->fixture('home.html')), 200, $html),
            $path === '/cabane-case-lemn/' => Http::response($this->fixture('category.html'), 200, $html),
            $path === '/cabane-case-lemn/model-test/' => Http::response($this->fixture('item.html'), 200, $html),
            $path === '/en/cabane-case-lemn/model-test/' => Http::response($this->fixture('item-en.html'), 200, $html),
            $path === '/cabana-radacina/' => Http::response($this->simplePage('Cabana Rădăcină', 'https://legacy.test/cabana-radacina/', 'Cabană la rădăcina site-ului. Preț: 23 856 euro + TVA.'), 200, $html),
            $path === '/contact/' => Http::response($this->simplePage('Contact', 'https://legacy.test/contact/'), 200, $html),
            $path === '/pagina-orfana/' => Http::response($this->simplePage('Pagină orfană', 'https://legacy.test/pagina-orfana/'), 200, $html),
            $path === '/doar-in-rest/' => Http::response($this->simplePage('Doar în REST', 'https://legacy.test/doar-in-rest/'), 200, $html),
            $path === '/politica-de-confidentialitate' => Http::response('', 301, ['Location' => 'https://legacy.test/politica-de-confidentialitate/']),
            $path === '/politica-de-confidentialitate/' => Http::response($this->simplePage('Politica de confidențialitate', 'https://legacy.test/politica-de-confidentialitate/'), 200, $html),
            $path === '/pagina-protejata/' => Http::response($this->fixture('challenge.html'), 403, $html),
            $path === '/wp-content/uploads/2026/01/foto-1.jpg', $path === '/wp-content/uploads/2026/01/foto-1-copie.jpg' => $img($this->image(1200, 800, 1)),
            $path === '/wp-content/uploads/2026/01/foto-2.jpg' => $img($this->image(2000, 1200, 2)),
            $path === '/wp-content/uploads/2026/01/plan-parter.png' => $img($this->image(1400, 900, 3, 'png'), 'image/png'),
            $path === '/wp-content/uploads/2026/01/fundal-model.jpg' => $img($this->image(1800, 900, 4)),
            $path === '/wp-content/uploads/2026/01/hero-home.jpg' => $img($this->image(1000, 500, 5)),
            $path === '/wp-content/uploads/2026/01/tur.mp4' => Http::response('FAKE-MP4-BYTES', 200, ['Content-Type' => 'video/mp4']),
            $path === '/wp-content/uploads/2026/01/fisa-tehnica.pdf' => Http::response('%PDF-1.4 fixture', 200, ['Content-Type' => 'application/pdf']),
            default => Http::response('<html><head><title>Pagina nu a fost găsită</title></head><body><h1>404</h1></body></html>', 404, $html),
        };
    }
}
