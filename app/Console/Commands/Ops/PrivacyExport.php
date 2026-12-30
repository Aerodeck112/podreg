<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Privacy\PrivacyService;
use Illuminate\Console\Command;

class PrivacyExport extends Command
{
    protected $signature = 'privacy:export {contact : ID-ul contactului} {--json : afișează JSON în loc să scrie arhiva} {--no-files}';

    protected $description = 'Exportă toate datele personale ale unui contact (ZIP pe discul privat)';

    public function handle(PrivacyService $privacy): int
    {
        try {
            if ($this->option('json')) {
                $this->line(json_encode($privacy->collect((int) $this->argument('contact')), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

                return self::SUCCESS;
            }
            $file = $privacy->export((int) $this->argument('contact'), ! $this->option('no-files'));
            $this->info('Export creat: '.$file);
            $this->line('Fișierul stă în zona privată și se șterge automat după 7 zile. Transmite-l persoanei pe un canal sigur.');
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
