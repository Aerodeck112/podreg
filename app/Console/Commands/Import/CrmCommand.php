<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Crm\CrmImporter;
use App\Domain\Import\Crm\CrmSource;
use App\Domain\Import\Support\RawArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CrmCommand extends Command
{
    use Concerns;

    protected $signature = 'podreg:import:crm
        {--dump= : Calea către dump-ul SQL al CRM-ului v0.3.1 (parsat fără server MySQL)}
        {--connection= : Alternativ: numele unei conexiuni DB secundare din config/database.php (doar citire)}
        {--schema= : Fișier de schemă pentru dump-uri fără liste de coloane (implicit database/fixtures/legacy/schema-v031.sql)}
        {--storage= : Directorul storage/ al CRM-ului vechi (conține documents/) pentru copierea fișierelor}
        {--dry-run : Rulează integral și afișează reconcilierea, apoi anulează toate scrierile; nu copiază fișiere}';

    protected $description = 'Migrare: importă CRM-ul vechi v0.3.1 (users, leads, notes, tasks, offers + meta, items, sections, activities, settings, update_history, lead_documents) idempotent, cu raport de reconciliere';

    public function handle(): int
    {
        if (! $this->option('dump') && ! $this->option('connection')) {
            $this->error('Specifică --dump=fișier.sql sau --connection=nume.');

            return self::INVALID;
        }
        $journal = $this->journal('import:crm');
        $dry = (bool) $this->option('dry-run');
        try {
            $source = $this->option('dump') ? CrmSource::dump((string) $this->option('dump'), $this->option('schema')) : CrmSource::connection((string) $this->option('connection'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            $journal->finish('failed');

            return self::FAILURE;
        }
        DB::beginTransaction();
        try {
            $report = (new CrmImporter($journal))->run($source, $this->option('storage'), ! $dry);
        } catch (\Throwable $e) {
            DB::rollBack();
            $journal->error('crm_failed', null, $e->getMessage());
            $journal->finish('failed');
            $this->error('Import anulat integral (tranzacție): '.$e->getMessage());

            return self::FAILURE;
        }
        $dry ? DB::rollBack() : DB::commit();

        $rows = [];
        foreach ($report['tables'] as $t => $s) {
            $rows[] = [$t, $s['source'] ?? 0, $s['created'] ?? 0, $s['updated'] ?? 0, $s['unchanged'] ?? 0, $s['conflict_local_edit'] ?? 0, $s['orphan'] ?? 0, $s['secret_skipped'] ?? 0];
        }
        $this->table(['Tabel', 'Sursă', 'Create', 'Actualizate', 'Neschimbate', 'Conflicte', 'Orfani', 'Secrete sărite'], $rows);
        foreach ($report['reconciliation']['matches'] as $k => $ok) {
            $this->line(($ok ? '<info>OK</info>   ' : '<error>DIFERĂ</error> ').$k);
        }
        $this->line('Fișiere: '.json_encode($report['reconciliation']['documents']));
        foreach ($report['secrets_to_rotate'] as $s) {
            $this->warn('De rotit / reemis: '.$s);
        }
        $suffix = $dry ? '-dry-run' : '';
        RawArchive::writeJson("reports/crm-reconcile$suffix.json", $report);
        file_put_contents(RawArchive::root()."/reports/crm-reconcile$suffix.md", CrmImporter::markdown($report));
        $journal->finish();
        $this->line('Raport: '.RawArchive::root()."/reports/crm-reconcile$suffix.md");
        if ($dry) {
            $this->warn('DRY-RUN: nicio modificare salvată, niciun fișier copiat.');
        }

        return self::SUCCESS;
    }
}
