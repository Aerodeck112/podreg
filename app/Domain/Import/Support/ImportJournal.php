<?php

namespace App\Domain\Import\Support;

use App\Domain\Import\Models\ImportLog;
use App\Domain\Import\Models\ImportRun;

/**
 * Jurnalul unei rulări: scrie în import_runs/import_logs și într-un fișier JSONL
 * (storage/app/import/logs/), astfel încât și rulările --dry-run (tranzacție anulată) lasă urme.
 */
class ImportJournal
{
    private ?ImportRun $run = null;

    /** @var array<string,int> */
    private array $stats = [];

    private ?string $file = null;

    /** @var null|callable(string,string):void */
    private $echo = null;

    public function start(string $command, array $options = [], bool $dryRun = false, ?callable $echo = null): static
    {
        $this->echo = $echo;
        $this->stats = [];
        $dir = rtrim(config('import.storage_root'), '/').'/logs';
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $this->file = $dir.'/'.now()->format('Ymd-His').'-'.str_replace(':', '-', $command).($dryRun ? '-dry' : '').'.jsonl';
        $this->run = ImportRun::create(['command' => $command, 'options' => $options, 'dry_run' => $dryRun, 'status' => 'running', 'started_at' => now()]);

        return $this;
    }

    public function log(string $level, string $event, ?string $sourceKey = null, ?string $message = null, array $context = []): void
    {
        if ($this->file) {
            @file_put_contents($this->file, json_encode(['t' => now()->toIso8601String(), 'level' => $level, 'event' => $event, 'key' => $sourceKey, 'msg' => $message, 'ctx' => $context], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND);
        }
        if ($this->run && ($level !== 'info' || in_array($event, ['created', 'updated', 'proposal', 'exception', 'redirect', 'conflict', 'orphan'], true))) {
            ImportLog::create(['import_run_id' => $this->run->id, 'level' => $level, 'source_key' => $sourceKey ? mb_substr($sourceKey, 0, 190) : null, 'event' => $event, 'message' => $message, 'context' => $context ?: null]);
        }
        if ($this->echo && $level !== 'info') {
            ($this->echo)($level, trim("[$event] ".($sourceKey ?? '').' '.($message ?? '')));
        }
    }

    public function info(string $event, ?string $key = null, ?string $message = null, array $context = []): void
    {
        $this->log('info', $event, $key, $message, $context);
    }

    public function warn(string $event, ?string $key = null, ?string $message = null, array $context = []): void
    {
        $this->log('warning', $event, $key, $message, $context);
    }

    public function error(string $event, ?string $key = null, ?string $message = null, array $context = []): void
    {
        $this->log('error', $event, $key, $message, $context);
    }

    public function count(string $stat, int $by = 1): void
    {
        $this->stats[$stat] = ($this->stats[$stat] ?? 0) + $by;
    }

    /** @return array<string,int> */
    public function stats(): array
    {
        ksort($this->stats);

        return $this->stats;
    }

    public function finish(string $status = 'done'): array
    {
        if ($this->run) {
            $this->run->update(['status' => $status, 'stats' => $this->stats(), 'finished_at' => now()]);
        }
        if ($this->file) {
            @file_put_contents($this->file, json_encode(['t' => now()->toIso8601String(), 'event' => 'finished', 'status' => $status, 'stats' => $this->stats()])."\n", FILE_APPEND);
        }

        return $this->stats();
    }

    public function logFile(): ?string
    {
        return $this->file;
    }
}
