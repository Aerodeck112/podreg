<?php

use App\Http\Controllers\Cms\PreviewController;
use Illuminate\Support\Facades\Route;

/*
 | CMS module routes (no locale prefix). Loaded by App\Providers\CmsServiceProvider.
 | Preview: temporary SIGNED url, generated only for logged-in users with `cms.view`; renders the entity
 | in draft state, always with noindex. Path sits outside the public catch-all on purpose.
 */
if (! Route::has('cms.preview')) {
    Route::get('_cms/previzualizare/{type}/{id}/{locale}', [PreviewController::class, 'show'])
        ->whereIn('type', ['model', 'pagina', 'categorie'])
        ->whereNumber('id')
        ->middleware(['signed', 'throttle:120,1'])
        ->name('cms.preview');
}
