<?php

namespace App\Console\Commands;

use App\Domain\Outbox\Outbox;
use Illuminate\Console\Command;

class OutboxProcess extends Command
{
    protected $signature = 'outbox:process {--limit= : Număr maxim de mesaje pe rulare}';

    protected $description = 'Trimite mesajele din outbox (e-mailuri tranzacționale) cu retry gradual.';

    public function handle(Outbox $outbox): int
    {
        [$sent, $failed] = $outbox->processDue($this->option('limit') ? (int) $this->option('limit') : null);
        $this->info("Trimise: {$sent}; eșuate: {$failed}; netrimise în total: ".$outbox->undeliveredCount());

        return self::SUCCESS;
    }
}
