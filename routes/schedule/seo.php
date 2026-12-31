<?php

use App\Domain\Google\SearchConsole;
use Illuminate\Support\Facades\Schedule;

// Raportul Search Console din panou; nu rulează cât timp contul Google nu este conectat.
Schedule::command('seo:search-console')->dailyAt('06:20')->withoutOverlapping(15)->when(fn () => SearchConsole::connected());
