<?php

namespace App\Domain\Ops\Installer;

use App\Domain\Ops\Health\HealthChecker;

/** Verificările de mediu ale installerului: PHP, extensii, spațiu, permisiuni. Fără dependență de Laravel. */
final class Requirements
{
    public const PHP_MIN = '8.3.0';

    public const WRITABLE_DIRS = [
        'storage', 'storage/app', 'storage/app/private', 'storage/app/public', 'storage/framework', 'storage/framework/cache',
        'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache',
    ];

    public function __construct(private readonly string $basePath, private readonly ?string $phpVersion = null, private readonly ?array $loadedExtensions = null) {}

    /** @return list<array{key: string, label: string, ok: bool, detail: string, critical: bool}> */
    public function check(): array
    {
        $php = $this->phpVersion ?? PHP_VERSION;
        $loaded = $this->loadedExtensions ?? array_map('strtolower', get_loaded_extensions());
        $out = [];
        $out[] = ['key' => 'php', 'label' => 'PHP ≥ '.self::PHP_MIN, 'ok' => version_compare($php, self::PHP_MIN, '>='), 'detail' => $php, 'critical' => true];

        $required = [...HealthChecker::requiredExtensions(), 'pdo_mysql'];
        $missing = array_values(array_filter($required, fn ($e) => ! in_array(strtolower($e), $loaded, true)));
        // pdo_mysql poate lipsi doar dacă se folosește SQLite (demonstrație); îl raportăm separat
        $missingCritical = array_values(array_diff($missing, ['pdo_mysql']));
        $out[] = ['key' => 'extensions', 'label' => 'Extensii PHP', 'ok' => $missingCritical === [], 'detail' => $missingCritical === [] ? 'toate prezente' : 'lipsesc: '.implode(', ', $missingCritical).' (cPanel → Select PHP Version → Extensions)', 'critical' => true];
        $out[] = ['key' => 'pdo_mysql', 'label' => 'Driver MySQL/MariaDB (pdo_mysql)', 'ok' => ! in_array('pdo_mysql', $missing, true), 'detail' => in_array('pdo_mysql', $missing, true) ? 'lipsește — obligatoriu pentru MySQL' : 'prezent', 'critical' => false];

        $free = @disk_free_space($this->basePath);
        $mb = $free === false ? null : (int) floor($free / 1048576);
        $out[] = ['key' => 'disk', 'label' => 'Spațiu liber pe disc (min. 500 MB)', 'ok' => $mb === null || $mb >= 500, 'detail' => $mb === null ? 'necunoscut (funcție dezactivată)' : "{$mb} MB", 'critical' => $mb !== null && $mb < 100];

        $bad = [];
        foreach (self::WRITABLE_DIRS as $dir) {
            $path = $this->basePath.'/'.$dir;
            if (! is_dir($path)) {
                @mkdir($path, 0755, true);
            }
            if (! is_dir($path) || ! is_writable($path)) {
                $bad[] = $dir;
            }
        }
        $out[] = ['key' => 'writable', 'label' => 'Permisiuni de scriere (storage/, bootstrap/cache/)', 'ok' => $bad === [], 'detail' => $bad === [] ? 'ok' : 'fără drept de scriere: '.implode(', ', $bad).' (setează 755 din File Manager)', 'critical' => true];

        $envDir = is_file($this->basePath.'/.env') ? is_writable($this->basePath.'/.env') : is_writable($this->basePath);
        $out[] = ['key' => 'env', 'label' => 'Poate scrie fișierul .env', 'ok' => $envDir, 'detail' => $envDir ? 'ok' : 'directorul aplicației nu permite scrierea .env', 'critical' => true];

        $vendor = is_file($this->basePath.'/vendor/autoload.php');
        $out[] = ['key' => 'vendor', 'label' => 'Dependențe incluse (vendor/)', 'ok' => $vendor, 'detail' => $vendor ? 'prezente' : 'lipsește vendor/ — folosește pachetul COMPLET', 'critical' => true];

        $assets = is_file($this->basePath.'/public/build/manifest.json') || is_file(dirname($this->basePath).'/public_html/build/manifest.json');
        $out[] = ['key' => 'assets', 'label' => 'Asseturi compilate', 'ok' => $assets, 'detail' => $assets ? 'prezente' : 'nu găsesc build/manifest.json (verifică directorul public)', 'critical' => false];

        return $out;
    }

    /** @param list<array{ok: bool, critical: bool}> $checks */
    public static function passes(array $checks): bool
    {
        foreach ($checks as $c) {
            if ($c['critical'] && ! $c['ok']) {
                return false;
            }
        }

        return true;
    }
}
