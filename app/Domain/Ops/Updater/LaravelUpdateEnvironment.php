<?php

namespace App\Domain\Ops\Updater;

use App\Domain\Ops\Backup\BackupService;
use App\Domain\Ops\Backup\DatabaseDumper;
use App\Domain\Ops\Health\HealthChecker;
use App\Domain\Ops\Support\PhpCli;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

final class LaravelUpdateEnvironment implements UpdateEnvironment
{
    public function basePath(): string
    {
        return base_path();
    }

    public function publicPath(): string
    {
        return public_path();
    }

    public function currentVersion(): string
    {
        return trim((string) @file_get_contents(base_path('VERSION'))) ?: '0.0.0';
    }

    public function maintenance(bool $on): void
    {
        if ($on) {
            Artisan::call('down', ['--retry' => 60]);
        } else {
            Artisan::call('up');
            @unlink(storage_path('framework/down'));
            @unlink(storage_path('framework/maintenance.php'));
        }
    }

    public function backupDatabase(string $file): array
    {
        $dumper = new DatabaseDumper((array) config('ops.backup.exclude_tables', []));
        $info = $dumper->dump($file);
        $check = $dumper->verify($file);
        if ($check['rows'] !== $info['rows']) {
            throw new \RuntimeException('Backupul bazei de date nu a trecut verificarea.');
        }

        return ['file' => $file, 'rows' => $info['rows'], 'sha256' => $info['sha256'], 'tables' => $info['tables'], 'driver' => $info['driver']];
    }

    public function restoreDatabase(string $file): void
    {
        (new DatabaseDumper)->restore($file);
    }

    public function businessActivitySince(int $timestamp): array
    {
        return BackupService::businessActivitySince((new \DateTimeImmutable('@'.$timestamp))->setTimezone(new \DateTimeZone((string) config('app.timezone', 'UTC'))));
    }

    public function finalize(string $expectedVersion, ?string $simulateFailure = null): array
    {
        // 1) proces CLI nou (codul nou, fără clase vechi în memorie)
        $args = ['ops:update-finalize', '--expected='.$expectedVersion, '--json'];
        if ($simulateFailure && ! app()->environment('production')) {
            $args[] = '--simulate-failure='.$simulateFailure;
        }
        $cli = PhpCli::artisan(base_path(), $args, 600);
        if ($cli !== null) {
            $parsed = $this->parse($cli['output']);
            if ($parsed !== null) {
                return $parsed + ['mode' => 'proces CLI separat'];
            }

            return ['ok' => false, 'stage' => 'finalize', 'detail' => 'Procesul de finalizare a eșuat (cod '.$cli['code'].'): '.mb_substr(trim($cli['output']), -400), 'migrated' => true, 'mode' => 'proces CLI separat'];
        }

        // 2) cerere HTTP internă către aplicația proaspăt comutată (găzduiri fără proc_open)
        try {
            $token = bin2hex(random_bytes(24));
            file_put_contents(config('ops.update.workdir').'/finalize.token', hash('sha256', $token).'|'.(time() + 600));
            $response = Http::timeout(300)->asForm()->post(rtrim((string) config('app.url'), '/').'/ops/update/finalize', [
                'token' => $token, 'expected' => $expectedVersion, 'simulate' => $simulateFailure,
            ]);
            $parsed = $response->successful() ? $this->parse($response->body()) : null;
            if ($parsed !== null) {
                return $parsed + ['mode' => 'cerere HTTP internă'];
            }
        } catch (\Throwable) {
            // continuăm cu varianta în-proces
        } finally {
            @unlink(config('ops.update.workdir').'/finalize.token');
        }

        // 3) în același proces (ultima variantă)
        return (new UpdateFinalizer)->run($expectedVersion, $simulateFailure) + ['mode' => 'în același proces'];
    }

    public function healthAfterRollback(string $expectedVersion): array
    {
        try {
            $checks = (new HealthChecker)->run($expectedVersion);
            // după revenire cu baza păstrată pot exista migrări „în plus” în DB; nu e motiv de blocare
            $failed = array_filter($checks, fn ($c) => $c['critical'] && ! $c['ok'] && $c['key'] !== 'migrations');

            return ['ok' => $failed === [], 'detail' => $failed === [] ? 'Verificările de bază trec pe versiunea '.$expectedVersion.'.' : implode('; ', array_map(fn ($c) => $c['label'].': '.$c['detail'], $failed))];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    public function clearCaches(): void
    {
        UpdateFinalizer::clearCompiled();
    }

    /** @return array{ok: bool, stage: string, detail: string, migrated: bool}|null */
    private function parse(string $output): ?array
    {
        if (preg_match('/\{"ok":.*\}\s*$/s', trim($output), $m)) {
            $data = json_decode(trim($m[0]), true);
            if (is_array($data) && isset($data['ok'], $data['stage'])) {
                return ['ok' => (bool) $data['ok'], 'stage' => (string) $data['stage'], 'detail' => (string) ($data['detail'] ?? ''), 'migrated' => (bool) ($data['migrated'] ?? false)];
            }
        }

        return null;
    }
}
