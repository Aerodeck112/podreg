<?php

namespace App\Domain\Ops\Health;

use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verificări de sănătate folosite de: pagina „Stare sistem”, ruta /ops/health și pasul de validare de după o actualizare.
 * Fiecare verificare: ['key', 'label', 'ok' (bool), 'critical' (bool), 'detail'].
 */
final class HealthChecker
{
    /** @return list<array{key: string, label: string, ok: bool, critical: bool, detail: string}> */
    public function run(?string $expectedVersion = null): array
    {
        $checks = [];
        $add = function (string $key, string $label, bool $critical, callable $fn) use (&$checks): void {
            try {
                [$ok, $detail] = $fn();
            } catch (\Throwable $e) {
                [$ok, $detail] = [false, mb_substr($e->getMessage(), 0, 300)];
            }
            $checks[] = ['key' => $key, 'label' => $label, 'ok' => (bool) $ok, 'critical' => $critical, 'detail' => (string) $detail];
        };

        $version = trim((string) @file_get_contents(base_path('VERSION')));
        $add('version', 'Versiune aplicație', true, fn () => [
            $version !== '' && ($expectedVersion === null || $expectedVersion === $version),
            $version.($expectedVersion && $expectedVersion !== $version ? " (așteptat {$expectedVersion})" : ''),
        ]);
        $add('php', 'Versiune PHP', true, fn () => [version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION]);
        $add('extensions', 'Extensii PHP', true, function () {
            $missing = array_values(array_filter(self::requiredExtensions(), fn ($e) => ! extension_loaded($e)));

            return [$missing === [], $missing === [] ? 'toate prezente' : 'lipsesc: '.implode(', ', $missing)];
        });
        $add('app_key', 'Cheia aplicației (APP_KEY)', true, fn () => [filled(config('app.key')), filled(config('app.key')) ? 'setată' : 'lipsește']);
        $add('database', 'Bază de date', true, function () {
            DB::connection()->getPdo();
            $n = DB::table('migrations')->count();

            return [true, DB::connection()->getDriverName().", {$n} migrări aplicate"];
        });
        $add('migrations', 'Migrări în așteptare', true, function () {
            $ran = DB::table('migrations')->pluck('migration')->all();
            $pending = [];
            foreach (glob(database_path('migrations/*.php')) ?: [] as $f) {
                if (! in_array(basename($f, '.php'), $ran, true)) {
                    $pending[] = basename($f, '.php');
                }
            }

            return [$pending === [], $pending === [] ? 'niciuna' : count($pending).' neaplicate: '.implode(', ', array_slice($pending, 0, 3))];
        });
        $add('core_tables', 'Tabele de bază', true, function () {
            $missing = array_values(array_filter(['users', 'settings', 'audit_logs'], fn ($t) => ! Schema::hasTable($t)));

            return [$missing === [], $missing === [] ? 'prezente' : 'lipsesc: '.implode(', ', $missing)];
        });
        $add('storage', 'Scriere în storage', true, function () {
            $bad = [];
            foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
                $p = storage_path($dir);
                if (! is_dir($p) || ! is_writable($p)) {
                    $bad[] = 'storage/'.$dir;
                }
            }
            $probe = storage_path('app/.ops-probe');
            if (@file_put_contents($probe, 'ok') !== 2) {
                $bad[] = 'scriere efectivă';
            }
            @unlink($probe);

            return [$bad === [], $bad === [] ? 'ok' : 'probleme: '.implode(', ', $bad)];
        });
        $add('bootstrap_cache', 'Scriere în bootstrap/cache', true, fn () => [is_writable(base_path('bootstrap/cache')), is_writable(base_path('bootstrap/cache')) ? 'ok' : 'fără drept de scriere']);
        $add('cache', 'Cache', false, function () {
            Cache::put('ops:health-probe', '1', 30);

            return [Cache::get('ops:health-probe') === '1', (string) config('cache.default')];
        });
        $add('assets', 'Asseturi compilate (Vite)', false, fn () => [
            is_file(public_path('build/manifest.json')) || is_file(public_path('hot')),
            is_file(public_path('build/manifest.json')) ? 'public/build/manifest.json prezent' : 'lipsește public/build/manifest.json',
        ]);
        $add('disk', 'Spațiu pe disc', false, function () {
            $free = @disk_free_space(storage_path());
            if ($free === false) {
                return [true, 'necunoscut (funcție dezactivată de găzduire)'];
            }
            $mb = (int) floor($free / 1048576);

            return [$mb >= (int) config('ops.health.min_free_disk_mb', 200), "{$mb} MB liberi"];
        });
        $add('cron', 'Cron (scheduler)', false, function () {
            $last = self::lastCronRun();
            if (! $last) {
                return [false, 'nicio rulare înregistrată — verifică linia de cron din cPanel'];
            }
            $min = (int) floor((time() - $last) / 60);

            return [$min <= (int) config('ops.cron.stale_after_minutes', 10), "ultima rulare acum {$min} min"];
        });
        $add('queue', 'Coadă / mesaje de trimis', false, function () {
            $parts = [];
            $ok = true;
            if (Schema::hasTable('jobs')) {
                $parts[] = DB::table('jobs')->count().' joburi în așteptare';
            }
            if (Schema::hasTable('failed_jobs')) {
                $failed = DB::table('failed_jobs')->count();
                $parts[] = $failed.' joburi eșuate';
            }
            if (Schema::hasTable('outbox_messages') && Schema::hasColumn('outbox_messages', 'status')) {
                $dead = DB::table('outbox_messages')->where('status', 'dead')->count();
                $pending = DB::table('outbox_messages')->whereIn('status', ['pending', 'failed'])->count();
                $parts[] = "{$pending} e-mailuri în așteptare, {$dead} netrimise definitiv";
                $ok = $dead === 0;
            }

            return [$ok, implode('; ', $parts) ?: 'fără tabele de coadă'];
        });
        $add('debug', 'Mod depanare oprit', false, fn () => [
            ! (config('app.debug') && app()->environment('production')),
            config('app.debug') ? 'APP_DEBUG=true'.(app()->environment('production') ? ' — OPREȘTE-L în producție' : ' (mediu non-producție)') : 'oprit',
        ]);
        $add('https', 'HTTPS', false, fn () => [
            ! app()->environment('production') || str_starts_with((string) config('app.url'), 'https://'),
            (string) config('app.url'),
        ]);
        $add('install_lock', 'Installer blocat', false, fn () => [
            is_file((string) config('ops.install.lock_file')) || ! app()->environment('production'),
            is_file((string) config('ops.install.lock_file')) ? 'blocat' : 'storage/installed.lock lipsește',
        ]);
        $add('trust_key', 'Cheie publică pentru actualizări', false, function () {
            $raw = base64_decode(trim((string) @file_get_contents((string) config('ops.update.public_key_file'))), true);

            return [$raw !== false && strlen($raw) === 32, $raw !== false && strlen($raw) === 32 ? 'amprentă '.substr(hash('sha256', $raw), 0, 16) : 'lipsește'];
        });

        return $checks;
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

    /** @return list<string> */
    public static function requiredExtensions(): array
    {
        return ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'iconv', 'intl', 'json', 'mbstring', 'openssl', 'pdo', 'session', 'sodium', 'tokenizer', 'xml', 'zip', 'zlib', 'gd'];
    }

    public static function lastCronRun(): ?int
    {
        Settings::flush();
        $value = Settings::get((string) config('ops.cron.heartbeat_key', 'ops.cron.last_run'));

        return is_numeric($value) ? (int) $value : (is_string($value) && strtotime($value) ? strtotime($value) : null);
    }
}
