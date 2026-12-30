<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Reports\Reconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ReconcileCommand extends Command
{
    use Concerns;

    protected $signature = 'podreg:import:reconcile
        {--verify-base= : Verifică și noul URL pe aplicația locală (ex. http://127.0.0.1:8010); doar GET}
        {--dry-run : Calculează și afișează, fără a scrie fișierele de raport}
        {--strict : Cod de ieșire 1 dacă există surse nerezolvate}';

    protected $description = 'Migrare: reconciliază URL vechi → entitate → URL nou, media lipsă, diferențe de text/preț, linkuri rupte, formulare, anomalii (CSV + Markdown în storage/app/import/reports)';

    public function handle(Reconciler $reconciler): int
    {
        $verify = null;
        if ($base = $this->option('verify-base')) {
            $verify = function (string $path) use ($base) {
                try {
                    return Http::withOptions(['allow_redirects' => false])->timeout(10)->get(rtrim($base, '/').$path)->status();
                } catch (\Throwable) {
                    return 0;
                }
            };
        }
        $s = $reconciler->run(! $this->option('dry-run'), $verify);
        $this->info('Pagini: '.$s['pages_total'].' | din CSV importate: '.$s['csv_imported'].'/'.$s['csv_total'].' | excepții: '.count($s['exceptions']).' | NEREZOLVATE: '.count($s['unresolved']));
        $this->table(['Media', 'Nr.'], array_map(fn ($k, $v) => [$k, $v], array_keys($s['media_counts']), $s['media_counts']));
        $this->table(['Anomalie', 'Nr.'], array_map(fn ($k, $v) => [$k, $v], array_keys($s['anomaly_counts']), $s['anomaly_counts']));
        foreach ($s['unresolved'] as $u) {
            $this->warn('NEREZOLVAT: '.$u['url'].' — '.$u['reason']);
        }
        if (! $this->option('dry-run')) {
            $this->line('Rapoarte: '.config('import.storage_root').'/reports/{url-map,media,anomalies,price-diff,broken-links,forms,text-diff}.csv + reconcile.md');
        }

        return $this->option('strict') && $s['unresolved'] ? self::FAILURE : self::SUCCESS;
    }
}
