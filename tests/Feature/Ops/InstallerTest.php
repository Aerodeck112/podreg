<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\Installer\AppRunner;
use App\Domain\Ops\Installer\DatabaseProbe;
use App\Domain\Ops\Installer\EnvWriter;
use App\Domain\Ops\Installer\Installer;
use App\Domain\Ops\Installer\InstallerException;
use App\Domain\Ops\Installer\InstallerHttp;
use Dotenv\Dotenv;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use OpsTestHelpers;

    private const SECRET = 'un-secret-lung-ales-de-proprietar-1234';

    private string $base;

    private FakeAppRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = $this->tmpDir('install');
        $this->writeFiles($this->base, [
            '.env.example' => (string) file_get_contents(base_path('.env.example')),
            'VERSION' => "0.1.0\n",
            'vendor/autoload.php' => '<?php',
            'public/build/manifest.json' => '{}',
            'storage/.gitignore' => '',
        ]);
        $this->runner = new FakeAppRunner;
    }

    protected function tearDown(): void
    {
        $this->cleanupTmp();
        parent::tearDown();
    }

    private function installer(): Installer
    {
        return new Installer($this->base, $this->runner, $this->base.'/public');
    }

    private function front(): InstallerHttp
    {
        return new InstallerHttp($this->installer(), resource_path('views/ops/install'));
    }

    private function withSecret(): void
    {
        file_put_contents($this->base.'/storage/install.secret', self::SECRET."\n");
    }

    private const HTTPS = ['REQUEST_METHOD' => 'GET', 'HTTPS' => 'on', 'HTTP_HOST' => 'podreg.test', 'REMOTE_ADDR' => '203.0.113.9'];

    private function send(array $data, array &$session): array
    {
        return $this->front()->handle(['REQUEST_METHOD' => 'POST'] + self::HTTPS, $data + ['_token' => $session['csrf'] ?? ''], $session);
    }

    private function sqliteConfig(): array
    {
        return ['app_url' => 'https://podreg.test', 'db_connection' => 'sqlite', 'db_database' => $this->base.'/storage/db.sqlite', 'mail_mailer' => 'log'];
    }

    // --- secret ---------------------------------------------------------------------------------------------------

    public function test_without_secret_the_installer_refuses_to_start(): void
    {
        $session = [];
        $r = $this->front()->handle(self::HTTPS, [], $session);
        $this->assertSame(403, $r['status']);
        $this->assertStringContainsString('storage/', $r['body']);
        $this->assertStringNotContainsString('<form', $r['body']);

        $this->expectException(InstallerException::class);
        $this->installer()->configure($this->sqliteConfig());
    }

    public function test_too_short_secret_counts_as_missing(): void
    {
        file_put_contents($this->base.'/storage/install.secret', 'scurt');
        $this->assertFalse($this->installer()->hasSecret());
    }

    public function test_wrong_secret_is_refused_and_rate_limited(): void
    {
        $this->withSecret();
        $session = [];
        $this->front()->handle(self::HTTPS, [], $session);

        for ($i = 1; $i <= 4; $i++) {
            $r = $this->send(['action' => 'login', 'secret' => 'gresit-'.$i], $session);
            $this->assertSame(403, $r['status']);
            $this->assertArrayNotHasKey('auth', $session);
        }
        $r = $this->send(['action' => 'login', 'secret' => 'gresit-5'], $session);
        $this->assertSame(429, $r['status'], 'a cincea greșeală blochează');

        // chiar și secretul corect este refuzat cât timp durează blocarea
        $r = $this->send(['action' => 'login', 'secret' => self::SECRET], $session);
        $this->assertSame(429, $r['status']);
        $this->assertArrayNotHasKey('auth', $session);
        $this->assertGreaterThan(800, $this->installer()->lockedOutFor());
    }

    public function test_actions_require_authentication_and_csrf(): void
    {
        $this->withSecret();
        $session = [];
        $this->front()->handle(self::HTTPS, [], $session);

        // fără token CSRF
        $r = $this->front()->handle(['REQUEST_METHOD' => 'POST'] + self::HTTPS, ['action' => 'login', 'secret' => self::SECRET], $session);
        $this->assertSame(419, $r['status']);
        // token greșit
        $r = $this->front()->handle(['REQUEST_METHOD' => 'POST'] + self::HTTPS, ['action' => 'login', 'secret' => self::SECRET, '_token' => 'x'], $session);
        $this->assertSame(419, $r['status']);
        // acțiune fără autentificare
        $r = $this->send(['action' => 'configure'] + $this->sqliteConfig(), $session);
        $this->assertSame(403, $r['status']);
        $this->assertFileDoesNotExist($this->base.'/.env');
    }

    public function test_plain_http_is_blocked_outside_localhost(): void
    {
        $this->withSecret();
        $session = [];
        $r = $this->front()->handle(['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'podreg.ro', 'REMOTE_ADDR' => '203.0.113.9', 'SERVER_PORT' => 80], [], $session);
        $this->assertSame(403, $r['status']);
        $this->assertStringContainsString('HTTPS', $r['body']);

        $this->assertTrue(InstallerHttp::isSecure(['HTTP_HOST' => 'localhost:8015', 'REMOTE_ADDR' => '127.0.0.1']));
        $this->assertFalse(InstallerHttp::isSecure(['HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9']), 'antetul Host nu ajunge');
        $this->assertFalse(InstallerHttp::isSecure(['HTTP_HOST' => 'podreg.ro', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https']), 'proxy neîncrezut');
    }

    // --- baza de date ---------------------------------------------------------------------------------------------

    public function test_populated_foreign_database_is_refused_and_left_untouched(): void
    {
        $this->withSecret();
        $db = $this->base.'/storage/db.sqlite';
        $pdo = new \PDO('sqlite:'.$db);
        $pdo->exec('CREATE TABLE wp_posts (id INTEGER PRIMARY KEY, title TEXT)');
        $pdo->exec("INSERT INTO wp_posts (title) VALUES ('date existente')");
        unset($pdo);
        $before = hash_file('sha256', $db);

        try {
            $this->installer()->configure($this->sqliteConfig());
            $this->fail('Trebuia refuzat.');
        } catch (InstallerException $e) {
            $this->assertSame('db_foreign', $e->reason);
        }
        $this->assertSame($before, hash_file('sha256', $db), 'baza nu a fost atinsă');
        $this->assertFileDoesNotExist($this->base.'/.env');
        $this->assertSame([], $this->runner->commands);
    }

    public function test_existing_application_database_is_only_migrated_never_reset(): void
    {
        $this->withSecret();
        $db = $this->base.'/storage/db.sqlite';
        $pdo = new \PDO('sqlite:'.$db);
        $pdo->exec('CREATE TABLE migrations (id INTEGER PRIMARY KEY, migration TEXT, batch INT)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT)');
        $pdo->exec("INSERT INTO users (email) VALUES ('existent@example.test')");
        unset($pdo);
        $this->runner->users = 1;

        $installer = $this->installer();
        $installer->checkRequirements();
        $r = $installer->configure($this->sqliteConfig());
        $this->assertSame('app', $r['db']['state']);
        $installer->migrate();

        $this->assertSame(['migrate', 'db:seed', 'podreg:install-content'], array_column($this->runner->commands, 0));
        foreach ($this->runner->commands as [$command, $params]) {
            $this->assertStringNotContainsString('fresh', $command);
            $this->assertStringNotContainsString('reset', $command);
            $this->assertStringNotContainsString('wipe', $command);
        }
        // cu utilizatori existenți nu se creează conturi noi
        $installer->createAdmin('', '', '', '');
        $this->assertSame([], $this->runner->admins);
        $this->assertSame(1, (int) (new \PDO('sqlite:'.$db))->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function test_database_probe_states(): void
    {
        $probe = new DatabaseProbe;
        $empty = $this->base.'/storage/empty.sqlite';
        $this->assertSame('empty', $probe->probe(['connection' => 'sqlite', 'database' => $empty])['state']);
        $r = $probe->probe(['connection' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x']);
        $this->assertFalse($r['ok']);
        $this->assertSame('error', $r['state']);
    }

    // --- flux complet, reluare, blocare ---------------------------------------------------------------------------

    public function test_resume_after_failed_migration_keeps_key_and_completes(): void
    {
        $this->withSecret();
        $session = [];
        $this->front()->handle(self::HTTPS, [], $session);
        $r = $this->send(['action' => 'login', 'secret' => self::SECRET], $session);
        $this->assertSame(200, $r['status']);
        $this->assertTrue($session['auth']);
        $this->assertTrue($r['regenerate'], 'ID-ul de sesiune se regenerează după autentificare');

        $r = $this->send(['action' => 'configure', 'db_password' => 'p@$$ "w0rd" #1'] + $this->sqliteConfig(), $session);
        $this->assertSame(200, $r['status'], strip_tags($r['body']));
        $env = file_get_contents($this->base.'/.env');
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.{40,}$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->base.'/.env')), -4));
        $key = (new EnvWriter($this->base))->existingKey();

        // migrarea eșuează prima dată
        $this->runner->failMigrate = 1;
        $r = $this->send(['action' => 'migrate'], $session);
        $this->assertSame(422, $r['status']);
        $this->assertStringContainsString('Migrarea a eșuat', $r['body']);
        $installer = $this->installer();
        $this->assertSame('migrate', $installer->currentStep());
        $this->assertArrayHasKey('migrate', $installer->state()['errors']);
        $this->assertFalse($installer->isLocked());

        // o cerere nouă (altă sesiune de browser) reia de la același pas
        $session2 = [];
        $this->front()->handle(self::HTTPS, [], $session2);
        $this->send(['action' => 'login', 'secret' => self::SECRET], $session2);
        $r = $this->front()->handle(self::HTTPS, [], $session2);
        $this->assertStringContainsString('Ultima încercare la acest pas a eșuat', $r['body']);

        $r = $this->send(['action' => 'migrate'], $session2);
        $this->assertSame(200, $r['status']);
        $this->assertSame($key, (new EnvWriter($this->base))->existingKey(), 'APP_KEY nu se schimbă la reluare');

        // administrator: fără parolă implicită, cu politică minimă
        $r = $this->send(['action' => 'admin', 'admin_name' => 'Ana Test', 'admin_email' => 'ana@example.test', 'admin_password' => '', 'admin_password_confirmation' => ''], $session2);
        $this->assertSame(422, $r['status']);
        $r = $this->send(['action' => 'admin', 'admin_name' => 'Ana Test', 'admin_email' => 'ana@example.test', 'admin_password' => 'parola12345678', 'admin_password_confirmation' => 'parola12345678'], $session2);
        $this->assertSame(422, $r['status'], 'parolă evidentă respinsă');
        $r = $this->send(['action' => 'admin', 'admin_name' => 'Ana Test', 'admin_email' => 'ana@example.test', 'admin_password' => 'Trei-Brazi-Verzi-2027', 'admin_password_confirmation' => 'altceva'], $session2);
        $this->assertSame(422, $r['status']);
        $this->assertSame([], $this->runner->admins);
        $r = $this->send(['action' => 'admin', 'admin_name' => 'Ana Test', 'admin_email' => 'Ana@Example.test', 'admin_password' => 'Trei-Brazi-Verzi-2027', 'admin_password_confirmation' => 'Trei-Brazi-Verzi-2027'], $session2);
        $this->assertSame(200, $r['status'], strip_tags($r['body']));
        $this->assertSame([['Ana Test', 'ana@example.test', 'Trei-Brazi-Verzi-2027']], $this->runner->admins);
        $this->assertStringContainsString('schedule:run', $r['body']);
        $this->assertStringContainsString($this->base.'/artisan', $r['body']);

        // test SMTP doar la cerere
        $this->assertSame([], $this->runner->mails);
        $this->send(['action' => 'smtp_test', 'smtp_to' => 'test@example.test'], $session2);
        $this->assertSame(['test@example.test'], $this->runner->mails);

        // finalizare ⇒ blocare persistentă + secret șters
        $r = $this->send(['action' => 'finish'], $session2);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('blocat definitiv', $r['body']);
        $this->assertFileExists($this->base.'/storage/installed.lock');
        $this->assertFileDoesNotExist($this->base.'/storage/install.secret');
        $this->assertFileDoesNotExist($this->base.'/storage/install.state.json');

        // orice cerere ulterioară: 404, chiar dacă cineva recreează secretul
        $this->withSecret();
        $s3 = [];
        $this->assertSame(404, $this->front()->handle(self::HTTPS, [], $s3)['status']);
        $this->assertSame(404, $this->send(['action' => 'login', 'secret' => self::SECRET], $session2)['status']);
        $this->expectException(InstallerException::class);
        $this->installer()->configure($this->sqliteConfig());
    }

    public function test_finish_is_refused_while_steps_are_incomplete(): void
    {
        $this->withSecret();
        $installer = $this->installer();
        $installer->checkRequirements();
        $installer->configure($this->sqliteConfig());
        try {
            $installer->finish();
            $this->fail('Nu trebuia să se poată încheia.');
        } catch (InstallerException $e) {
            $this->assertSame('order', $e->reason);
        }
        $this->assertFalse($installer->isLocked());
    }

    public function test_password_policy(): void
    {
        $this->assertNotEmpty(Installer::passwordErrors('scurta1'));
        $this->assertNotEmpty(Installer::passwordErrors('faracifreabsolut'));
        $this->assertNotEmpty(Installer::passwordErrors('123456789012'));
        $this->assertNotEmpty(Installer::passwordErrors('podreg-2027-xx'));
        $this->assertNotEmpty(Installer::passwordErrors('ionescu.maria99', 'ionescu.maria@example.test'));
        $this->assertNotEmpty(Installer::passwordErrors('aaaaaaaaaaa1'));
        $this->assertSame([], Installer::passwordErrors('Trei-Brazi-Verzi-2027', 'ana@example.test'));
    }

    public function test_env_writer_escapes_values_and_is_parseable(): void
    {
        $w = new EnvWriter($this->base);
        $w->write(['DB_PASSWORD' => 'p@$$ "w0rd" #1 \\x', 'APP_URL' => 'https://podreg.test', 'APP_DEBUG' => false]);
        $parsed = Dotenv::parse((string) file_get_contents($this->base.'/.env'));
        $this->assertSame('p@$$ "w0rd" #1 \\x', $parsed['DB_PASSWORD']);
        $this->assertSame('https://podreg.test', $parsed['APP_URL']);
        $this->assertSame('false', $parsed['APP_DEBUG']);
        $this->assertStringStartsWith('base64:', $parsed['APP_KEY']);

        $this->expectException(\RuntimeException::class);
        EnvWriter::format("a\nINJECTED=1");
    }

    public function test_real_front_controller_returns_404_when_locked(): void
    {
        $src = (string) file_get_contents(public_path('install.php'));
        // blocarea se verifică înaintea oricărui alt cod (autoload, sesiune)
        $this->assertLessThan(strpos($src, 'vendor/autoload.php\';'), strpos($src, 'installed.lock'));
        $this->assertLessThan(strpos($src, 'session_start'), strpos($src, 'installed.lock'));
    }
}

class FakeAppRunner implements AppRunner
{
    public array $commands = [];

    public array $admins = [];

    public array $mails = [];

    public int $users = 0;

    public int $failMigrate = 0;

    public function artisan(string $command, array $parameters = []): string
    {
        if ($command === 'migrate' && $this->failMigrate-- > 0) {
            throw new \RuntimeException('SQLSTATE[HY000]: conexiune întreruptă');
        }
        $this->commands[] = [$command, $parameters];

        return "{$command} ok\n";
    }

    public function countUsers(): int
    {
        return $this->users;
    }

    public function createAdmin(string $name, string $email, string $password): void
    {
        $this->admins[] = [$name, $email, $password];
        $this->users++;
    }

    public function sendTestMail(string $to): void
    {
        $this->mails[] = $to;
    }

    public function lastCronRun(): ?int
    {
        return null;
    }

    public function audit(string $action, array $data = []): void {}
}
