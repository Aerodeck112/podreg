<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * 2FA obligatoriu pentru rolurile cu acces sensibil (superadmin, admin, financiar): fără 2FA configurat,
 * panoul redirecționează la pagina de configurare. Celelalte roluri pot activa 2FA opțional din profil.
 */
class EnsureMfaForSensitiveRoles
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();
        if (! $user) {
            return $next($request);
        }

        $role = is_object($user->role ?? null) ? $user->role->value : (string) ($user->role ?? '');
        if (! in_array($role, (array) config('ops.security.mfa_required_roles', []), true)) {
            return $next($request);
        }

        if (MultiFactorChallenge::make()->hasEnabledProviders($user)) {
            return $next($request);
        }

        return redirect()->guest(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
    }
}
