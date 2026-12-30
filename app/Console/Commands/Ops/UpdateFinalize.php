<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Updater\UpdateFinalizer;
use Illuminate\Console\Command;

class UpdateFinalize extends Command
{
    protected $signature = 'ops:update-finalize {--expected=} {--json} {--simulate-failure=}';

    protected $description = '[intern] Pașii de după comutarea fișierelor la o actualizare: cache, migrări, verificări';

    protected $hidden = true;

    public function handle(): int
    {
        $result = (new UpdateFinalizer)->run((string) $this->option('expected'), $this->option('simulate-failure') ?: null);
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE));

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
