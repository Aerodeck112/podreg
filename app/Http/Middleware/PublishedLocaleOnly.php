<?php

namespace App\Http\Middleware;

use App\Domain\Seo\LocaleFallback;
use App\Domain\Seo\Urls;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Poarta de limbă a site-ului public: o limbă care nu este în `site.published_locales` nu servește nicio pagină.
 * GET/HEAD ⇒ 302 (temporar: limba se activează după revizia nativă) către echivalentul din limba implicită;
 * orice altceva (sau o cale necunoscută) ⇒ 404. Rulează înaintea tabelului de redirecționări: un singur salt.
 */
class PublishedLocaleOnly
{
    public function handle(Request $request, Closure $next)
    {
        $locale = app()->getLocale();
        if (in_array($locale, Urls::siteLocales(), true)) {
            return $next($request);
        }
        // tot ce urmează (inclusiv pagina 404) se redă în limba implicită: niciun text și niciun link în limba neactivată
        $default = (string) config('podreg.default_locale', 'ro');
        app()->setLocale($default);
        URL::defaults(['locale' => $default]);
        abort_unless(in_array($request->method(), ['GET', 'HEAD'], true), 404);

        $prefix = (string) config("podreg.locales.{$locale}.prefix", '');
        $path = trim($request->getPathInfo(), '/');
        if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
            $path = ltrim(substr($path, strlen($prefix)), '/');
        }
        $target = app(LocaleFallback::class)->target($path, $locale);
        abort_if($target === null, 404);

        return redirect()->away($request->getBaseUrl().$target, 302)
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
