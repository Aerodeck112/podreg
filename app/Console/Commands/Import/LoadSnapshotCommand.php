<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Snapshot\SiteSnapshot;
use Database\Seeders\CompanySeeder;
use Database\Seeders\LegalPagesSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LoadSnapshotCommand extends Command
{
    protected $signature = 'podreg:import:load-snapshot
        {--dir= : Directorul snapshotului (implicit database/fixtures/import/site-snapshot)}
        {--as-draft : Încarcă totul ca draft, indiferent de starea de publicare din snapshot}
        {--legal : După încărcare, pune la loc termenii și politicile scrise în proiect (în locul textelor legale importate)}
        {--dry-run : Rulează și afișează rezultatul, apoi anulează toate scrierile}';

    protected $description = 'Încarcă într-o bază nouă conținutul importat de pe site-ul vechi, din snapshotul JSON comis (fără re-crawl). Idempotent.';

    public function handle(SiteSnapshot $snapshot): int
    {
        $dir = $this->option('dir') ?: SiteSnapshot::defaultDir();
        DB::beginTransaction();
        try {
            $stats = $snapshot->load($dir, (bool) $this->option('as-draft'));
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Încărcare anulată integral: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Indicator', 'Valoare'], array_map(fn ($k, $v) => [$k, $v], array_keys($stats), $stats));
        $missing = DB::table('media')->where('source_key', 'like', 'wpmedia:%')->where('disk', 'public')->pluck('path')->filter(fn ($p) => ! Storage::disk('public')->exists($p))->count();
        if ($missing > 0) {
            $this->warn("$missing fișiere media lipsesc de pe discul public (snapshotul conține doar referințele: source_url + path). Copiază storage/app/public/media/import din mediul de import sau rulează podreg:import:run.");
        }
        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY-RUN: nicio modificare salvată.');
        } else {
            DB::commit();
        }

        // Politicile și termenii scriși în proiect înlocuiesc textele legale venite din import (nu ating paginile editate de un om).
        if ($this->option('legal') && ! $this->option('dry-run')) {
            $this->callSilent('db:seed', ['--class' => CompanySeeder::class, '--force' => true]); // scrie doar chei goale
            $this->callSilent('db:seed', ['--class' => LegalPagesSeeder::class, '--force' => true]);
        }

        return self::SUCCESS;
    }
}
