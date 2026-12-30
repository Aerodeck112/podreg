<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * În producție aplicația nu servește nimic până când instalarea nu este încheiată (storage/installed.lock).
 * Astfel un pachet dezarhivat, dar neinstalat, nu expune panoul sau formulare fără administrator.
 */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('ops.install.enforce') && ! is_file((string) config('ops.install.lock_file')) && ! $request->is('up')) {
            return response(
                '<!doctype html><html lang="ro"><meta charset="utf-8"><meta name="robots" content="noindex"><title>Instalare necesară</title>'
                .'<body style="font-family:system-ui;max-width:40rem;margin:4rem auto;padding:0 1rem"><h1>Aplicația nu este încă instalată</h1>'
                .'<p>Administratorul trebuie să finalizeze instalarea (vezi <code>docs/INSTALARE-CPANEL.md</code>).</p></body></html>',
                503,
                ['Retry-After' => '600', 'Cache-Control' => 'no-store'],
            );
        }

        return $next($request);
    }
}
