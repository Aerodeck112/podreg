<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Backup\BackupService;
use App\Domain\Ops\Security\Audit;
use App\Support\Settings;
use Illuminate\Console\Command;

class Backup extends Command
{
    protected $signature = 'ops:backup {--no-storage : doar baza de date} {--keep= : câte backupuri se păstrează} {--reason=manual}';

    protected $description = 'Backup verificat: bază de date (prin PDO) + fișierele din storage, cu rotație';

    public function handle(BackupService $backups): int
    {
        try {
            $meta = $backups->create(! $this->option('no-storage'), (string) $this->option('reason'));
            $removed = $backups->rotate($this->option('keep') !== null ? (int) $this->option('keep') : null);
        } catch (\Throwable $e) {
            Settings::set('ops.backup.last_error', ['at' => now()->toIso8601String(), 'message' => mb_substr($e->getMessage(), 0, 500)], 'ops');
            Audit::log('backup.failed', null, null, ['message' => mb_substr($e->getMessage(), 0, 300)]);
            $this->error('Backup eșuat: '.$e->getMessage());

            return self::FAILURE;
        }
        Settings::set('ops.backup.last_ok', ['at' => now()->toIso8601String(), 'id' => $meta['id']], 'ops');
        Audit::log('backup.created', null, null, ['id' => $meta['id'], 'reason' => $meta['reason'], 'rows' => $meta['db']['rows']]);

        $this->info("Backup {$meta['id']} creat și verificat.");
        $this->line("  Bază de date: {$meta['db']['tables']} tabele, {$meta['db']['rows']} rânduri, {$meta['db']['bytes']} octeți, sha256 {$meta['db']['sha256']}");
        if ($meta['storage']) {
            $this->line("  Fișiere: {$meta['storage']['files']} fișiere, {$meta['storage']['bytes']} octeți");
        }
        $this->line("  Rotație: {$removed} backupuri vechi șterse.");

        return self::SUCCESS;
    }
}
