<?php

use App\Http\Controllers\Public\Api\LeadController;
use App\Http\Controllers\Public\Api\QuoteController;
use App\Http\Controllers\Public\SeoController;
use Illuminate\Support\Facades\Route;

/*
 | Public JSON endpoints (web group: session + CSRF) and technical SEO files.
 |   POST /api/quote  ids → PricingService → QuoteResult::toPublicArray()  (nothing stored)
 |   POST /api/leads  validated → LeadSubmission → LeadIntake::submit      (idempotent, quote snapshot recorded here)
 */
Route::post('api/quote', [QuoteController::class, 'store'])->middleware('throttle:api-quote')->name('api.quote');
Route::post('api/leads', [LeadController::class, 'store'])->middleware('throttle:public-forms')->name('api.leads');

Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SeoController::class, 'index'])->name('sitemap');
Route::get('sitemap-{locale}.xml', [SeoController::class, 'locale'])->where('locale', '[a-z]{2}')->name('sitemap.locale');
