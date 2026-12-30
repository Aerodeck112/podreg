<?php

namespace App\Http\Middleware;

use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\Reauth;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** Deconectare după inactivitate (config ops.security.idle_timeout_minutes; setare `security.idle_timeout_minutes`). */
class SessionIdleTimeout
{
    public const KEY = 'ops.last_activity_at';

    public function handle(Request $request, Closure $next): mixed
    {
        $guard = Filament::auth();
        if (! $guard->check()) {
            return $next($request);
        }

        $minutes = (int) (setting('security.idle_timeout_minutes') ?: config('ops.security.idle_timeout_minutes', 30));
        $last = (int) $request->session()->get(self::KEY, 0);

        if ($minutes > 0 && $last > 0 && (time() - $last) > $minutes * 60) {
            Audit::log('auth.idle_logout', null, null, ['idle_seconds' => time() - $last]);
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Reauth::forget();

            if ($request->expectsJson() || $request->headers->has('X-Livewire')) {
                abort(419, __('Sesiunea a expirat din cauza inactivității.'));
            }

            return redirect()->to(Filament::getLoginUrl());
        }

        $request->session()->put(self::KEY, time());

        return $next($request);
    }
}
