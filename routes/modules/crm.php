<?php

use App\Domain\Offers\OfferImmutability;
use App\Http\Controllers\Crm\CrmFileController;
use App\Http\Controllers\Crm\LegacyApiController;
use App\Http\Controllers\Crm\OfferPublicController;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/*
 | Modul CRM & Ofertare — rute fără prefix de limbă.
 |   /oferta/{token}            pagina privată a ofertei (token aleator; în DB doar SHA-256), noindex, throttle
 |   /admin/crm/...             descărcări private (documente lead, PDF/DOCX/XLSX ofertă, contracte, export CSV) — doar autentificat
 |   /api/leads.php, ping.php   adaptor compatibil cu pluginurile WordPress vechi (activ doar cu PODREG_LEGACY_API_ENABLED)
 */

// Versiunile trimise sunt imuabile la nivel de model (vezi OfferImmutability). Lead-ul de proiect poate muta apelul în AppServiceProvider::boot().
OfferImmutability::register();

Route::middleware('web')->group(function () {
    Route::prefix('oferta')->name('crm.offer.')->group(function () {
        Route::get('{token}', [OfferPublicController::class, 'show'])->middleware('throttle:30,1,offer-view')->name('public');
        Route::get('{token}/pdf', [OfferPublicController::class, 'pdf'])->middleware('throttle:10,1,offer-pdf')->name('public.pdf');
        Route::post('{token}/raspuns', [OfferPublicController::class, 'respond'])->middleware('throttle:6,1,offer-respond')->name('public.respond');
    });

    Route::prefix('admin/crm')->name('crm.files.')->middleware(FilamentAuthenticate::class)->group(function () {
        Route::get('documente/{document}', [CrmFileController::class, 'leadDocument'])->name('document');
        Route::get('oferte/{offer}/previzualizare', [CrmFileController::class, 'offerPreview'])->name('offer.preview');
        Route::get('oferte/{offer}/{format}', [CrmFileController::class, 'offerFile'])->whereIn('format', ['pdf', 'docx', 'xlsx'])->name('offer');
        Route::get('contracte/{contract}/{which}', [CrmFileController::class, 'contractFile'])->whereIn('which', ['document', 'semnat'])->name('contract');
        Route::get('sabloane-contract/{template}', [CrmFileController::class, 'contractTemplate'])->name('contract-template');
        Route::get('export/cereri.csv', [CrmFileController::class, 'exportLeads'])->name('export.leads');
    });
});

if (config('podreg.legacy_api.enabled')) {
    Route::middleware(['web', 'throttle:60,1,legacy-api'])->withoutMiddleware([PreventRequestForgery::class])->group(function () {
        Route::any('api/leads.php', [LegacyApiController::class, 'leads'])->name('crm.legacy.leads');
        Route::any('api/ping.php', [LegacyApiController::class, 'ping'])->name('crm.legacy.ping');
    });
}
