<?php

namespace App\Domain\Shop;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

final class Audit
{
    public static function log(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?int $userId = null): AuditLog
    {
        $req = app()->runningInConsole() ? null : request();

        return AuditLog::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $req?->ip(),
            'user_agent' => $req ? mb_substr((string) $req->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }
}
