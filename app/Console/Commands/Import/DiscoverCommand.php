<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Wp\Discoverer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DiscoverCommand extends Command
{
    use Concerns;

    protected $signature = 'podreg:import:discover
        {--limit=400 : Număr maxim de pagini HTML preluate în această rulare (reluare: rulează din nou)}
        {--no-crawl : Doar CSV + mandat + robots + sitemap + REST, fără preluarea paginilor}
        {--no-rest : Nu interoga REST-ul public WordPress}
        {--dry-run : Rulează, afișează rezultatul și anulează scrierile în baza de date}';

    protected $description = 'Migrare: descoperă URL-urile site-ului vechi (CSV, meniuri, subsol, sitemap, robots, REST public, linkuri interne, /en/) în import_sources';

    public function handle(PoliteClient $http): int
    {
        $journal = $this->journal('import:discover');
        $dry = (bool) $this->option('dry-run');
        if ($dry) {
            DB::beginTransaction();
        }
        $discoverer = new Discoverer($http, $journal);
        $facts = $discoverer->run(['crawl' => ! $this->option('no-crawl'), 'rest' => ! $this->option('no-rest'), 'limit' => (int) $this->option('limit')]);

        $this->info('Domeniu canonic (din răspunsuri reale): '.($facts['canonical_origin'] ?? '?'));
        foreach ($facts['domain_probe'] ?? [] as $variant => $p) {
            $this->line("  $variant → ".json_encode($p, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        $this->table(['Tip', 'Limbă', 'Stare', 'Nr.'], ImportSource::query()->selectRaw('type, locale, state, count(*) as n')->groupBy('type', 'locale', 'state')->orderBy('type')->get()->map(fn ($r) => [$r->type, $r->locale, $r->state, $r->n])->all());
        $stats = $journal->finish();
        $this->printStats($stats + ['cereri_http' => $http->requests, 'pagini_rămase_de_preluat' => $facts['crawl_remaining'] ?? 0]);
        if ($dry) {
            DB::rollBack();
            $this->warn('DRY-RUN: nicio modificare salvată în baza de date (arhiva brută rămâne pe disc).');
        }
        $this->line('Jurnal: '.$journal->logFile());

        return self::SUCCESS;
    }
}
