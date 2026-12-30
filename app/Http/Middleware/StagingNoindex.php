<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Outside production every response is marked non-indexable (in addition to robots.txt Disallow and real authentication on private areas). */
class StagingNoindex
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! app()->environment('production') && isset($response->headers)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
