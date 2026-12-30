<?php

namespace Tests\Feature\Ops;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fișierele private nu sunt accesibile public: prin rutele aplicației și prin regulile .htaccess. */
class PrivateFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_paths_are_not_served_by_the_application(): void
    {
        foreach (['/.env', '/.env.example', '/composer.json', '/composer.lock', '/vendor/autoload.php', '/storage/logs/laravel.log',
            '/storage/app/private/x.pdf', '/storage/installed.lock', '/storage/app/updates/last-good/db.jsonl.gz', '/storage/app/backups/x/db.jsonl.gz',
            '/config/app.php', '/artisan', '/database/database.sqlite', '/storage/../.env', '/storage/%2e%2e/.env', '/manifest.json.sig', '/build-keys/update-signing.key'] as $path) {
            $r = $this->get($path);
            $this->assertContains($r->getStatusCode(), [404, 403, 301, 302], "{$path} a răspuns {$r->getStatusCode()}");
            if ($r->isRedirection()) {
                $this->assertStringNotContainsString('.env', (string) $r->headers->get('Location'));
            }
            $body = (string) $r->getContent();
            $this->assertStringNotContainsString('APP_KEY=', $body, $path);
            $this->assertStringNotContainsString('DB_PASSWORD', $body, $path);
        }
    }

    public function test_storage_fallback_serves_only_public_media_safely(): void
    {
        $dir = storage_path('app/public/ops-test-'.bin2hex(random_bytes(4)));
        mkdir($dir, 0777, true);
        $name = basename($dir);
        file_put_contents($dir.'/poza.jpg', 'JPEGDATA');
        file_put_contents($dir.'/script.php', '<?php echo 1;');
        file_put_contents($dir.'/.secret.jpg', 'x');
        try {
            $r = $this->get("/storage/{$name}/poza.jpg");
            $r->assertOk();
            $r->assertHeader('Content-Type', 'image/jpeg');
            $r->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('max-age=604800', (string) $r->headers->get('Cache-Control'));
            $this->assertStringContainsString('public', (string) $r->headers->get('Cache-Control'));
            $this->assertNotEmpty($r->headers->get('ETag'));

            // cerere condițională
            $this->get("/storage/{$name}/poza.jpg", ['If-None-Match' => $r->headers->get('ETag')])->assertStatus(304);

            // tot restul NU este servit (ajunge la ruta semnată a discului privat ⇒ 403, sau 404)
            foreach (["/storage/{$name}/script.php", "/storage/{$name}/.secret.jpg", "/storage/{$name}/../../private/x.jpg", "/storage/{$name}/%2e%2e/%2e%2e/private/x.jpg", "/storage/{$name}/lipsa.jpg", '/storage/../../.env'] as $bad) {
                $this->assertContains($this->get($bad)->getStatusCode(), [403, 404], $bad);
            }
        } finally {
            array_map('unlink', glob($dir.'/{,.}[!.]*', GLOB_BRACE) ?: []);
            @rmdir($dir);
        }
    }

    public function test_public_htaccess_blocks_sensitive_files(): void
    {
        $htaccess = (string) file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('Options -Indexes', $htaccess);
        $this->assertMatchesRegularExpression('/<FilesMatch "(.+)">\s+Require all denied/', $htaccess);
        preg_match('/<FilesMatch "(.+)">\s+Require all denied/', $htaccess, $m);
        $regex = '~'.$m[1].'~';

        foreach (['.env', '.env.backup', '.git', 'dump.sql', 'backup.zip', 'site.tar', 'laravel.log', 'db.sqlite', 'composer.json', 'package.json', 'artisan', 'podreg-path.php', 'podreg-path.php.example', 'cheie.key', 'cert.pem', 'NOTE.md', 'deploy.sh', 'old.bak', 'x.sql.gz'] as $blocked) {
            $this->assertMatchesRegularExpression($regex, $blocked, "{$blocked} trebuie blocat");
        }
        foreach (['index.php', 'install.php', 'favicon.ico', 'robots.txt', 'app-abc123.js', 'app-abc123.css', 'poza.webp', 'manifest.json', 'sitemap.xml'] as $allowed) {
            $this->assertDoesNotMatchRegularExpression($regex, $allowed, "{$allowed} trebuie permis");
        }
        // niciun PHP executat din directoarele de încărcări
        $this->assertStringContainsString('RewriteRule ^(storage|build|fonts|css|js|media|uploads)/.*\.(php|phtml|phar|pl|py|cgi)$ - [F,L,NC]', $htaccess);
        // păstrăm bara finală a URL-urilor (fără redirectul implicit Laravel care o elimină)
        $this->assertStringNotContainsString('R=301', $htaccess);
    }

    public function test_package_ships_deny_rules_for_private_directories(): void
    {
        $this->assertStringContainsString('Require all denied', (string) file_get_contents(base_path('scripts/package-files/deny.htaccess')));
        $root = (string) file_get_contents(base_path('scripts/package-files/root.htaccess'));
        $this->assertStringContainsString('RewriteRule ^ - [F,L]', $root);
        $this->assertStringContainsString('\.env', $root);
    }

    public function test_no_private_artifacts_live_in_public_directory(): void
    {
        $bad = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(public_path(), \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS));
        foreach ($it as $f) {
            if (str_contains($f->getPathname(), '/public/storage/')) {
                continue;
            }
            if (preg_match('/\.(env|sql|sqlite|zip|gz|log|key|bak)$/i', $f->getFilename())) {
                $bad[] = $f->getPathname();
            }
        }
        $this->assertSame([], $bad);
    }
}
