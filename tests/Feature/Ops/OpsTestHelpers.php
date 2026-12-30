<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\PackageVerifier\PackageBuilder;
use App\Domain\Ops\PackageVerifier\PackageVerifier;
use App\Enums\Role;
use App\Models\User;

trait OpsTestHelpers
{
    /** @var list<string> */
    private array $tmpDirs = [];

    protected function tmpDir(string $prefix = 'ops'): string
    {
        $dir = sys_get_temp_dir().'/podreg-test-'.$prefix.'-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tmpDirs[] = $dir;

        return $dir;
    }

    protected function cleanupTmp(): void
    {
        foreach ($this->tmpDirs as $dir) {
            PackageVerifier::removeDir($dir);
        }
        $this->tmpDirs = [];
    }

    protected function user(Role $role, bool $twoFactor = false, array $extra = []): User
    {
        $user = User::factory()->create();
        $user->forceFill(array_merge(['role' => $role->value, 'is_active' => true, 'must_reset_password' => false], $extra))->save();
        if ($twoFactor) {
            $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        }

        return $user->fresh();
    }

    /** @param array<string, string> $files */
    protected function writeFiles(string $dir, array $files): void
    {
        foreach ($files as $path => $content) {
            @mkdir(dirname($dir.'/'.$path), 0777, true);
            file_put_contents($dir.'/'.$path, $content);
        }
    }

    /**
     * Construiește un pachet semnat din fișierele date.
     *
     * @param  array<string, string>  $files
     * @return array{zip: string, keys: array{public: string, secret: string}, manifest: array}
     */
    protected function makePackage(array $files, array $meta = [], ?array $keys = null): array
    {
        $keys ??= PackageBuilder::generateKeypair();
        $src = $this->tmpDir('src');
        $this->writeFiles($src, $files);
        $zip = $this->tmpDir('zip').'/package.zip';
        $r = PackageBuilder::build($src, array_keys($files), $meta + ['type' => 'update', 'version' => '0.2.0', 'compatible_from' => ['0.1.*']], $keys['secret'], $zip, 1798761600);

        return ['zip' => $zip, 'keys' => $keys, 'manifest' => $r['manifest']];
    }

    protected function verifier(string $publicKey, array $options = []): PackageVerifier
    {
        return new PackageVerifier($publicKey, $options + [
            'product' => 'podreg',
            'protected_paths' => config('ops.update.protected_paths'),
            'protected_exceptions' => config('ops.update.protected_exceptions'),
            'allowed_extensions' => config('ops.update.allowed_extensions'),
            'allowed_basenames' => config('ops.update.allowed_basenames'),
        ]);
    }
}
