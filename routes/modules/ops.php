<?php

use App\Http\Controllers\Ops\BackupDownloadController;
use App\Http\Controllers\Ops\HealthController;
use App\Http\Controllers\Ops\UpdateFinalizeController;
use App\Http\Controllers\Ops\WebCronController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/*
 | Operare (fără prefix de limbă). Vezi docs/SECURITATE.md și docs/UPDATE-ROLLBACK.md.
 */
Route::get('ops/health', HealthController::class)->middleware('throttle:ops-health')->name('ops.health');

// Alternativă la cron (dezactivată implicit).
Route::get('ops/web-cron/{token}', WebCronController::class)
    ->where('token', '[A-Za-z0-9_-]{32,128}')
    ->middleware('throttle:web-cron')
    ->name('ops.web-cron');

// Apel intern al actualizatorului (token de unică folosință; exceptat de la modul mentenanță).
Route::post('ops/update/finalize', UpdateFinalizeController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:10,1')
    ->name('ops.update.finalize');

Route::get('ops/backups/{id}/{file}', BackupDownloadController::class)
    ->where(['id' => '\d{8}-\d{6}-[a-f0-9]{6}', 'file' => '[a-z.]+'])
    ->middleware('throttle:20,1')
    ->name('ops.backups.download');

// Fișierele publice din storage pe găzduiri fără symlink: middleware-ul global App\Http\Middleware\ServePublicStorage.
