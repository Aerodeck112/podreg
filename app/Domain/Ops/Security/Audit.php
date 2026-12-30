<?php

namespace App\Domain\Ops\Security;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Jurnal de audit pentru autentificări și acțiuni sensibile.
 * Folosire (orice modul): Audit::log('bank_account.updated', $model, $before, $after);
 * Nu aruncă niciodată excepții: un audit eșuat nu are voie să blocheze operația, dar se notează în log.
 */
final class Audit
{
    /** Chei care nu au ce căuta într-un jurnal, indiferent cine le trimite. */
    private const REDACT = ['password', 'password_confirmation', 'current_password', 'token', 'secret', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'iban_full', 'api_key'];

    public static function log(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?int $userId = null): ?AuditLog
    {
        try {
            $request = app()->bound('request') ? request() : null;

            return AuditLog::create([
                'user_id' => $userId ?? Auth::id(),
                'action' => mb_substr($action, 0, 120),
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'before' => $before === null ? null : self::redact($before),
                'after' => $after === null ? null : self::redact($after),
                'ip' => app()->runningInConsole() ? null : $request?->ip(),
                'user_agent' => app()->runningInConsole() ? 'cli' : mb_substr((string) $request?->userAgent(), 0, 255),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Audit log nereușit: '.$action.' — '.$e->getMessage());

            return null;
        }
    }

    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACT, true)) {
                $data[$key] = '[ascuns]';
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }
}
