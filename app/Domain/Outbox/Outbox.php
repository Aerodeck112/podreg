<?php

namespace App\Domain\Outbox;

use App\Mail\OutboxMail;
use App\Models\OutboxMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Transactional outbox: rows are written in the same DB transaction as the business change,
 * and delivered later by `php artisan outbox:process` (cPanel cron → scheduler). No permanent worker.
 * Message type "a.b" renders view "mail.a.b" with ($message, $payload, ...resolved).
 */
class Outbox
{
    public function queue(string $type, string $recipient, array $payload, ?Model $related = null, string $locale = 'ro', ?string $idempotencyKey = null): OutboxMessage
    {
        $key = $idempotencyKey ?? (string) Str::uuid();
        if ($existing = OutboxMessage::where('idempotency_key', $key)->first()) {
            return $existing;
        }

        return OutboxMessage::create([
            'uuid' => (string) Str::uuid(),
            'type' => $type,
            'channel' => 'mail',
            'recipient' => $recipient,
            'locale' => $locale,
            'payload' => $payload,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'idempotency_key' => $key,
        ]);
    }

    /** Process due messages. Returns [sent, failed]. Safe to run concurrently (row claim by conditional update). */
    public function processDue(?int $limit = null): array
    {
        $limit ??= (int) config('podreg.outbox.batch', 20);
        $sent = $failed = 0;
        // release rows stuck in "sending" (crashed run) after 10 minutes
        OutboxMessage::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'next_attempt_at' => now()]);

        $ids = OutboxMessage::whereIn('status', ['pending', 'failed'])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            $claimed = DB::table('outbox_messages')->where('id', $id)->whereIn('status', ['pending', 'failed'])
                ->update(['status' => 'sending', 'updated_at' => now()]);
            if (! $claimed) {
                continue;
            }
            $this->deliver(OutboxMessage::find($id)) ? $sent++ : $failed++;
        }

        return [$sent, $failed];
    }

    public function deliver(OutboxMessage $m): bool
    {
        try {
            Mail::to($m->recipient)->locale($m->locale)->send(new OutboxMail($m));
            $m->forceFill(['status' => 'sent', 'sent_at' => now(), 'last_error' => null, 'attempts' => $m->attempts + 1, 'next_attempt_at' => null])->save();

            return true;
        } catch (Throwable $e) {
            $attempts = $m->attempts + 1;
            $max = (int) config('podreg.outbox.max_attempts', 6);
            $backoff = config('podreg.outbox.backoff_minutes', [1, 5, 15, 60]);
            $dead = $attempts >= $max;
            $m->forceFill([
                'status' => $dead ? 'dead' : 'failed',
                'attempts' => $attempts,
                'last_error' => mb_substr($e->getMessage(), 0, 2000),
                'next_attempt_at' => $dead ? null : now()->addMinutes($backoff[min($attempts - 1, count($backoff) - 1)]),
            ])->save();
            Log::warning('outbox.delivery_failed', ['id' => $m->id, 'type' => $m->type, 'attempts' => $attempts, 'dead' => $dead, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** Controlled manual resend from the "Netrimise" tab. */
    public function retry(OutboxMessage $m): void
    {
        if (in_array($m->status, ['failed', 'dead', 'cancelled'], true)) {
            $m->forceFill(['status' => 'pending', 'next_attempt_at' => now(), 'attempts' => 0])->save();
        }
    }

    public function undeliveredCount(): int
    {
        return OutboxMessage::whereIn('status', ['failed', 'dead'])->count();
    }
}
