<?php

use App\Http\Controllers\Shop\AdminFileController;
use App\Http\Controllers\Shop\CampaignController;
use App\Http\Controllers\Shop\TrackController;
use Illuminate\Support\Facades\Route;

/*
 | Magazin — endpointuri fără limbă.
 |  - previzualizarea campaniei pentru admin (link semnat, noindex), înainte de activare;
 |  - fișiere private (dovezi de plată): numai utilizatori autentificați cu drept financiar/magazin;
 |  - evenimente de campanie (A/B) fără date personale.
 */
Route::get('shop/preview/tiny-house-22', [CampaignController::class, 'preview'])->middleware('signed')->name('shop.preview');
Route::get('shop/files/proofs/{proof}', [AdminFileController::class, 'proof'])->whereNumber('proof')->name('shop.files.proof');
Route::post('shop/track', [TrackController::class, 'store'])->middleware('throttle:60,1,shop-shop-track')->name('shop.track');
