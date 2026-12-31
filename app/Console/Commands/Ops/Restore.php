<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Backup\BackupService;
use App\Domain\Ops\Backup\DatabaseDumper;
use App\Domain\Ops\Security\Audit;
use Illuminate\Console\Command;

class Restore extends Command
{
    protected $signature = 'ops:restore {backup? : ID-ul backupului sau calea către db.jsonl.gz (implicit: cel mai nou)}
        {--verify : test de restaurare într-o bază TEMPORARĂ (nu atinge baza reală)}
        {--verify-database= : (MySQL) bază goală existentă folosită pentru testul de restaurare}
        {--force : restaurează efectiv peste baza curentă}
        {--ignore-recent-activity : restaurează chiar dacă există încasări/comenzi/cereri mai noi decât backupul}';

    protected $description = 'Verifică prin restaurare de probă sau restaurează baza de date dintr-un backup';

    public function handle(BackupService $backups): int
    {
        $arg = $this->argument('backup');
        $file = null;
        if ($arg && is_file($arg)) {
            $file = $arg;
        } else {
            $meta = $arg ? $backups->find((string) $arg) : ($backups->list()[0] ?? null);
            $file = $meta ? $meta['path'].'/db.jsonl.gz' : null;
        }
        if (! $file || ! is_file($file)) {
            $this->error('Nu găsesc backupul cerut.');

            return self::FAILURE;
        }

        try {
            $info = (new DatabaseDumper)->verify($file);
            $this->line("Backup din {$info['created_at']} (versiune {$info['app_version']}, {$info['driver']}): ".count($info['tables'])." tabele, {$info['rows']} rânduri — integritate OK.");

            if ($this->option('verify')) {
                $r = $backups->verifyByRestore($file, $this->option('verify-database') ?: null);
                if (! empty($r['note'])) {
                    $this->warn("Integritate verificată ({$r['tables']} tabele, {$r['rows']} rânduri), dar restaurarea de probă NU a fost făcută.");
                    $this->warn($r['note']);

                    return self::SUCCESS;
                }
                $this->info("Test de restaurare reușit: {$r['mode']} — {$r['tables']} tabele, {$r['rows']} rânduri.");

                return self::SUCCESS;
            }

            if (! $this->option('force')) {
                $this->warn('Nimic restaurat. Folosește --verify pentru un test sau --force pentru restaurarea efectivă.');

                return self::SUCCESS;
            }

            $activity = BackupService::businessActivitySince(new \DateTimeImmutable($info['created_at']));
            if ($activity !== [] && ! $this->option('ignore-recent-activity')) {
                $this->error('REFUZ: există activitate comercială mai nouă decât backupul ('.json_encode($activity).'). Restaurarea ar șterge încasări, comenzi sau cereri.');
                $this->line('Dacă ești sigur, adaugă --ignore-recent-activity (după ce exporți datele noi).');

                return self::FAILURE;
            }

            $r = (new DatabaseDumper)->restore($file);
            Audit::log('backup.restored', null, null, ['file' => basename(dirname($file)), 'rows' => $r['rows']]);
            $this->info("Bază de date restaurată: {$r['tables']} tabele, {$r['rows']} rânduri.");
        } catch (\Throwable $e) {
            $this->error('Eșec: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
