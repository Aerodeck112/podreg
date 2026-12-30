<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Reports\Reconciler;
use App\Domain\Import\Reports\ReportWriter;
use Illuminate\Console\Command;

class ReportCommand extends Command
{
    protected $signature = 'podreg:import:report
        {--update-docs : Scrie rezumatul în docs/MIGRATION.md (între marcajele IMPORT-REPORT)}
        {--runs=10 : Câte rulări recente să listeze}';

    protected $description = 'Migrare: rezumatul reconcilierii + jurnalul rulărilor; opțional actualizează docs/MIGRATION.md';

    public function handle(Reconciler $reconciler): int
    {
        $s = $reconciler->run(true);
        $short = ReportWriter::markdown($s, $s['_anomalies'], $s['_url_rows'], true);
        $this->line(ReportWriter::markdown($s, $s['_anomalies'], [], false));
        $this->table(['#', 'Comandă', 'Dry', 'Stare', 'Început', 'Statistici'], ImportRun::latest('id')->limit((int) $this->option('runs'))->get()->map(fn ($r) => [$r->id, $r->command, $r->dry_run ? 'da' : 'nu', $r->status, (string) $r->started_at, mb_substr(json_encode($r->stats), 0, 90)])->all());
        if ($this->option('update-docs')) {
            $ok = ReportWriter::updateDocs($short);
            $ok ? $this->info('docs/MIGRATION.md actualizat.') : $this->error('docs/MIGRATION.md lipsește.');
        }

        return self::SUCCESS;
    }
}
