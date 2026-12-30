<?php

namespace App\Domain\Ops\Security;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Cine are voie la zonele de operare. Roluri explicite (privilegii minime), independent de harta generală de abilități:
 *   update          superadmin, admin      (+ reautentificare + 2FA)
 *   backup          superadmin, admin
 *   backup_download superadmin             (+ reautentificare)
 *   audit, system   superadmin, admin
 */
final class OpsAccess
{
    private const MAP = [
        'update' => ['superadmin', 'admin'],
        'backup' => ['superadmin', 'admin'],
        'backup_download' => ['superadmin'],
        'audit' => ['superadmin', 'admin'],
        'system' => ['superadmin', 'admin'],
    ];

    public static function can(string $area, ?User $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user instanceof User || ! $user->is_active) {
            return false;
        }
        $role = $user->role?->value;

        return in_array($role, self::MAP[$area] ?? [], true);
    }

    public static function hasTwoFactor(?User $user = null): bool
    {
        $user ??= Auth::user();

        return $user instanceof User && $user->hasTwoFactor() && filled($user->two_factor_secret);
    }
}
