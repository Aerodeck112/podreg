<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Privacy\PrivacyService;
use Illuminate\Console\Command;

class PrivacyErase extends Command
{
    protected $signature = 'privacy:erase {contact : ID-ul contactului} {--dry-run : arată ce s-ar întâmpla} {--force : fără confirmare}';

    protected $description = 'Șterge (anonimizează) datele personale ale unui contact, păstrând înregistrările financiare obligatorii';

    public function handle(PrivacyService $privacy): int
    {
        $id = (int) $this->argument('contact');
        try {
            $preview = $privacy->erase($id, true);
            $this->line("Contact #{$id}: {$preview['leads']} cereri. Păstrate din obligații legale: ".($preview['retained'] ? json_encode($preview['retained']) : 'nimic'));
            if ($this->option('dry-run')) {
                return self::SUCCESS;
            }
            if (! $this->option('force') && ! $this->confirm('Anonimizarea este ireversibilă. Continui?')) {
                return self::SUCCESS;
            }
            $report = $privacy->erase($id);
            $this->info('Anonimizat: '.json_encode($report['anonymized']).'; fișiere șterse: '.$report['files_deleted']);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
