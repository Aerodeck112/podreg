<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Http\RobotsTxt;
use App\Domain\Import\Support\UrlTool;
use App\Domain\Import\Wp\ChallengeDetector;
use App\Domain\Import\Wp\Discoverer;
use App\Domain\Import\Wp\WpImporter;
use Tests\TestCase;

class UrlAndRobotsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['import.base_url' => 'https://podreg.ro/']);
    }

    public function test_source_keys_are_stable_and_domain_independent(): void
    {
        $this->assertSame('wp:/cabane-case-lemn/poiana-marului/', UrlTool::sourceKey('https://podreg.ro/cabane-case-lemn/poiana-marului/'));
        $this->assertSame(UrlTool::sourceKey('https://www.podreg.ro/tiny-house-23/'), UrlTool::sourceKey('https://podreg.ro/tiny-house-23/'));
        $this->assertSame('wp:/', UrlTool::sourceKey('https://podreg.ro/'));
        $this->assertSame('wp:/en/contact/', UrlTool::sourceKey('https://podreg.ro/en/contact/'));
        $this->assertSame('wpmedia:/wp-content/uploads/2024/09/foto.jpg', UrlTool::mediaKey('https://podreg.ro/wp-content/uploads/2024/09/foto-1024x683.jpg'));
        $this->assertSame('wpmedia:/wp-content/uploads/2024/09/foto.jpg', UrlTool::mediaKey('https://podreg.ro/wp-content/uploads/2024/09/foto.jpg'));
        $this->assertSame('https://podreg.ro/a/Plan-Tiny-23.png', UrlTool::stripSizeSuffix('https://podreg.ro/a/Plan-Tiny-23-300x200.png'));
        $this->assertSame('https://podreg.ro/a/Plan-Tiny-23.png', UrlTool::stripSizeSuffix('https://podreg.ro/a/Plan-Tiny-23.png'));
    }

    public function test_locale_paths_and_url_resolution(): void
    {
        $this->assertSame('en', UrlTool::locale('https://podreg.ro/en/'));
        $this->assertSame('en', UrlTool::locale('https://podreg.ro/en'));
        $this->assertSame('ro', UrlTool::locale('https://podreg.ro/enchastrayes/'));
        $this->assertSame('/contact/', UrlTool::pathWithoutLocale('https://podreg.ro/en/contact/'));
        $this->assertSame('/', UrlTool::pathWithoutLocale('https://podreg.ro/en/'));
        $this->assertSame(['cabane-case-lemn', 'poiana-marului'], UrlTool::segments('https://podreg.ro/en/cabane-case-lemn/poiana-marului/'));

        $this->assertSame('https://podreg.ro/contact/', UrlTool::absolute('/contact/', 'https://podreg.ro/proces/'));
        $this->assertSame('https://podreg.ro/proces/pas-2/', UrlTool::absolute('pas-2/', 'https://podreg.ro/proces/'));
        $this->assertSame('https://podreg.ro/x.jpg', UrlTool::absolute('//podreg.ro/x.jpg', 'https://podreg.ro/'));
        $this->assertSame('https://podreg.ro/contact/', UrlTool::absolute('https://podreg.ro/contact/#formular', 'https://podreg.ro/'));
        foreach (['mailto:office@example.test', 'tel:+40700000000', 'javascript:void(0)', '#sectiune', 'data:image/png;base64,AAAA'] as $skip) {
            $this->assertNull(UrlTool::absolute($skip, 'https://podreg.ro/'), $skip);
        }
        $this->assertTrue(UrlTool::isInternal('https://www.podreg.ro/contact/'));
        $this->assertFalse(UrlTool::isInternal('https://example.test/contact/'));
        $this->assertTrue(UrlTool::isMedia('https://podreg.ro/wp-content/uploads/2024/09/tur.mp4'));
        $this->assertSame('video', UrlTool::mediaKind('https://podreg.ro/wp-content/uploads/2024/09/tur.mp4'));
        $this->assertSame('pdf', UrlTool::mediaKind('https://podreg.ro/wp-content/uploads/fisa.pdf'));
        $this->assertSame('image', UrlTool::mediaKind('https://podreg.ro/wp-content/uploads/a.webp'));
    }

    public function test_robots_txt_rules_use_the_most_specific_match(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /privat/\nDisallow: /*?add-to-cart=\n\nUser-agent: BadBot\nDisallow: /\n\nSitemap: https://podreg.ro/wp-sitemap.xml\n", 'PodregMigrationBot/1.0');
        $this->assertTrue($robots->allowed('https://podreg.ro/contact/'));
        $this->assertFalse($robots->allowed('https://podreg.ro/wp-admin/options.php'));
        $this->assertTrue($robots->allowed('https://podreg.ro/wp-admin/admin-ajax.php'));
        $this->assertFalse($robots->allowed('https://podreg.ro/privat/secret/'));
        $this->assertFalse($robots->allowed('https://podreg.ro/shop/?add-to-cart=12'));
        $this->assertSame(['https://podreg.ro/wp-sitemap.xml'], $robots->sitemaps);

        $own = new RobotsTxt("User-agent: *\nDisallow:\n\nUser-agent: PodregMigrationBot\nDisallow: /\n", 'PodregMigrationBot/1.0');
        $this->assertFalse($own->allowed('https://podreg.ro/contact/'), 'Grupul dedicat botului are prioritate față de *.');
        $this->assertTrue((new RobotsTxt('', 'PodregMigrationBot/1.0'))->allowed('https://podreg.ro/orice/'));
    }

    public function test_verification_screens_are_recognised_and_real_pages_are_not(): void
    {
        $this->assertNotNull(ChallengeDetector::detect('<html><head><title>Just a moment...</title></head><body>Checking</body></html>', 200));
        $this->assertNotNull(ChallengeDetector::detect('<html><head><title>x</title><script src="/cdn-cgi/challenge-platform/h/b/orchestrate"></script></head><body></body></html>', 200));
        $this->assertNotNull(ChallengeDetector::detect('<html><body>Access denied by Imunify360 bot-protection.</body></html>', 403));
        $this->assertNotNull(ChallengeDetector::detect('<html><body>Forbidden</body></html>', 403));
        $this->assertNotNull(ChallengeDetector::detect((string) file_get_contents(database_path('fixtures/import/site/challenge.html')), 403));
        $this->assertNull(ChallengeDetector::detect((string) file_get_contents(database_path('fixtures/import/site/item.html')), 200));
        $this->assertNull(ChallengeDetector::detect((string) file_get_contents(database_path('fixtures/import/site/home.html')), 200));
    }

    public function test_technical_urls_get_explicit_exceptions_and_translation_similarity(): void
    {
        $this->assertNotNull(Discoverer::exceptionFor('https://podreg.ro/layouts/header-default/'));
        $this->assertNotNull(Discoverer::exceptionFor('https://podreg.ro/author/cineva/'));
        $this->assertNotNull(Discoverer::exceptionFor('https://podreg.ro/shop/'));
        $this->assertNull(Discoverer::exceptionFor('https://podreg.ro/cabane-case-lemn/poiana-marului/'));
        $this->assertNull(Discoverer::exceptionFor('https://podreg.ro/'));

        $ro = "Cabană din lemn masiv\nSuprafață construită: 50 m²\nCere ofertă";
        $this->assertSame(1.0, WpImporter::identicalRatio($ro, $ro));
        $this->assertLessThan(0.5, WpImporter::identicalRatio($ro, "Solid wood cabin\nBuilt area: 50 m²\nRequest a quote"));
    }
}
