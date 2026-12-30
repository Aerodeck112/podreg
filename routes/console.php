<?php

use Illuminate\Support\Facades\Schedule;

/*
 | cPanel cron (o singură linie, în fiecare minut):
 |   * * * * * /usr/local/bin/php /home/USER/podreg-app/artisan schedule:run >> /dev/null 2>&1
 | Fiecare job e scurt, cu lock (withoutOverlapping) — fără worker permanent.
 | Modulele își adaugă joburile proprii în routes/schedule/*.php (încărcate mai jos).
 */
Schedule::command('outbox:process')->everyMinute()->withoutOverlapping(5);

foreach (glob(__DIR__.'/schedule/*.php') ?: [] as $file) {
    require $file;
}
