<?php

use Illuminate\Support\Facades\Schedule;

/*
 | Joburi de operare (scurte, cu lock). Rulează din cron-ul cPanel prin `schedule:run`.
 */
Schedule::command('ops:heartbeat')->everyMinute();

Schedule::command('ops:backup --reason=scheduled')
    ->dailyAt((string) config('ops.backup.schedule_at', '02:40'))
    ->withoutOverlapping(60);

// Retenția datelor personale: OPRITĂ implicit până la validarea juridică (docs/SECURITATE.md).
Schedule::command('privacy:retention')
    ->dailyAt('03:20')
    ->withoutOverlapping(60)
    ->when(fn () => (bool) config('ops.privacy.retention_enabled') && (bool) setting('privacy.retention.enabled', false));
