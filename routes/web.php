<?php

use App\Http\Middleware\PublishedLocaleOnly;
use Illuminate\Support\Facades\Route;

/*
 | Structura rutelor (fiecare modul are fișierul lui — nu edita fișierele altui modul):
 |   routes/modules/*.php     rute fără prefix de limbă (API intern, CRM public links, ops, webhooks)
 |   routes/localized/*.php   rute publice, înregistrate o dată pentru fiecare limbă:
 |                            ro la rădăcină, /en, /fr, /bg — nume de rută "{locale}.nume"
 |                            (folosește helperul lroute('nume', [...], $locale)).
 | O limbă care nu e în `site.published_locales` nu servește nimic: PublishedLocaleOnly trimite 302 către echivalentul RO.
 | public.php se încarcă ULTIMUL: conține rezolvarea sluguri-lor moștenite de la rădăcină (ex. /tiny-house-23/).
 */
foreach (['api', 'crm', 'shop', 'chat', 'ops'] as $module) {
    if (is_file($f = __DIR__."/modules/{$module}.php")) {
        require $f;
    }
}

// prefixed locales first, so "/en/..." is never swallowed by the root (ro) catch-all
$locales = config('podreg.locales');
uasort($locales, fn ($a, $b) => strlen($b['prefix']) <=> strlen($a['prefix']));
foreach ($locales as $locale => $cfg) {
    Route::prefix($cfg['prefix'])->name($locale.'.')->middleware(['locale:'.$locale, PublishedLocaleOnly::class])->group(function () {
        foreach (['shop', 'chat', 'public'] as $module) {
            if (is_file($f = __DIR__."/localized/{$module}.php")) {
                require $f;
            }
        }
    });
}
