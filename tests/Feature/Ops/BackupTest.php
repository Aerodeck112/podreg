<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\Backup\BackupService;
use App\Domain\Ops\Backup\DatabaseDumper;
use App\Enums\Role;
use App\Models\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use OpsTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ops.backup.dir' => $this->tmpDir('backups'), 'ops.backup.include_storage' => []]);
    }

    protected function tearDown(): void
    {
        $this->cleanupTmp();
        parent::tearDown();
    }

    private function seedRows(): void
    {
        $this->user(Role::Admin);
        DB::table('settings')->insert(['key' => 'test.unicode', 'value' => json_encode('Răstolița — „ghilimele” 🌲'), 'group' => 'general', 'is_secret' => 0]);
        DB::table('contacts')->insert(['name' => "O'Brien \"x\"\nlinie nouă", 'email' => 'a@example.test', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cache')->insert(['key' => 'k', 'value' => 'v', 'expiration' => 1]);
    }

    public function test_dump_verify_and_real_restore_into_a_temporary_database(): void
    {
        $this->seedRows();
        $file = $this->tmpDir('dump').'/db.jsonl.gz';
        $dumper = new DatabaseDumper(['cache']);
        $info = $dumper->dump($file);

        $this->assertSame('sqlite', $info['driver']);
        $check = $dumper->verify($file);
        $this->assertSame($info['rows'], $check['rows']);
        $this->assertSame(1, $check['tables']['contacts']);
        $this->assertSame(0, $check['tables']['cache'], 'tabelele volatile: doar structura');

        // restaurare efectivă într-o bază SQLite separată + comparație de conținut
        $target = $this->tmpDir('restore').'/r.sqlite';
        touch($target);
        config(['database.connections.ops_test_restore' => ['driver' => 'sqlite', 'database' => $target, 'prefix' => '', 'foreign_key_constraints' => true]]);
        $r = $dumper->restore($file, 'ops_test_restore');
        $this->assertSame($info['rows'], $r['rows']);

        $restored = DB::connection('ops_test_restore');
        $this->assertSame(DB::table('users')->count(), $restored->table('users')->count());
        $this->assertSame("O'Brien \"x\"\nlinie nouă", $restored->table('contacts')->value('name'));
        $this->assertSame('Răstolița — „ghilimele” 🌲', json_decode($restored->table('settings')->where('key', 'test.unicode')->value('value')));
        $this->assertTrue(Schema::connection('ops_test_restore')->hasTable('cache'));
        $this->assertSame(DB::table('migrations')->count(), $restored->table('migrations')->count());
        // structura completă (indexuri unice) a fost refăcută
        $this->expectException(UniqueConstraintViolationException::class);
        $restored->table('settings')->insert(['key' => 'test.unicode', 'value' => '1', 'group' => 'g', 'is_secret' => 0]);
    }

    public function test_corrupted_or_truncated_backup_is_detected_before_touching_the_database(): void
    {
        $this->seedRows();
        $file = $this->tmpDir('dump').'/db.jsonl.gz';
        $dumper = new DatabaseDumper;
        $dumper->dump($file);

        // conținut modificat (un rând alterat)
        $lines = gzfile($file);
        foreach ($lines as $i => $line) {
            if (str_contains($line, 'a@example.test')) {
                $lines[$i] = str_replace('a@example.test', 'b@example.test', $line);
            }
        }
        $bad = dirname($file).'/bad.jsonl.gz';
        file_put_contents($bad, gzencode(implode('', $lines)));
        try {
            $dumper->restore($bad);
            $this->fail('Backupul alterat trebuia respins.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('suma de control', $e->getMessage());
        }
        $this->assertSame(1, DB::table('contacts')->count(), 'baza reală nu a fost atinsă');

        // fișier trunchiat
        $truncated = dirname($file).'/trunc.jsonl.gz';
        file_put_contents($truncated, gzencode(implode('', array_slice($lines, 0, 5))));
        $this->expectException(\RuntimeException::class);
        $dumper->verify($truncated);
    }

    public function test_backup_command_creates_verified_backup_and_rotates(): void
    {
        $this->seedRows();
        $service = app(BackupService::class);
        for ($i = 0; $i < 3; $i++) {
            $this->artisan('ops:backup', ['--keep' => 2])->assertSuccessful();
            usleep(1100000);
        }
        $list = $service->list();
        $this->assertCount(2, $list, 'rotația păstrează ultimele 2');
        $this->assertTrue($list[0]['verified']);
        $this->assertFileExists($list[0]['path'].'/db.jsonl.gz');
        $this->assertSame(hash_file('sha256', $list[0]['path'].'/db.jsonl.gz'), $list[0]['db']['sha256']);
        $this->assertFileExists(config('ops.backup.dir').'/.htaccess');
        $this->assertSame(3, AuditLog::where('action', 'backup.created')->count());
        $this->assertNotNull($service->find($list[0]['id']));
        $this->assertNull($service->find('../../etc'));
    }

    public function test_restore_verify_command_restores_into_temporary_database(): void
    {
        $this->seedRows();
        $this->artisan('ops:backup')->assertSuccessful();
        $this->artisan('ops:restore', ['--verify' => true])
            ->expectsOutputToContain('Test de restaurare reușit')
            ->assertSuccessful();
        $this->assertSame(1, DB::table('contacts')->count());
    }

    public function test_restore_refuses_to_overwrite_recent_business_activity(): void
    {
        $this->seedRows();
        $this->artisan('ops:backup')->assertSuccessful();
        $this->travel(5)->minutes();
        DB::table('leads')->insert(['reference' => 'POD-T-1', 'name' => 'Client nou', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertArrayHasKey('leads', BackupService::businessActivitySince(now()->subMinutes(2)));
        $this->artisan('ops:restore', ['--force' => true])->expectsOutputToContain('REFUZ')->assertFailed();
        $this->assertSame(1, DB::table('leads')->count(), 'cererea nouă nu a fost ștearsă');

        // restaurarea forțată efectivă (--ignore-recent-activity) este exercitată pe o instalare reală de scripts/test-update.sh
    }

    public function test_backup_download_requires_superadmin_two_factor_and_fresh_password(): void
    {
        $this->seedRows();
        $this->artisan('ops:backup')->assertSuccessful();
        $id = app(BackupService::class)->list()[0]['id'];
        $url = route('ops.backups.download', ['id' => $id, 'file' => 'db.jsonl.gz']);

        $this->get($url)->assertForbidden(); // neautentificat
        $this->actingAs($this->user(Role::Admin, true))->withSession(['ops.reauth_at' => time()])->get($url)->assertForbidden();
        $this->actingAs($this->user(Role::Superadmin, false))->withSession(['ops.reauth_at' => time()])->get($url)->assertForbidden();
        $super = $this->user(Role::Superadmin, true);
        $this->actingAs($super)->withSession(['ops.reauth_at' => 0])->get($url)->assertForbidden(); // fără reconfirmarea parolei
        $this->actingAs($super)->withSession(['ops.reauth_at' => time()])->get($url)->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'backup.downloaded')->count());
        $this->actingAs($super)->withSession(['ops.reauth_at' => time()])->get(route('ops.backups.download', ['id' => $id, 'file' => 'backup.json']))->assertNotFound();
    }
}
