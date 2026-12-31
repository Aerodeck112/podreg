<?php

namespace App\Domain\Ops\Security;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Cine are voie la zonele de operare. Drepturile vin din harta de abilități a rolurilor (`App\Enums\Role`), enumerate
 * explicit, fără wildcard (privilegii minime):
 *   ops.update          superadmin, admin      (+ reautentificare + 2FA)
 *   ops.backup          superadmin, admin
 *   ops.backup_download superadmin             (+ reautentificare)
 *   ops.audit, ops.system  superadmin, admin
 */
final class OpsAccess
{
    public const AREAS = ['update', 'backup', 'backup_download', 'audit', 'system'];

    public static function can(string $area, ?User $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user instanceof User || ! $user->is_active || ! in_array($area, self::AREAS, true)) {
            return false;
        }

        return (bool) $user->role?->can('ops.'.$area);
    }

    public static function hasTwoFactor(?User $user = null): bool
    {
        $user ??= Auth::user();

        return $user instanceof User && $user->hasTwoFactor() && filled($user->two_factor_secret);
    }
}
