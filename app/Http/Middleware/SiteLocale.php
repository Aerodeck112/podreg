<?php

namespace App\Http\Middleware;

use App\Domain\Seo\Urls;
use Closure;
use Illuminate\Http\Request;

/** Built-in pages (home, contact, configurator…) exist only in the locales whose translation is complete: otherwise 404, never the homepage. */
class SiteLocale
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(in_array(app()->getLocale(), Urls::siteLocales(), true), 404);

        return $next($request);
    }
}
