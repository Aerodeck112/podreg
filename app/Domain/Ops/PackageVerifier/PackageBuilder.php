<?php

namespace App\Domain\Ops\PackageVerifier;

use RuntimeException;
use ZipArchive;

/**
 * Construiește determinist un pachet ZIP semnat dintr-un director pregătit.
 * Reproductibil: ordine stabilă (sortare pe octeți), timp fix (SOURCE_DATE_EPOCH), permisiuni fixe, compresie fixă.
 * Folosit de scripts/build-package.php (mediul de build) și de teste. Cheia privată NU se află niciodată pe server.
 */
final class PackageBuilder
{
    /**
     * @param  list<string>  $paths  căi relative la $sourceDir
     * @param  array{product?: string, type: string, version: string, compatible_from?: list<string>, php_min?: string,
     *     vendor_included?: bool, composer_lock_sha256?: ?string, migrations?: list<string>}  $meta
     * @param  string  $secretKey  cheia privată Ed25519 brută (64 octeți)
     * @return array{manifest: array, manifest_json: string, zip_sha256: string, files: int, bytes: int}
     */
    public static function build(string $sourceDir, array $paths, array $meta, string $secretKey, string $outZip, int $epoch): array
    {
        $sourceDir = rtrim($sourceDir, '/');
        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);

        $files = [];
        $total = 0;
        foreach ($paths as $path) {
            $abs = $sourceDir.'/'.$path;
            if (is_link($abs) || ! is_file($abs)) {
                throw new RuntimeException("Nu pot împacheta (lipsă sau link simbolic): {$path}");
            }
            $size = filesize($abs);
            $files[] = ['path' => $path, 'sha256' => hash_file('sha256', $abs), 'size' => $size];
            $total += $size;
        }

        $manifest = [
            'format' => Manifest::FORMAT,
            'product' => $meta['product'] ?? 'podreg',
            'type' => $meta['type'],
            'version' => $meta['version'],
            'compatible_from' => array_values($meta['compatible_from'] ?? []),
            'php_min' => $meta['php_min'] ?? '8.3.0',
            'built_at' => gmdate('Y-m-d\TH:i:s\Z', $epoch),
            'source_date_epoch' => $epoch,
            'vendor' => [
                'included' => (bool) ($meta['vendor_included'] ?? false),
                'composer_lock_sha256' => $meta['composer_lock_sha256'] ?? null,
            ],
            'migrations' => array_values($meta['migrations'] ?? []),
            'total_files' => count($files),
            'total_bytes' => $total,
            'files' => $files,
        ];
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        $signature = base64_encode(sodium_crypto_sign_detached($manifestJson, $secretKey))."\n";

        self::writeZip($sourceDir, $paths, [Manifest::FILE => $manifestJson, Manifest::SIGNATURE_FILE => $signature], $outZip, $epoch);

        return [
            'manifest' => $manifest,
            'manifest_json' => $manifestJson,
            'zip_sha256' => (string) hash_file('sha256', $outZip),
            'files' => count($files),
            'bytes' => $total,
        ];
    }

    /**
     * @param  list<string>  $paths
     * @param  array<string, string>  $inline  nume => conținut (adăugate la început)
     */
    public static function writeZip(string $sourceDir, array $paths, array $inline, string $outZip, int $epoch): void
    {
        @mkdir(dirname($outZip), 0775, true);
        @unlink($outZip);
        $zip = new ZipArchive;
        if ($zip->open($outZip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException("Nu pot crea arhiva {$outZip}");
        }
        $finish = function (string $name) use ($zip, $epoch): void {
            $zip->setMtimeName($name, $epoch);
            $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 9);
            $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
        };
        foreach ($inline as $name => $content) {
            $zip->addFromString($name, $content);
            $finish($name);
        }
        foreach ($paths as $path) {
            if (! $zip->addFile($sourceDir.'/'.$path, $path)) {
                throw new RuntimeException("Nu pot adăuga în arhivă: {$path}");
            }
            $finish($path);
        }
        if (! $zip->close()) {
            throw new RuntimeException('Nu pot finaliza arhiva.');
        }
    }

    /** @return array{public: string, secret: string} chei brute */
    public static function generateKeypair(): array
    {
        $kp = sodium_crypto_sign_keypair();

        return ['public' => sodium_crypto_sign_publickey($kp), 'secret' => sodium_crypto_sign_secretkey($kp)];
    }
}
