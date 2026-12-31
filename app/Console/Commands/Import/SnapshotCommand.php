<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Snapshot\SiteSnapshot;
use Illuminate\Console\Command;

class SnapshotCommand extends Command
{
    protected $signature = 'podreg:import:snapshot {--dir= : Directorul de ieșire (implicit database/fixtures/import/site-snapshot)}';

    protected $description = 'Exportă rezultatul importului de pe site-ul vechi într-un snapshot JSON (fără fișiere media, fără date din CRM).';

    public function handle(SiteSnapshot $snapshot): int
    {
        $dir = $this->option('dir') ?: SiteSnapshot::defaultDir();
        $counts = $snapshot->export($dir);
        $this->table(['Fișier', 'Rânduri'], array_map(fn ($k, $v) => [$k.'.json', $v], array_keys($counts), $counts));
        $this->info('Snapshot scris în '.$dir);

        return self::SUCCESS;
    }
}
