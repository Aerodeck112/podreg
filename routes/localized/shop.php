<?php

use App\Http\Controllers\Shop\CampaignController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\DeliveryController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Middleware\EnsureTrailingSlash;
use Illuminate\Support\Facades\Route;

/*
 | Magazin — pagini publice, înregistrate o dată pe limbă (nume „{locale}.shop.*”). Se încarcă ÎNAINTEA
 | rutei catch-all din public.php, deci /tiny-house-22/ are o singură adresă canonică pe limbă.
 | Paginile cu token (comandă, reluare) sunt private: noindex + acces numai cu tokenul.
 */
$trailing = class_exists(EnsureTrailingSlash::class) ? [EnsureTrailingSlash::class] : [];

Route::middleware($trailing)->name('shop.')->group(function () {
    Route::prefix('tiny-house-22')->group(function () {
        Route::get('/', [CampaignController::class, 'show'])->name('campaign');
        Route::get('pensiuni-comenzi-multiple', [CampaignController::class, 'b2b'])->name('b2b');
        Route::get('ghid-amplasare.pdf', [CampaignController::class, 'guide'])->name('guide');
        Route::post('informare', [CampaignController::class, 'inquiry'])->middleware('throttle:10,1,shop-inquiry')->name('inquiry');

        Route::get('livrare', [DeliveryController::class, 'show'])->name('delivery');
        Route::post('livrare', [DeliveryController::class, 'check'])->middleware('throttle:20,1,shop-delivery-check')->name('delivery.check');
        Route::post('livrare/cerere', [DeliveryController::class, 'request'])->middleware('throttle:10,1,shop-delivery-request')->name('delivery.request');
        Route::get('reluare/{token}', [DeliveryController::class, 'resume'])->middleware(['throttle:private-token', 'throttle:30,1,shop-resume'])->name('resume');
    });

    Route::get('cos', [CartController::class, 'show'])->name('cart');
    Route::post('cos/adauga', [CartController::class, 'add'])->middleware('throttle:30,1,shop-cart-add')->name('cart.add');
    Route::post('cos/goleste', [CartController::class, 'clear'])->name('cart.clear');

    Route::get('finalizare-comanda', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('finalizare-comanda', [CheckoutController::class, 'store'])->middleware('throttle:10,1,shop-checkout-store')->name('checkout.store');

    Route::get('comanda/{token}', [OrderController::class, 'show'])->middleware(['throttle:private-token', 'throttle:60,1,shop-order'])->name('order');
    Route::get('comanda/{token}/instructiuni-plata.pdf', [OrderController::class, 'pdf'])->middleware(['throttle:private-token', 'throttle:30,1,shop-order-pdf'])->name('order.pdf');
    Route::post('comanda/{token}/dovada', [OrderController::class, 'proof'])->middleware(['throttle:private-token', 'throttle:10,1,shop-order-proof'])->name('order.proof');
});
