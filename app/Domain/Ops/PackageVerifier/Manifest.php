<?php

namespace App\Domain\Ops\PackageVerifier;

/**
 * manifest.json al unui pachet PODREG (format 1). Semnătura Ed25519 detașată acoperă octeții exacți ai fișierului.
 */
final class Manifest
{
    public const FORMAT = 1;

    public const FILE = 'manifest.json';

    public const SIGNATURE_FILE = 'manifest.json.sig';

    /** @param array<string, array{sha256: string, size: int}> $files  cheie = cale relativă */
    public function __construct(
        public readonly string $product,
        public readonly string $type,
        public readonly string $version,
        public readonly array $compatibleFrom,
        public readonly string $phpMin,
        public readonly string $builtAt,
        public readonly bool $vendorIncluded,
        public readonly ?string $composerLockSha256,
        public readonly array $migrations,
        public readonly array $files,
        public readonly array $raw = [],
    ) {}

    public static function fromJson(string $json): self
    {
        try {
            $d = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new PackageRejected('manifest_invalid', 'Manifestul nu este JSON valid.');
        }
        if (! is_array($d) || ($d['format'] ?? null) !== self::FORMAT) {
            throw new PackageRejected('manifest_invalid', 'Format de manifest necunoscut.');
        }
        foreach (['product', 'type', 'version', 'php_min', 'built_at'] as $k) {
            if (! isset($d[$k]) || ! is_string($d[$k]) || $d[$k] === '') {
                throw new PackageRejected('manifest_invalid', "Manifest incomplet: lipsește „{$k}”.");
            }
        }
        if (! in_array($d['type'], ['full', 'update'], true) || ! preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $d['version'])) {
            throw new PackageRejected('manifest_invalid', 'Tip sau versiune invalidă în manifest.');
        }
        if (! isset($d['files']) || ! is_array($d['files']) || $d['files'] === []) {
            throw new PackageRejected('manifest_invalid', 'Manifestul nu conține lista de fișiere.');
        }

        $files = [];
        foreach ($d['files'] as $f) {
            if (! is_array($f) || ! is_string($f['path'] ?? null) || ! is_string($f['sha256'] ?? null) || ! is_int($f['size'] ?? null)
                || ! preg_match('/^[a-f0-9]{64}$/', $f['sha256']) || $f['size'] < 0) {
                throw new PackageRejected('manifest_invalid', 'Intrare de fișier invalidă în manifest.');
            }
            if (isset($files[$f['path']])) {
                throw new PackageRejected('manifest_invalid', 'Cale duplicată în manifest: '.$f['path']);
            }
            $files[$f['path']] = ['sha256' => $f['sha256'], 'size' => $f['size']];
        }

        return new self(
            product: $d['product'],
            type: $d['type'],
            version: $d['version'],
            compatibleFrom: array_values(array_filter((array) ($d['compatible_from'] ?? []), 'is_string')),
            phpMin: $d['php_min'],
            builtAt: $d['built_at'],
            vendorIncluded: (bool) ($d['vendor']['included'] ?? false),
            composerLockSha256: is_string($d['vendor']['composer_lock_sha256'] ?? null) ? $d['vendor']['composer_lock_sha256'] : null,
            migrations: array_values(array_filter((array) ($d['migrations'] ?? []), 'is_string')),
            files: $files,
            raw: $d,
        );
    }

    public function totalBytes(): int
    {
        return array_sum(array_column($this->files, 'size'));
    }

    public function acceptsFrom(string $currentVersion): bool
    {
        foreach ($this->compatibleFrom as $pattern) {
            $regex = '/^'.str_replace('\*', '[0-9A-Za-z.+-]*', preg_quote($pattern, '/')).'$/';
            if (preg_match($regex, $currentVersion)) {
                return true;
            }
        }

        return false;
    }
}
