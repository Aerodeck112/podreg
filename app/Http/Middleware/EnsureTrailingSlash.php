<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Canonical trailing slash (as in WordPress): GET /contact → 301 /contact/. Applied to the public page routes only. */
class EnsureTrailingSlash
{
    public function handle(Request $request, Closure $next)
    {
        $path = $request->getPathInfo();
        if (in_array($request->method(), ['GET', 'HEAD'], true) && $path !== '/' && ! str_ends_with($path, '/')
            && ! str_contains(basename($path), '.')) {
            $qs = $request->getQueryString();
            if ($request->hasSession()) {
                $request->session()->reflash(); // QA: altfel erorile de validare flash-uite se pierd pe redirectul intermediar (ex. dovada respinsă)
            }

            return redirect()->away($request->getBaseUrl().$path.'/'.($qs ? '?'.$qs : ''), 301); // away(): keeps the trailing slash
        }

        return $next($request);
    }
}
