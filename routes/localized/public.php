<?php

use App\Domain\Seo\Urls;
use App\Http\Controllers\Public\Api\LeadController;
use App\Http\Controllers\Public\PageController;
use App\Http\Middleware\EnsureTrailingSlash;
use App\Http\Middleware\LegacyRedirects;
use App\Http\Middleware\SiteLocale;
use Illuminate\Support\Facades\Route;

/*
 | Public pages, registered once per locale (ro at root, /en, /fr, /bg). Loaded LAST: ends with the catch-all that
 | resolves legacy WordPress paths (categories, models incl. root-level ones like /tiny-house-23/, CMS pages).
 | Trailing slash is canonical: /contact → 301 → /contact/. Redirect table is consulted first (single hop).
 */
$groupStack = Route::getGroupStack();
$locale = rtrim((string) (end($groupStack)['as'] ?? 'ro.'), '.');
$slug = fn (string $name) => Urls::SYSTEM[$name][$locale] ?? Urls::SYSTEM[$name]['ro'];

Route::middleware([LegacyRedirects::class, EnsureTrailingSlash::class])->group(function () use ($slug, $locale) {
    Route::middleware(SiteLocale::class)->group(function () use ($slug) {
        Route::get('/', [PageController::class, 'home'])->name('home');
        Route::get($slug('configurator'), [PageController::class, 'configurator'])->name('configurator');
        Route::get($slug('contact'), [PageController::class, 'contact'])->name('contact');
        Route::get($slug('projects'), [PageController::class, 'projects'])->name('projects');
        Route::get('compara', [PageController::class, 'compare'])->name('compare');
        // classic (no-JS) form POST: same handler as /api/leads, answers with redirect + flash
        Route::post('cerere', [LeadController::class, 'store'])->middleware('throttle:public-forms')->name('lead.submit');
    });
    // built-in content pages; a published CMS page with the same code takes over (also in other locales)
    Route::get($slug('process'), [PageController::class, 'process'])->name('process');
    Route::get($slug('services'), [PageController::class, 'services'])->name('services');
    Route::get($slug('about'), [PageController::class, 'about'])->name('about');

    if ($locale === 'ro') {
        Route::get('_styleguide', [PageController::class, 'styleguide'])->name('styleguide');
    }

    Route::get('{path}', [PageController::class, 'resolve'])->where('path', '.*')->name('catchall');
});
