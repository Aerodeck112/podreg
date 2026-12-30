<?php

namespace App\Console\Commands\Ops;

use App\Support\Settings;
use Illuminate\Console\Command;

class Heartbeat extends Command
{
    protected $signature = 'ops:heartbeat';

    protected $description = 'Notează că scheduler-ul (cron) a rulat — afișat în Admin → Stare sistem';

    public function handle(): int
    {
        Settings::set((string) config('ops.cron.heartbeat_key'), time(), 'ops');

        return self::SUCCESS;
    }
}
