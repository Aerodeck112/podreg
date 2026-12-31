<?php

namespace App\Http\Middleware;

use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;

/**
 * Redirects from the `redirects` table: one hop only (chains are resolved here, never sent to the browser),
 * 301 for moved content (302/307 when the row says so), 410 for content removed on purpose. Counts hits.
 */
class LegacyRedirects
{
    public function handle(Request $request, Closure $next)
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }
        // /index.php/contact/ ar servi aceeași pagină la a doua adresă (conținut duplicat, QA m14): o singură adresă, 301
        if (str_ends_with($request->getBaseUrl(), '/index.php') || preg_match('#^/index\.php(/|$)#', $request->getPathInfo())) {
            $clean = '/'.ltrim((string) preg_replace('#^/index\.php#', '', $request->getPathInfo()), '/');
            $prefix = (string) preg_replace('#/index\.php$#', '', $request->getBaseUrl());

            return redirect()->away($prefix.$clean.(($qs = $request->getQueryString()) ? '?'.$qs : ''), 301);
        }
        $path = $request->getPathInfo();
        try {
            $hit = $this->find($path);
        } catch (\Throwable) {
            return $next($request); // table not migrated yet
        }
        if (! $hit) {
            return $next($request);
        }
        Redirect::whereKey($hit->id)->increment('hits');

        $target = $hit;
        $seen = [$hit->id => true];
        for ($i = 0; $i < 5 && $target->status !== 410 && $target->to_path; $i++) {
            $nextHop = str_starts_with($target->to_path, '/') ? $this->find($target->to_path) : null;
            if (! $nextHop || isset($seen[$nextHop->id])) {
                break;
            }
            $seen[$nextHop->id] = true;
            $target = $nextHop;
        }
        if ((int) $target->status === 410 || ! $target->to_path) {
            abort(410);
        }
        $to = $target->to_path;
        if (str_starts_with($to, '/') && ! str_ends_with($to, '/') && ! str_contains(basename(strtok($to, '?#')), '.') && ! str_contains($to, '?') && ! str_contains($to, '#')) {
            $to .= '/';
        }
        if (rtrim(strtok($to, '?#'), '/') === rtrim($path, '/')) {
            return $next($request); // self-redirect guard
        }

        $status = in_array((int) $hit->status, [302, 307], true) ? (int) $hit->status : 301; // un rând temporar rămâne temporar (QA m15)
        if (($qs = $request->getQueryString()) && ! str_contains($to, '?') && ! str_contains($to, '#')) {
            $to .= '?'.$qs; // parametrii de campanie (utm_*) nu se pierd
        }

        return redirect()->away($to, $status); // away(): the URL generator would trim the trailing slash
    }

    private function find(string $path): ?Redirect
    {
        $bare = '/'.trim(strtok($path, '?#') ?: '', '/');
        $variants = array_values(array_unique([$bare, $bare.'/', ltrim($bare, '/'), ltrim($bare, '/').'/']));

        return Redirect::query()->where('is_active', true)->whereIn('from_path', array_filter($variants, fn ($v) => $v !== ''))->orderBy('id')->first();
    }
}
