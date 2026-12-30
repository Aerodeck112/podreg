<?php

namespace App\Domain\Ops\Updater;

use App\Domain\Ops\Health\HealthChecker;
use Illuminate\Support\Facades\Artisan;

/**
 * Pașii de după comutarea fișierelor, rulați pe codul NOU (ideal într-un proces PHP nou):
 * golire cache → migrări (--force) → verificări de sănătate. Întoarce un rezultat simplu, serializabil.
 */
final class UpdateFinalizer
{
    /** @return array{ok: bool, stage: string, detail: string, migrated: bool} */
    public function run(string $expectedVersion, ?string $simulateFailure = null): array
    {
        if (app()->environment('production')) {
            $simulateFailure = null; // injectarea de defecte nu există în producție
        }
        $migrated = false;
        try {
            self::clearCompiled();

            if ($simulateFailure === 'migrate') {
                throw new \RuntimeException('Defect simulat la migrare.');
            }
            Artisan::call('migrate', ['--force' => true]);
            $migrated = true;
        } catch (\Throwable $e) {
            return ['ok' => false, 'stage' => 'migrate', 'detail' => mb_substr($e->getMessage(), 0, 500), 'migrated' => $migrated];
        }

        try {
            if ($simulateFailure === 'health') {
                throw new \RuntimeException('Defect simulat la verificările de sănătate.');
            }
            $checks = (new HealthChecker)->run($expectedVersion);
            if (! HealthChecker::passes($checks)) {
                $failed = array_filter($checks, fn ($c) => $c['critical'] && ! $c['ok']);

                return ['ok' => false, 'stage' => 'health', 'detail' => implode('; ', array_map(fn ($c) => $c['label'].': '.$c['detail'], $failed)), 'migrated' => true];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'stage' => 'health', 'detail' => mb_substr($e->getMessage(), 0, 500), 'migrated' => true];
        }

        return ['ok' => true, 'stage' => 'done', 'detail' => 'ok', 'migrated' => true];
    }

    /** Șterge cache-urile compilate (config, rute, evenimente, pachete, view-uri) fără a depinde de comenzi artisan. */
    public static function clearCompiled(?string $basePath = null): void
    {
        $basePath ??= base_path();
        foreach (glob($basePath.'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }
        foreach (glob($basePath.'/storage/framework/views/*.php') ?: [] as $file) {
            @unlink($file);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }
}
