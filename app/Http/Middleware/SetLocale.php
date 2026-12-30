<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** Locale comes ONLY from the URL (no IP / Accept-Language forced redirects). */
class SetLocale
{
    public function handle(Request $request, Closure $next, string $locale = 'ro')
    {
        if (! array_key_exists($locale, config('podreg.locales'))) {
            $locale = config('podreg.default_locale');
        }
        app()->setLocale($locale);
        URL::defaults(['locale' => $locale]);

        return $next($request);
    }
}
