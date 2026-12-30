<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\PackageVerifier\PackageBuilder;
use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\Updater\UpdateEnvironment;
use App\Domain\Ops\Updater\UpdateFailed;
use App\Domain\Ops\Updater\UpdateRunner;
use Tests\TestCase;

/** Logica de comutare/revenire pe un director temporar, cu un mediu fals (aplicația reală e testată de scripts/test-update.sh). */
class UpdateRunnerTest extends TestCase
{
    use OpsTestHelpers;

    private string $base;

    private string $work;

    private array $keys;

    private FakeUpdateEnvironment $env;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keys = PackageBuilder::generateKeypair();
        $this->base = $this->tmpDir('app');
        $this->work = $this->base.'/storage/app/updates';
        $this->writeFiles($this->base, [
            'VERSION' => "0.1.0\n",
            'app/A.php' => '<?php // A v1',
            'app/Old.php' => '<?php // doar în v1',
            'public/index.php' => '<?php // index v1',
            '.env' => "APP_KEY=base64:secret\n",
            'storage/installed.lock' => '{}',
            'storage/app/private/orders/1.pdf' => 'comanda',
            'composer.lock' => '{}',
        ]);
        // manifestul versiunii instalate (ca să știm ce fișiere vechi se pot șterge)
        $old = PackageBuilder::build($this->base, ['VERSION', 'app/A.php', 'app/Old.php', 'public/index.php'], ['type' => 'full', 'version' => '0.1.0'], $this->keys['secret'], $this->tmpDir('z').'/old.zip', 1);
        file_put_contents($this->base.'/manifest.json', $old['manifest_json']);
        $this->env = new FakeUpdateEnvironment($this->base);
    }

    protected function tearDown(): void
    {
        $this->cleanupTmp();
        parent::tearDown();
    }

    private function newPackage(array $extra = []): string
    {
        return $this->makePackage($extra + [
            'VERSION' => "0.2.0\n",
            'app/A.php' => '<?php // A v2',
            'app/New.php' => '<?php // nou în v2',
            'public/index.php' => '<?php // index v2',
            'database/migrations/2027_01_02_000000_new.php' => '<?php return 2;',
        ], ['composer_lock_sha256' => hash('sha256', '{}')], $this->keys)['zip'];
    }

    private function runner(): UpdateRunner
    {
        return new UpdateRunner($this->env, $this->verifier($this->keys['public']), $this->work);
    }

    public function test_valid_update_is_applied_and_preserves_env_storage_and_lock(): void
    {
        $journal = $this->runner()->apply($this->newPackage());

        $this->assertSame('succeeded', $journal['status']);
        $this->assertSame("0.2.0\n", file_get_contents($this->base.'/VERSION'));
        $this->assertSame('<?php // A v2', file_get_contents($this->base.'/app/A.php'));
        $this->assertFileExists($this->base.'/app/New.php');
        $this->assertFileDoesNotExist($this->base.'/app/Old.php', 'fișierele dispărute din noua versiune se șterg');
        // neatinse:
        $this->assertSame("APP_KEY=base64:secret\n", file_get_contents($this->base.'/.env'));
        $this->assertFileExists($this->base.'/storage/installed.lock');
        $this->assertSame('comanda', file_get_contents($this->base.'/storage/app/private/orders/1.pdf'));
        // backup pentru recuperare manuală
        $this->assertFileExists($this->work.'/last-good/code.zip');
        $this->assertFileExists($this->work.'/last-good/db.jsonl.gz');
        $this->assertFileExists($this->work.'/last-good/CITESTE-MA.txt');
        $this->assertStringContainsString('app/New.php', file_get_contents($this->work.'/last-good/added-files.txt'));
        $this->assertSame(['down', 'backup', 'finalize', 'up'], $this->env->calls);
        $this->assertFalse($this->env->down);
        $this->assertSame([], glob($this->work.'/staging/*'), 'staging curățat');
        $this->assertSame([], $this->leftovers(), 'fără fișiere temporare');
    }

    public function test_failure_during_switch_rolls_back_files_and_leaves_database_untouched(): void
    {
        try {
            $this->runner()->apply($this->newPackage(), null, 'switch');
            $this->fail('Trebuia să eșueze.');
        } catch (UpdateFailed $e) {
            $this->assertSame('rolled_back', $e->status);
            $this->assertSame('untouched', $e->journal['db_outcome']);
        }
        $this->assertOnVersionA();
        $this->assertNotContains('restore', $this->env->calls);
        $this->assertFalse($this->env->down, 'aplicația revine din mentenanță');
    }

    public function test_failure_during_migration_restores_files_and_database(): void
    {
        $this->env->finalizeResult = ['ok' => false, 'stage' => 'migrate', 'detail' => 'SQLSTATE: boom', 'migrated' => false, 'mode' => 'test'];
        try {
            $this->runner()->apply($this->newPackage());
            $this->fail('Trebuia să eșueze.');
        } catch (UpdateFailed $e) {
            $this->assertSame('rolled_back', $e->status);
            $this->assertSame('restored', $e->journal['db_outcome']);
            $this->assertStringContainsString('boom', $e->getMessage());
        }
        $this->assertOnVersionA();
        $this->assertContains('restore', $this->env->calls);
    }

    public function test_database_is_not_restored_over_recent_payments(): void
    {
        $this->env->finalizeResult = ['ok' => false, 'stage' => 'health', 'detail' => 'health down', 'migrated' => true, 'mode' => 'test'];
        $this->env->activity = ['payments' => 1];
        try {
            $this->runner()->apply($this->newPackage());
            $this->fail('Trebuia să eșueze.');
        } catch (UpdateFailed $e) {
            $this->assertSame('rolled_back', $e->status);
            $this->assertSame('kept_recent_activity', $e->journal['db_outcome']);
        }
        $this->assertOnVersionA();
        $this->assertNotContains('restore', $this->env->calls, 'nu restaurăm peste încasări recente');
    }

    public function test_rejected_package_changes_nothing_and_never_enters_maintenance(): void
    {
        $zip = $this->makePackage(['VERSION' => "0.2.0\n", 'app/A.php' => '<?php // rău'], [], PackageBuilder::generateKeypair())['zip'];
        try {
            $this->runner()->apply($zip);
            $this->fail('Trebuia respins.');
        } catch (PackageRejected $e) {
            $this->assertSame('signature_invalid', $e->reason);
        }
        $this->assertOnVersionA();
        $this->assertSame([], $this->env->calls);
        $run = json_decode(file_get_contents(glob($this->work.'/runs/*.json')[0]), true);
        $this->assertSame('rejected', $run['status']);
        $this->assertSame('signature_invalid', $run['reject_reason']);
    }

    public function test_concurrent_update_is_blocked_by_lock(): void
    {
        @mkdir($this->work, 0777, true);
        $h = fopen($this->work.'/update.lock', 'c+');
        $this->assertTrue(flock($h, LOCK_EX | LOCK_NB));
        try {
            $this->runner()->apply($this->newPackage());
            $this->fail('Trebuia blocat.');
        } catch (UpdateFailed $e) {
            $this->assertSame('failed', $e->status);
            $this->assertStringContainsString('deja în curs', $e->getMessage());
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
        $this->assertOnVersionA();
        $this->assertSame([], $this->env->calls);
    }

    public function test_backup_failure_aborts_before_any_change(): void
    {
        $this->env->backupFails = true;
        try {
            $this->runner()->apply($this->newPackage());
            $this->fail('Trebuia să eșueze.');
        } catch (UpdateFailed $e) {
            $this->assertSame('failed', $e->status);
        }
        $this->assertOnVersionA();
        $this->assertFalse($this->env->down);
    }

    public function test_public_files_follow_a_separate_public_html_directory(): void
    {
        $publicHtml = $this->tmpDir('public_html');
        rename($this->base.'/public/index.php', $publicHtml.'/index.php');
        $this->env->public = $publicHtml;

        $this->runner()->apply($this->newPackage());

        $this->assertSame('<?php // index v2', file_get_contents($publicHtml.'/index.php'));
        $this->assertFileDoesNotExist($this->base.'/public/index.php');
    }

    public function test_update_without_vendor_never_deletes_vendor_files(): void
    {
        $this->writeFiles($this->base, ['vendor/autoload.php' => '<?php // v']);
        $old = PackageBuilder::build($this->base, ['VERSION', 'app/A.php', 'vendor/autoload.php'], ['type' => 'full', 'version' => '0.1.0', 'vendor_included' => true], $this->keys['secret'], $this->tmpDir('z').'/o.zip', 1);
        file_put_contents($this->base.'/manifest.json', $old['manifest_json']);

        $this->runner()->apply($this->newPackage());

        $this->assertFileExists($this->base.'/vendor/autoload.php');
    }

    private function assertOnVersionA(): void
    {
        $this->assertSame("0.1.0\n", file_get_contents($this->base.'/VERSION'));
        $this->assertSame('<?php // A v1', file_get_contents($this->base.'/app/A.php'));
        $this->assertSame('<?php // doar în v1', file_get_contents($this->base.'/app/Old.php'));
        $this->assertSame('<?php // index v1', file_get_contents($this->base.'/public/index.php'));
        $this->assertFileDoesNotExist($this->base.'/app/New.php');
        $this->assertFileDoesNotExist($this->base.'/database/migrations/2027_01_02_000000_new.php');
        $this->assertStringContainsString('"version": "0.1.0"', file_get_contents($this->base.'/manifest.json'));
        $this->assertSame("APP_KEY=base64:secret\n", file_get_contents($this->base.'/.env'));
        $this->assertSame([], $this->leftovers());
    }

    /** @return list<string> */
    private function leftovers(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (str_ends_with($f->getFilename(), '.upd-tmp')) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }
}

class FakeUpdateEnvironment implements UpdateEnvironment
{
    /** @var list<string> */
    public array $calls = [];

    public bool $down = false;

    public bool $backupFails = false;

    public ?string $public = null;

    /** @var array<string, int> */
    public array $activity = [];

    public array $finalizeResult = ['ok' => true, 'stage' => 'done', 'detail' => 'ok', 'migrated' => true, 'mode' => 'test'];

    public function __construct(private readonly string $base) {}

    public function basePath(): string
    {
        return $this->base;
    }

    public function publicPath(): string
    {
        return $this->public ?? $this->base.'/public';
    }

    public function currentVersion(): string
    {
        return trim((string) file_get_contents($this->base.'/VERSION'));
    }

    public function maintenance(bool $on): void
    {
        $this->down = $on;
        $this->calls[] = $on ? 'down' : 'up';
    }

    public function backupDatabase(string $file): array
    {
        if ($this->backupFails) {
            throw new \RuntimeException('disc plin');
        }
        $this->calls[] = 'backup';
        file_put_contents($file, gzencode('{}'));

        return ['file' => $file, 'rows' => 3, 'sha256' => hash_file('sha256', $file)];
    }

    public function restoreDatabase(string $file): void
    {
        $this->calls[] = 'restore';
    }

    public function businessActivitySince(int $timestamp): array
    {
        return $this->activity;
    }

    public function finalize(string $expectedVersion, ?string $simulateFailure = null): array
    {
        $this->calls[] = 'finalize';

        return $this->finalizeResult;
    }

    public function healthAfterRollback(string $expectedVersion): array
    {
        return ['ok' => $this->currentVersion() === $expectedVersion, 'detail' => 'ok'];
    }

    public function clearCaches(): void {}
}
