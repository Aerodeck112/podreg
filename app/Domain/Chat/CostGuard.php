<?php

namespace App\Domain\Chat;

use App\Models\Chat\Conversation;
use App\Models\Chat\Usage;
use Illuminate\Support\Facades\Cache;

/** Limite de cost (zi / lună / conversație), contor de tokeni și întrerupător simplu pentru furnizorul extern. */
class CostGuard
{
    private const FAILS = 'chat.breaker.fails';

    private const OPEN = 'chat.breaker.open_until';

    /** null = furnizorul extern poate fi folosit; altfel motivul pentru care se răspunde local. */
    public function externalBlockedReason(Conversation $c): ?string
    {
        if (ChatSettings::get('provider', 'local') !== 'anthropic') {
            return 'provider_local';
        }
        if (blank(config('chat.anthropic.api_key'))) {
            return 'no_key';
        }
        if ($this->breakerOpen()) {
            return 'breaker_open';
        }
        if (($limit = ChatSettings::limitMicro('conversation_cost_usd')) > 0 && $c->cost_micro >= $limit) {
            return 'conversation_limit';
        }
        if (($limit = ChatSettings::limitMicro('daily_cost_usd')) > 0 && $this->spent(now()->toDateString(), now()->toDateString()) >= $limit) {
            return 'daily_limit';
        }
        if (($limit = ChatSettings::limitMicro('monthly_cost_usd')) > 0 && $this->spent(now()->startOfMonth()->toDateString(), now()->toDateString()) >= $limit) {
            return 'monthly_limit';
        }

        return null;
    }

    public function spent(string $from, string $to): int
    {
        return (int) Usage::whereDate('day', '>=', $from)->whereDate('day', '<=', $to)->sum('cost_micro');
    }

    /** Cost în milionimi de USD: tokeni × (USD la un milion de tokeni). */
    public function cost(string $model, int $in, int $out): int
    {
        $p = config('chat.anthropic.pricing.'.$model) ?? config('chat.anthropic.pricing.default', [4.0, 20.0]);

        return (int) round($in * (float) $p[0] + $out * (float) $p[1]);
    }

    public function record(string $provider, int $in, int $out, int $costMicro, bool $failed = false): void
    {
        $row = Usage::firstOrCreate(['day' => now()->toDateString(), 'provider' => $provider]);
        Usage::whereKey($row->id)->update([
            'requests' => $row->requests + 1, 'failures' => $row->failures + ($failed ? 1 : 0),
            'tokens_in' => $row->tokens_in + $in, 'tokens_out' => $row->tokens_out + $out, 'cost_micro' => $row->cost_micro + $costMicro,
        ]);
    }

    public function breakerOpen(): bool
    {
        return (int) Cache::get(self::OPEN, 0) > now()->getTimestamp();
    }

    public function failure(): void
    {
        $fails = (int) Cache::get(self::FAILS, 0) + 1;
        Cache::put(self::FAILS, $fails, 3600);
        if ($fails >= (int) config('chat.breaker.failures', 3)) {
            $seconds = (int) config('chat.breaker.open_seconds', 600);
            Cache::put(self::OPEN, now()->getTimestamp() + $seconds, $seconds);
            Cache::forget(self::FAILS);
        }
    }

    public function success(): void
    {
        Cache::forget(self::FAILS);
    }

    public function reset(): void
    {
        Cache::forget(self::FAILS);
        Cache::forget(self::OPEN);
    }
}
