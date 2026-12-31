<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\Security\Reauth;
use App\Enums\Role;
use App\Filament\Pages\Ops\Updates;
use App\Models\AuditLog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Paginile Sistem din panou: cine le vede și ce face „Actualizări” cu un pachet (doar verificare — fără a atinge codul). */
class OpsPagesTest extends TestCase
{
    use OpsTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        $this->cleanupTmp();
        parent::tearDown();
    }

    public function test_system_pages_are_limited_to_admins_with_two_factor(): void
    {
        config(['ops.backup.dir' => $this->tmpDir('bk'), 'ops.update.workdir' => $this->tmpDir('upd')]);
        $pages = ['/admin/actualizari', '/admin/backup', '/admin/stare-sistem', '/admin/jurnal-audit'];

        foreach ($pages as $url) {
            $this->get($url)->assertRedirect(); // neautentificat → login
        }
        foreach ([Role::Sales, Role::Editor, Role::Finance] as $role) {
            $this->actingAs($this->user($role, true));
            foreach ($pages as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        foreach ([Role::Superadmin, Role::Admin] as $role) {
            $this->actingAs($this->user($role, true));
            foreach ($pages as $url) {
                $this->get($url)->assertOk();
            }
        }
    }

    public function test_update_page_verifies_a_package_and_rejects_a_tampered_one(): void
    {
        $p = $this->makePackage(['app/Example.php' => "<?php\n// exemplu\n", 'VERSION' => "9.9.9\n"], ['version' => '9.9.9', 'compatible_from' => ['*'], 'composer_lock_sha256' => hash_file('sha256', base_path('composer.lock'))]);
        $keyFile = $this->tmpDir('key').'/update-signing.pub';
        file_put_contents($keyFile, base64_encode($p['keys']['public']));
        $work = $this->tmpDir('upd');
        mkdir($work.'/inbox', 0777, true);
        copy($p['zip'], $work.'/inbox/bun.zip');
        copy($p['zip'], $work.'/inbox/modificat.zip');
        $zip = new ZipArchive;
        $zip->open($work.'/inbox/modificat.zip');
        $zip->addFromString('app/Example.php', "<?php\n// alt continut\n");
        $zip->close();
        config(['ops.update.workdir' => $work, 'ops.update.public_key_file' => $keyFile]);
        $versionBefore = file_get_contents(base_path('VERSION'));

        $this->actingAs($this->user(Role::Superadmin, true));

        // fără parola reconfirmată, acțiunea este refuzată
        Livewire::test(Updates::class)->call('runUpdate', ['inbox' => 'bun.zip', 'verify_only' => true])->assertForbidden();

        Reauth::markFresh();
        Livewire::test(Updates::class)
            ->call('runUpdate', ['inbox' => 'bun.zip', 'verify_only' => true])
            ->assertNotified('Pachet valid');

        Livewire::test(Updates::class)
            ->call('runUpdate', ['inbox' => 'modificat.zip', 'verify_only' => true])
            ->assertNotified('Pachet respins — nu s-a modificat nimic');

        // aplicarea efectivă a unui pachet respins trece prin UpdateService: jurnal + audit, fără nicio modificare
        Livewire::test(Updates::class)
            ->call('runUpdate', ['inbox' => 'modificat.zip'])
            ->assertNotified('Pachet respins — nu s-a modificat nimic');
        $this->assertSame($versionBefore, file_get_contents(base_path('VERSION')));
        $this->assertFileDoesNotExist(base_path('app/Example.php'));
        $this->assertGreaterThanOrEqual(1, AuditLog::where('action', 'like', 'update.%')->count());
        $this->assertDatabaseHas('update_runs', ['status' => 'rejected']);
    }

    public function test_update_requires_two_factor_and_role(): void
    {
        config(['ops.update.workdir' => $this->tmpDir('upd')]);
        $this->actingAs($this->user(Role::Superadmin, false));
        Reauth::markFresh();
        Livewire::test(Updates::class)->call('runUpdate', ['inbox' => 'x.zip', 'verify_only' => true])->assertForbidden();
    }
}
