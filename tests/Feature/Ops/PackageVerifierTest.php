<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\PackageVerifier\Manifest;
use App\Domain\Ops\PackageVerifier\PackageBuilder;
use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\PackageVerifier\PackageVerifier;
use Tests\TestCase;
use ZipArchive;

class PackageVerifierTest extends TestCase
{
    use OpsTestHelpers;

    private const FILES = [
        'VERSION' => "0.2.0\n",
        'app/Example.php' => "<?php\n// exemplu\n",
        'public/build/app.css' => 'body{color:#000}',
        'database/migrations/2027_01_01_000000_x.php' => "<?php\nreturn 1;\n",
    ];

    protected function tearDown(): void
    {
        $this->cleanupTmp();
        parent::tearDown();
    }

    private function assertRejected(string $reason, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Pachetul trebuia respins cu „{$reason}”.");
        } catch (PackageRejected $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
        }
    }

    /** Rescrie arhiva cu modificări, păstrând manifestul și semnătura originale. */
    private function repack(string $zip, callable $mutate): string
    {
        $out = $this->tmpDir('repack').'/p.zip';
        copy($zip, $out);
        $z = new ZipArchive;
        $z->open($out);
        $mutate($z);
        $z->close();

        return $out;
    }

    public function test_valid_package_is_accepted_and_extracted_to_staging(): void
    {
        $p = $this->makePackage(self::FILES);
        $staging = $this->tmpDir('st').'/x';
        $v = $this->verifier($p['keys']['public'])->verify($p['zip'], '0.1.0', $staging);

        $this->assertSame('0.2.0', $v->manifest->version);
        $this->assertCount(4, $v->manifest->files);
        $this->assertSame(self::FILES['app/Example.php'], file_get_contents($staging.'/app/Example.php'));
        $this->assertFileExists($staging.'/'.Manifest::FILE);
    }

    public function test_package_with_one_modified_byte_is_rejected(): void
    {
        $p = $this->makePackage(self::FILES);
        // (a) un octet schimbat într-un fișier din arhivă
        $tampered = $this->repack($p['zip'], fn (ZipArchive $z) => $z->addFromString('app/Example.php', "<?php\n// exemplX\n"));
        $staging = $this->tmpDir('st').'/x';
        $this->assertRejected('hash_mismatch', fn () => $this->verifier($p['keys']['public'])->verify($tampered, '0.1.0', $staging));
        $this->assertDirectoryDoesNotExist($staging, 'staging-ul trebuie șters la respingere');

        // (b) un octet schimbat în manifest ⇒ semnătura nu mai corespunde
        $z = new ZipArchive;
        $z->open($p['zip']);
        $manifest = $z->getFromName(Manifest::FILE);
        $z->close();
        $tampered2 = $this->repack($p['zip'], fn (ZipArchive $z) => $z->addFromString(Manifest::FILE, str_replace('"0.2.0"', '"0.2.1"', $manifest)));
        $this->assertRejected('signature_invalid', fn () => $this->verifier($p['keys']['public'])->verify($tampered2, '0.1.0'));

        // (c) un octet schimbat direct în fișierul ZIP (corupere brută)
        $raw = file_get_contents($p['zip']);
        $pos = (int) (strlen($raw) / 2);
        $raw[$pos] = chr(ord($raw[$pos]) ^ 0x01);
        $corrupt = $this->tmpDir('c').'/c.zip';
        file_put_contents($corrupt, $raw);
        try {
            $this->verifier($p['keys']['public'])->verify($corrupt, '0.1.0');
            $this->fail('Arhiva coruptă trebuia respinsă.');
        } catch (PackageRejected $e) {
            $this->assertContains($e->reason, ['hash_mismatch', 'signature_invalid', 'zip_invalid', 'size_mismatch', 'manifest_invalid', 'manifest_missing', 'signature_missing', 'unexpected_file', 'missing_file', 'path_unsafe']);
        }
    }

    public function test_corrupted_compressed_data_is_rejected_cleanly_at_any_position(): void
    {
        mt_srand(7);
        $body = implode("\n", array_map(fn () => (string) mt_rand(), range(1, 400)));
        $p = $this->makePackage(['app/Example.php' => "<?php\n/*\n{$body}\n*/\n"] + self::FILES);
        $raw = file_get_contents($p['zip']);
        $corrupt = $this->tmpDir('c').'/c.zip';
        for ($pos = 100; $pos < strlen($raw) - 100; $pos += 97) {
            $bad = $raw;
            $bad[$pos] = chr(ord($bad[$pos]) ^ 0x01);
            file_put_contents($corrupt, $bad);
            try {
                $this->verifier($p['keys']['public'])->verify($corrupt, '0.1.0', $this->tmpDir('st').'/x');
            } catch (PackageRejected) {
                $this->addToAssertionCount(1); // orice altă eroare (ex. „Zlib error”) pică testul

                continue;
            }
            // un octet din metadate nefolosite poate fi inofensiv: conținutul a fost verificat integral prin hash
        }
    }

    public function test_unsigned_package_is_rejected(): void
    {
        $p = $this->makePackage(self::FILES);
        $unsigned = $this->repack($p['zip'], fn (ZipArchive $z) => $z->deleteName(Manifest::SIGNATURE_FILE));
        $this->assertRejected('signature_missing', fn () => $this->verifier($p['keys']['public'])->verify($unsigned, '0.1.0'));
    }

    public function test_package_signed_with_another_key_is_rejected(): void
    {
        $p = $this->makePackage(self::FILES);
        $other = PackageBuilder::generateKeypair();
        $this->assertRejected('signature_invalid', fn () => $this->verifier($other['public'])->verify($p['zip'], '0.1.0'));
    }

    public function test_unexpected_file_outside_manifest_is_rejected(): void
    {
        $p = $this->makePackage(self::FILES);
        $extra = $this->repack($p['zip'], fn (ZipArchive $z) => $z->addFromString('public/shell.php', '<?php echo 1;'));
        $this->assertRejected('unexpected_file', fn () => $this->verifier($p['keys']['public'])->verify($extra, '0.1.0'));
    }

    public function test_path_traversal_is_rejected_even_when_signed(): void
    {
        $keys = PackageBuilder::generateKeypair();
        foreach (['../evil.php', 'app/../../evil.php', '/etc/passwd.php', 'app\\evil.php', "app/ev\0il.php", 'C:/evil.php', 'app/./x.php'] as $bad) {
            $zip = $this->signedZipWithRawEntries(['VERSION' => "0.2.0\n", $bad => '<?php'], $keys);
            $this->assertRejected('path_unsafe', fn () => $this->verifier($keys['public'])->verify($zip, '0.1.0'));
        }
        // traversal doar în arhivă (nu și în manifest)
        $p = $this->makePackage(self::FILES);
        $extra = $this->repack($p['zip'], fn (ZipArchive $z) => $z->addFromString('../../outside.php', '<?php'));
        $this->assertRejected('path_unsafe', fn () => $this->verifier($p['keys']['public'])->verify($extra, '0.1.0'));
    }

    public function test_symlinks_are_rejected(): void
    {
        $p = $this->makePackage(self::FILES);
        $link = $this->repack($p['zip'], function (ZipArchive $z): void {
            $z->setExternalAttributesName('app/Example.php', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        });
        $this->assertRejected('symlink', fn () => $this->verifier($p['keys']['public'])->verify($link, '0.1.0'));
    }

    public function test_protected_paths_and_disallowed_types_are_rejected(): void
    {
        $keys = PackageBuilder::generateKeypair();
        foreach (['.env', '.env.production', 'storage/installed.lock', 'storage/app/private/x.php', 'resources/keys/update-signing.pub', 'public/podreg-path.php', 'bootstrap/cache/config.php'] as $path) {
            $zip = $this->signedZipWithRawEntries(['VERSION' => "0.2.0\n", $path => 'x'], $keys);
            $this->assertRejected('protected_path', fn () => $this->verifier($keys['public'])->verify($zip, '0.1.0'));
        }
        foreach (['public/tool.exe', 'app/run.cgi', 'public/x.phtml', 'bin/tool'] as $path) {
            $zip = $this->signedZipWithRawEntries(['VERSION' => "0.2.0\n", $path => 'x'], $keys);
            $this->assertRejected('type_not_allowed', fn () => $this->verifier($keys['public'])->verify($zip, '0.1.0'));
        }
    }

    public function test_update_cannot_reenable_installer_state(): void
    {
        // installerul rămâne blocat prin storage/installed.lock; un pachet nu poate șterge sau rescrie nimic din storage/
        $keys = PackageBuilder::generateKeypair();
        $zip = $this->signedZipWithRawEntries(['public/install.php' => '<?php // nou', 'storage/install.secret' => str_repeat('a', 40)], $keys);
        $this->assertRejected('protected_path', fn () => $this->verifier($keys['public'])->verify($zip, '0.1.0'));
    }

    public function test_version_compatibility_is_enforced(): void
    {
        $p = $this->makePackage(self::FILES, ['compatible_from' => ['0.1.0']]);
        $v = $this->verifier($p['keys']['public']);
        $this->assertRejected('version_incompatible', fn () => $v->verify($p['zip'], '0.0.9'));
        $this->assertRejected('version_incompatible', fn () => $v->verify($p['zip'], '0.2.0')); // aceeași versiune
        $this->assertRejected('version_incompatible', fn () => $v->verify($p['zip'], '0.3.0')); // downgrade
        $this->assertSame('0.2.0', $v->verify($p['zip'], '0.1.0')->manifest->version);

        $full = $this->makePackage(self::FILES, ['type' => 'full', 'compatible_from' => []]);
        $this->assertRejected('version_incompatible', fn () => $this->verifier($full['keys']['public'])->verify($full['zip'], '0.1.0'));
    }

    public function test_php_requirement_and_vendor_lock_are_enforced(): void
    {
        $p = $this->makePackage(self::FILES, ['php_min' => '99.0.0']);
        $this->assertRejected('php_incompatible', fn () => $this->verifier($p['keys']['public'])->verify($p['zip'], '0.1.0'));

        $p = $this->makePackage(self::FILES, ['vendor_included' => false, 'composer_lock_sha256' => str_repeat('a', 64)]);
        $this->assertRejected('vendor_lock_mismatch', fn () => $this->verifier($p['keys']['public'])->verify($p['zip'], '0.1.0', null, str_repeat('b', 64)));
        $this->assertNotNull($this->verifier($p['keys']['public'])->verify($p['zip'], '0.1.0', null, str_repeat('a', 64)));
    }

    public function test_unpacked_size_limit_blocks_zip_bombs(): void
    {
        $p = $this->makePackage(['VERSION' => "0.2.0\n", 'public/big.txt' => str_repeat('A', 3 * 1024 * 1024)]);
        $this->assertRejected('unpacked_too_large', fn () => $this->verifier($p['keys']['public'], ['max_unpacked_bytes' => 1024 * 1024])->verify($p['zip'], '0.1.0'));
        $this->assertRejected('unpacked_too_large', fn () => $this->verifier($p['keys']['public'], ['max_ratio' => 10])->verify($p['zip'], '0.1.0'));
        $this->assertRejected('too_large', fn () => $this->verifier($p['keys']['public'], ['max_zip_bytes' => 100])->verify($p['zip'], '0.1.0'));
    }

    public function test_build_is_reproducible(): void
    {
        $keys = PackageBuilder::generateKeypair();
        $a = $this->makePackage(self::FILES, [], $keys);
        usleep(1100000); // alt moment, alt director sursă
        $b = $this->makePackage(array_reverse(self::FILES, true), [], $keys);
        $this->assertSame(hash_file('sha256', $a['zip']), hash_file('sha256', $b['zip']));
    }

    public function test_installed_public_key_is_valid(): void
    {
        $key = PackageVerifier::loadPublicKey((string) config('ops.update.public_key_file'));
        $this->assertSame(32, strlen($key));
    }

    /**
     * Arhivă semnată corect, dar cu nume de intrări arbitrare (inclusiv periculoase) — simulează un semnatar compromis
     * sau o greșeală de build: verificatorul trebuie să respingă oricum.
     *
     * @param  array<string, string>  $entries
     */
    private function signedZipWithRawEntries(array $entries, array $keys): string
    {
        $files = [];
        foreach ($entries as $path => $content) {
            $files[] = ['path' => $path, 'sha256' => hash('sha256', $content), 'size' => strlen($content)];
        }
        $manifest = json_encode([
            'format' => 1, 'product' => 'podreg', 'type' => 'update', 'version' => '0.2.0', 'compatible_from' => ['0.1.*'], 'php_min' => '8.3.0',
            'built_at' => '2027-01-01T00:00:00Z', 'vendor' => ['included' => false, 'composer_lock_sha256' => null], 'migrations' => [], 'files' => $files,
        ], JSON_UNESCAPED_SLASHES);
        $zip = $this->tmpDir('raw').'/r.zip';
        $z = new ZipArchive;
        $z->open($zip, ZipArchive::CREATE);
        $z->addFromString(Manifest::FILE, $manifest);
        $z->addFromString(Manifest::SIGNATURE_FILE, base64_encode(sodium_crypto_sign_detached($manifest, $keys['secret'])));
        foreach ($entries as $path => $content) {
            $z->addFromString($path, $content);
        }
        $z->close();

        return $zip;
    }
}
