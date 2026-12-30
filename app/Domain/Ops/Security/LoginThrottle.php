<?php

namespace App\Domain\Ops\Security;

use Illuminate\Support\Facades\Cache;

/**
 * Blocare progresivă la autentificare, pe perechea e-mail + IP și separat pe e-mail
 * (un atacator care schimbă IP-ul tot este încetinit; un IP zgomotos nu blochează alt cont).
 * Praguri: config('ops.security.login.lockout_steps').
 */
final class LoginThrottle
{
    public function __construct(private readonly ?array $steps = null) {}

    public function lockedForSeconds(string $email, ?string $ip): int
    {
        $max = 0;
        foreach ($this->keys($email, $ip) as $key) {
            $until = (int) Cache::get($key.':until', 0);
            $max = max($max, $until - time());
        }

        return max(0, $max);
    }

    /** Înregistrează un eșec; întoarce secundele de blocare rezultate (0 = încă neblocat). */
    public function hit(string $email, ?string $ip): int
    {
        $ttl = now()->addHours((int) config('ops.security.login.decay_hours', 24));
        $lock = 0;
        foreach ($this->keys($email, $ip) as $i => $key) {
            $count = (int) Cache::get($key.':count', 0) + 1;
            Cache::put($key.':count', $count, $ttl);
            // cheia doar-pe-e-mail folosește praguri duble, ca un terț să nu poată bloca ușor contul altcuiva
            $seconds = $this->secondsFor($i === 0 ? $count : intdiv($count, 2));
            if ($seconds > 0) {
                Cache::put($key.':until', time() + $seconds, $ttl);
                $lock = max($lock, $seconds);
            }
        }

        return $lock;
    }

    public function clear(string $email, ?string $ip): void
    {
        foreach ($this->keys($email, $ip) as $key) {
            Cache::forget($key.':count');
            Cache::forget($key.':until');
        }
    }

    public function failures(string $email, ?string $ip): int
    {
        return (int) Cache::get($this->keys($email, $ip)[0].':count', 0);
    }

    private function secondsFor(int $count): int
    {
        $steps = $this->steps ?? (array) config('ops.security.login.lockout_steps', [5 => 60]);
        ksort($steps);
        $seconds = 0;
        foreach ($steps as $threshold => $s) {
            if ($count >= (int) $threshold) {
                $seconds = (int) $s;
            }
        }

        return $seconds;
    }

    /** @return array{0: string, 1: string} */
    private function keys(string $email, ?string $ip): array
    {
        $email = mb_strtolower(trim($email));

        return [
            'ops:login:'.hash('sha256', $email.'|'.($ip ?? '-')),
            'ops:login:'.hash('sha256', $email),
        ];
    }
}
