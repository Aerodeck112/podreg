<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Health\HealthChecker;
use Illuminate\Console\Command;

class Health extends Command
{
    protected $signature = 'ops:health {--json}';

    protected $description = 'Verificări de sănătate ale aplicației';

    public function handle(HealthChecker $checker): int
    {
        $checks = $checker->run();
        $ok = HealthChecker::passes($checks);
        if ($this->option('json')) {
            $this->line(json_encode(['ok' => $ok, 'checks' => $checks], JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['', 'Verificare', 'Detalii'], array_map(fn ($c) => [$c['ok'] ? 'OK' : ($c['critical'] ? 'EROARE' : 'atenție'), $c['label'], $c['detail']], $checks));
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
