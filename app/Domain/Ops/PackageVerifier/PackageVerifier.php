<?php

namespace App\Domain\Ops\PackageVerifier;

use ZipArchive;

/**
 * Verifică un pachet ZIP ÎNAINTE de orice activare. Nu execută nimic din pachet.
 *
 * Ordinea: dimensiune → structură ZIP → semnătura Ed25519 a manifestului (cheie publică de încredere instalată)
 * → produs / versiune / PHP → fiecare intrare din arhivă (căi, linkuri simbolice, tipuri, căi protejate,
 * fișiere neprevăzute, dubluri, mărimi, raport de compresie) → extragere în staging privat cu numărarea octeților
 * și verificarea SHA-256 a fiecărui fișier. Orice abatere ⇒ PackageRejected și staging șters.
 *
 * Nu depinde de containerul Laravel (poate fi folosit și din scripturile de build/test).
 */
final class PackageVerifier
{
    private const S_IFMT = 0170000;

    private const S_IFREG = 0100000;

    /**
     * @param  string  $publicKey  cheia publică Ed25519 brută (32 octeți)
     * @param  array{product?: string, max_zip_bytes?: int, max_unpacked_bytes?: int, max_files?: int, max_ratio?: int,
     *     protected_paths?: list<string>, protected_exceptions?: list<string>, allowed_extensions?: list<string>,
     *     allowed_basenames?: list<string>}  $options
     */
    public function __construct(private readonly string $publicKey, private readonly array $options = []) {}

    public static function fromConfig(): self
    {
        return new self(self::loadPublicKey((string) config('ops.update.public_key_file')), (array) config('ops.update'));
    }

    public static function loadPublicKey(string $file): string
    {
        $raw = is_file($file) ? trim((string) file_get_contents($file)) : '';
        $key = base64_decode($raw, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new PackageRejected('trust_key_missing', 'Cheia publică de încredere lipsește sau este invalidă pe acest server.');
        }

        return $key;
    }

    /**
     * @param  string|null  $currentVersion  versiunea instalată (null = nu verifica compatibilitatea, ex. pachet complet)
     * @param  string|null  $stagingDir  director NOU pentru extragere (null = verifică fără a păstra fișierele)
     * @param  string|null  $installedLockSha256  hash-ul composer.lock instalat (pentru pachete fără vendor)
     */
    public function verify(string $zipPath, ?string $currentVersion = null, ?string $stagingDir = null, ?string $installedLockSha256 = null): VerifiedPackage
    {
        $o = $this->options;
        $maxZip = (int) ($o['max_zip_bytes'] ?? 200 * 1024 * 1024);
        $maxUnpacked = (int) ($o['max_unpacked_bytes'] ?? 600 * 1024 * 1024);
        $maxFiles = (int) ($o['max_files'] ?? 60000);
        $maxRatio = (int) ($o['max_ratio'] ?? 200);

        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw new PackageRejected('zip_invalid', 'Fișierul încărcat nu poate fi citit.');
        }
        if (filesize($zipPath) > $maxZip) {
            throw new PackageRejected('too_large', 'Arhiva depășește dimensiunea maximă admisă.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new PackageRejected('zip_invalid', 'Fișierul nu este o arhivă ZIP validă.');
        }

        $cleanup = false;
        try {
            if ($zip->numFiles > $maxFiles + 2) {
                throw new PackageRejected('too_many_files', 'Arhiva conține prea multe fișiere.');
            }

            // 1) manifest + semnătură (înainte de a ne uita la orice altceva din arhivă)
            $manifestJson = $this->readSmallEntry($zip, Manifest::FILE, 32 * 1024 * 1024);
            if ($manifestJson === null) {
                throw new PackageRejected('manifest_missing', 'Pachetul nu conține manifest.json.');
            }
            $sigRaw = $this->readSmallEntry($zip, Manifest::SIGNATURE_FILE, 4096);
            if ($sigRaw === null) {
                throw new PackageRejected('signature_missing', 'Pachetul nu este semnat (lipsește manifest.json.sig).');
            }
            $signature = base64_decode(trim($sigRaw), true);
            if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
                || ! sodium_crypto_sign_verify_detached($signature, $manifestJson, $this->publicKey)) {
                throw new PackageRejected('signature_invalid', 'Semnătura pachetului nu corespunde cheii de încredere. Pachetul a fost modificat sau nu provine de la VITIM.');
            }

            // 2) conținutul manifestului (acum de încredere)
            $manifest = Manifest::fromJson($manifestJson);
            if ($manifest->product !== ($o['product'] ?? 'podreg')) {
                throw new PackageRejected('product_mismatch', 'Pachetul este pentru alt produs.');
            }
            if (version_compare(PHP_VERSION, $manifest->phpMin, '<')) {
                throw new PackageRejected('php_incompatible', "Pachetul cere PHP ≥ {$manifest->phpMin}; serverul are ".PHP_VERSION.'.');
            }
            if ($currentVersion !== null) {
                if ($manifest->type !== 'update') {
                    throw new PackageRejected('version_incompatible', 'Acesta este un pachet de instalare completă, nu unul de actualizare.');
                }
                if (version_compare($manifest->version, $currentVersion, '<=')) {
                    throw new PackageRejected('version_incompatible', "Versiunea pachetului ({$manifest->version}) nu este mai nouă decât cea instalată ({$currentVersion}).");
                }
                if (! $manifest->acceptsFrom($currentVersion)) {
                    throw new PackageRejected('version_incompatible', "Pachetul {$manifest->version} nu se poate aplica peste versiunea {$currentVersion}.");
                }
                if (! $manifest->vendorIncluded && $installedLockSha256 !== null && $manifest->composerLockSha256 !== $installedLockSha256) {
                    throw new PackageRejected('vendor_lock_mismatch', 'Pachetul nu include dependențele, iar cele instalate diferă de cele așteptate. Folosește pachetul cu vendor.');
                }
            }
            if (count($manifest->files) > $maxFiles) {
                throw new PackageRejected('too_many_files', 'Manifestul declară prea multe fișiere.');
            }
            if ($manifest->totalBytes() > $maxUnpacked) {
                throw new PackageRejected('unpacked_too_large', 'Dimensiunea dezarhivată declarată depășește limita.');
            }
            foreach (array_keys($manifest->files) as $path) {
                $this->assertSafePath($path);
                $this->assertAllowed($path, $manifest->type);
            }

            // 3) fiecare intrare din arhivă
            $seen = [];
            $entries = []; // path => index
            $declaredTotal = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i, ZipArchive::FL_UNCHANGED);
                $name = $stat === false ? null : $zip->getNameIndex($i, ZipArchive::FL_ENC_RAW);
                if ($stat === false || $name === false || $name === null) {
                    throw new PackageRejected('zip_invalid', 'Arhiva conține o intrare ilizibilă.');
                }
                $this->assertSafePath($name);
                $this->assertRegularFile($zip, $i, $name);

                $lower = mb_strtolower($name);
                if (isset($seen[$lower])) {
                    throw new PackageRejected('duplicate_entry', 'Arhiva conține aceeași cale de două ori: '.$name);
                }
                $seen[$lower] = true;

                if ($name === Manifest::FILE || $name === Manifest::SIGNATURE_FILE) {
                    continue;
                }
                if (! isset($manifest->files[$name])) {
                    throw new PackageRejected('unexpected_file', 'Fișier neprevăzut în arhivă (nu apare în manifest): '.$name);
                }
                if ((int) $stat['size'] !== $manifest->files[$name]['size']) {
                    throw new PackageRejected('size_mismatch', 'Mărimea nu corespunde manifestului: '.$name);
                }
                if ($stat['comp_size'] > 0 && $maxRatio < $stat['size'] / $stat['comp_size'] && $stat['size'] > 1024 * 1024) {
                    throw new PackageRejected('unpacked_too_large', 'Raport de compresie suspect: '.$name);
                }
                $declaredTotal += (int) $stat['size'];
                if ($declaredTotal > $maxUnpacked) {
                    throw new PackageRejected('unpacked_too_large', 'Dimensiunea dezarhivată depășește limita.');
                }
                $entries[$name] = $i;
            }
            foreach (array_keys($manifest->files) as $path) {
                if (! isset($entries[$path])) {
                    throw new PackageRejected('missing_file', 'Lipsește din arhivă un fișier din manifest: '.$path);
                }
            }

            // 4) extragere controlată + hash pe fiecare fișier (nu ne bazăm pe mărimile declarate)
            if ($stagingDir !== null) {
                if (file_exists($stagingDir) && (! is_dir($stagingDir) || count(scandir($stagingDir) ?: []) > 2)) {
                    throw new PackageRejected('staging_not_empty', 'Directorul de staging nu este gol.');
                }
                if (! is_dir($stagingDir) && ! @mkdir($stagingDir, 0700, true) && ! is_dir($stagingDir)) {
                    throw new PackageRejected('staging_failed', 'Nu pot crea directorul de staging.');
                }
                $cleanup = true;
            }
            $written = 0;
            foreach ($entries as $path => $index) {
                $expected = $manifest->files[$path];
                $in = $zip->getStreamIndex($index);
                if ($in === false) {
                    throw new PackageRejected('zip_invalid', 'Nu pot citi din arhivă: '.$path);
                }
                $out = null;
                if ($stagingDir !== null) {
                    $target = $stagingDir.'/'.$path;
                    if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0700, true) && ! is_dir(dirname($target))) {
                        throw new PackageRejected('staging_failed', 'Nu pot crea directorul pentru: '.$path);
                    }
                    $out = fopen($target, 'xb'); // 'x': nu suprascrie niciodată
                    if ($out === false) {
                        throw new PackageRejected('staging_failed', 'Nu pot scrie în staging: '.$path);
                    }
                }
                $ctx = hash_init('sha256');
                $bytes = 0;
                while (! feof($in)) {
                    $chunk = @fread($in, 1 << 16); // date comprimate stricate ⇒ citire incompletă ⇒ respins mai jos prin mărime/hash
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    $bytes += strlen($chunk);
                    if ($bytes > $expected['size']) {
                        throw new PackageRejected('size_mismatch', 'Fișierul dezarhivat este mai mare decât în manifest: '.$path);
                    }
                    hash_update($ctx, $chunk);
                    if ($out && fwrite($out, $chunk) !== strlen($chunk)) {
                        throw new PackageRejected('staging_failed', 'Scriere incompletă în staging (spațiu pe disc?): '.$path);
                    }
                }
                fclose($in);
                if ($out) {
                    fclose($out);
                }
                $written += $bytes;
                if ($bytes !== $expected['size'] || ! hash_equals($expected['sha256'], hash_final($ctx))) {
                    throw new PackageRejected('hash_mismatch', 'Conținutul nu corespunde manifestului (fișier modificat): '.$path);
                }
            }

            if ($stagingDir !== null) {
                file_put_contents($stagingDir.'/'.Manifest::FILE, $manifestJson);
                file_put_contents($stagingDir.'/'.Manifest::SIGNATURE_FILE, trim($sigRaw)."\n");
            }
            $cleanup = false;

            return new VerifiedPackage($manifest, $zipPath, (string) hash_file('sha256', $zipPath), $stagingDir, $manifestJson, trim($sigRaw));
        } finally {
            $zip->close();
            if ($cleanup && $stagingDir !== null) {
                self::removeDir($stagingDir);
            }
        }
    }

    private function readSmallEntry(ZipArchive $zip, string $name, int $max): ?string
    {
        $index = $zip->locateName($name);
        if ($index === false) {
            return null;
        }
        $stat = $zip->statIndex($index);
        if ($stat === false || $stat['size'] > $max) {
            throw new PackageRejected('manifest_invalid', "{$name} are o mărime neașteptată.");
        }
        $in = $zip->getStreamIndex($index);
        $data = $in === false ? false : @stream_get_contents($in, $max + 1);
        if ($in) {
            fclose($in);
        }
        if ($data === false || strlen($data) > $max) {
            throw new PackageRejected('manifest_invalid', "{$name} nu poate fi citit.");
        }

        return $data;
    }

    public function assertSafePath(string $path): void
    {
        $bad = $path === ''
            || strlen($path) > 400
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || str_ends_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path)
            || preg_match('/[\x00-\x1F\x7F]/', $path)
            || ! mb_check_encoding($path, 'UTF-8');
        if (! $bad) {
            foreach (explode('/', $path) as $segment) {
                if ($segment === '' || $segment === '.' || $segment === '..' || rtrim($segment, '. ') !== $segment) {
                    $bad = true;
                    break;
                }
            }
        }
        if ($bad) {
            throw new PackageRejected('path_unsafe', 'Cale nesigură în pachet: '.substr(preg_replace('/[^\x20-\x7E]/', '?', $path) ?? '?', 0, 120));
        }
    }

    private function assertRegularFile(ZipArchive $zip, int $index, string $name): void
    {
        $opsys = 0;
        $attr = 0;
        if ($zip->getExternalAttributesIndex($index, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
            $type = ($attr >> 16) & self::S_IFMT;
            if ($type !== 0 && $type !== self::S_IFREG) {
                throw new PackageRejected('symlink', 'Pachetul conține un link simbolic sau un fișier special: '.$name);
            }
        }
    }

    public function assertAllowed(string $path, string $type = 'update'): void
    {
        $o = $this->options;
        // Pachetul COMPLET poate aduce scheletul gol al directoarelor de lucru (doar fișiere .gitignore).
        if ($type === 'full' && preg_match('#^(storage|bootstrap/cache)(/[A-Za-z0-9_-]+)*/\.gitignore$#', $path)) {
            return;
        }
        if ($type === 'full' && $path === 'resources/keys/update-signing.pub') {
            return;
        }
        foreach ((array) ($o['protected_paths'] ?? ['.env', '.env.*', 'storage/*']) as $pattern) {
            if ($this->matches($pattern, $path) && ! in_array($path, (array) ($o['protected_exceptions'] ?? ['.env.example']), true)) {
                throw new PackageRejected('protected_path', 'Pachetul încearcă să scrie într-o zonă protejată: '.$path);
            }
        }
        if ($path === Manifest::FILE || $path === Manifest::SIGNATURE_FILE) {
            throw new PackageRejected('manifest_invalid', 'Manifestul nu se poate lista pe sine.');
        }

        $base = basename($path);
        $allowedExt = (array) ($o['allowed_extensions'] ?? ['php']);
        $allowedBase = (array) ($o['allowed_basenames'] ?? []);
        if (in_array($base, $allowedBase, true)) {
            return;
        }
        $ext = str_contains(ltrim($base, '.'), '.') ? strtolower(pathinfo($base, PATHINFO_EXTENSION)) : (str_starts_with($base, '.') ? strtolower(substr($base, 1)) : '');
        if ($ext === '' || ! in_array($ext, $allowedExt, true)) {
            throw new PackageRejected('type_not_allowed', 'Tip de fișier nepermis în pachet: '.$path);
        }
    }

    private function matches(string $pattern, string $path): bool
    {
        if (str_ends_with($pattern, '/*')) {
            $dir = substr($pattern, 0, -2);

            return $path === $dir || str_starts_with($path, $dir.'/');
        }
        if (str_ends_with($pattern, '.*')) {
            return str_starts_with($path, substr($pattern, 0, -1));
        }

        return $path === $pattern;
    }

    public static function removeDir(string $dir): void
    {
        if (! is_dir($dir) || is_link($dir)) {
            @unlink($dir);

            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $p = $dir.'/'.$entry;
            is_dir($p) && ! is_link($p) ? self::removeDir($p) : @unlink($p);
        }
        @rmdir($dir);
    }
}
