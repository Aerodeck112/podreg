<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Support\ImportJournal;

trait Concerns
{
    protected function journal(string $command): ImportJournal
    {
        $journal = app(ImportJournal::class);
        $journal->start($command, array_filter($this->options(), fn ($v) => $v !== null && $v !== false && $v !== []), (bool) ($this->hasOption('dry-run') && $this->option('dry-run')), function (string $level, string $line) {
            if ($this->output->isVerbose() || $level === 'error') {
                $level === 'error' ? $this->error($line) : $this->line("<comment>$line</comment>");
            }
        });

        return $journal;
    }

    protected function printStats(array $stats): void
    {
        $this->table(['Indicator', 'Valoare'], array_map(fn ($k, $v) => [$k, $v], array_keys($stats), $stats));
    }
}
