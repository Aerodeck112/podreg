<?php

namespace App\Domain\Cms;

use App\Models\Redirect;
use Illuminate\Validation\ValidationException;

/** Redirect rules: 301 or 410, no loops, no chains (A→B→C is flattened to A→C). */
final class RedirectValidator
{
    /** "/vechi", "vechi/", "https://podreg.ro/vechi/?x=1" → "/vechi/" style path (trailing slash kept as typed). */
    public static function normalizePath(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            $host = strtolower((string) parse_url($path, PHP_URL_HOST));
            $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            if ($host !== $own && ! in_array($host, ['podreg.ro', 'www.podreg.ro'], true)) {
                return $path; // external target, kept verbatim
            }
            $path = (string) (parse_url($path, PHP_URL_PATH) ?: '/');
        }
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $path)) {
            return $path; // some other scheme (javascript:, mailto:…) — left as is so validation rejects it
        }
        $path = preg_replace('/[?#].*$/', '', $path) ?? $path;
        $path = '/'.ltrim($path, '/');

        return preg_replace('#/{2,}#', '/', $path);
    }

    /** comparison key: no trailing slash, so "/a" and "/a/" are the same address */
    public static function key(?string $path): string
    {
        $n = self::normalizePath($path) ?? '';

        return $n === '/' ? '/' : rtrim($n, '/');
    }

    /**
     * Validate and normalize input. Returns attributes ready to save.
     *
     * @return array{from_path:string, to_path:?string, status:int}
     *
     * @throws ValidationException
     */
    public function validate(array $input, ?Redirect $existing = null): array
    {
        $status = (int) ($input['status'] ?? 301);
        if (! in_array($status, [301, 410], true)) {
            throw ValidationException::withMessages(['status' => 'Sunt permise doar 301 (mutat definitiv) și 410 (șters definitiv).']);
        }
        $from = self::normalizePath($input['from_path'] ?? null);
        if ($from === null || ! str_starts_with($from, '/')) {
            throw ValidationException::withMessages(['from_path' => 'Scrie adresa veche ca o cale de pe acest site, de exemplu /pagina-veche/.']);
        }
        if (self::key($from) === '/' || str_starts_with(self::key($from), '/admin')) {
            throw ValidationException::withMessages(['from_path' => 'Această adresă nu poate fi redirecționată.']);
        }
        $dup = Redirect::query()->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))->get()
            ->first(fn (Redirect $r) => self::key($r->from_path) === self::key($from));
        if ($dup) {
            throw ValidationException::withMessages(['from_path' => 'Există deja un redirect pentru această adresă.']);
        }

        $to = null;
        if ($status === 301) {
            $to = self::normalizePath($input['to_path'] ?? null);
            if ($to === null) {
                throw ValidationException::withMessages(['to_path' => 'Pentru 301 trebuie să alegi adresa nouă.']);
            }
            if (HtmlSanitizer::safeUrl($to, allowMail: false) === null || preg_match('#^(?!https?://)[a-z][a-z0-9+.\-]*:#i', $to)) {
                throw ValidationException::withMessages(['to_path' => 'Adresa nouă nu este validă.']);
            }
            if (self::key($to) === self::key($from)) {
                throw ValidationException::withMessages(['to_path' => 'Adresa nouă este aceeași cu cea veche (buclă).']);
            }
            // follow existing redirects from the target so we never store a chain
            $others = Redirect::query()->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))->where('is_active', true)->get();
            $seen = [self::key($from) => true];
            $hops = 0;
            while ($next = $others->first(fn (Redirect $r) => self::key($r->from_path) === self::key($to))) {
                if ($next->status === 410 || $next->to_path === null) {
                    throw ValidationException::withMessages(['to_path' => 'Adresa nouă este marcată ca ștearsă definitiv (410). Alege altă destinație.']);
                }
                $seen[self::key($to)] = true;
                $to = self::normalizePath($next->to_path);
                if (isset($seen[self::key($to)]) || ++$hops > 20) {
                    throw ValidationException::withMessages(['to_path' => 'Redirectul ar crea o buclă cu redirecturile existente.']);
                }
            }
        }

        return ['from_path' => $from, 'to_path' => $to, 'status' => $status];
    }

    /**
     * After saving $redirect: re-point every redirect that targets its `from_path` straight to the final target.
     *
     * @return int number of redirects flattened
     */
    public function flattenChainsInto(Redirect $redirect): int
    {
        $count = 0;
        foreach (Redirect::whereKeyNot($redirect->getKey())->where('status', 301)->get() as $other) {
            if ($other->to_path !== null && self::key($other->to_path) === self::key($redirect->from_path)) {
                $before = $other->only(['to_path', 'status']);
                if ($redirect->status === 410 || $redirect->to_path === null) {
                    $other->status = 410;
                    $other->to_path = null;
                } elseif (self::key($redirect->to_path) === self::key($other->from_path)) {
                    continue; // would loop; validate() prevents this
                } else {
                    $other->to_path = $redirect->to_path;
                }
                $other->save();
                Audit::log('redirect.flattened', $other, $before, $other->only(['to_path', 'status']));
                $count++;
            }
        }

        return $count;
    }

    public function save(array $input, ?Redirect $existing = null): Redirect
    {
        $attrs = $this->validate($input, $existing);
        $redirect = $existing ?? new Redirect;
        $before = $existing?->only(['from_path', 'to_path', 'status', 'is_active']);
        $redirect->fill($attrs + ['note' => $input['note'] ?? $existing?->note, 'is_active' => (bool) ($input['is_active'] ?? $existing?->is_active ?? true)]);
        $redirect->save();
        $this->flattenChainsInto($redirect);
        Audit::log($existing ? 'redirect.updated' : 'redirect.created', $redirect, $before, $redirect->only(['from_path', 'to_path', 'status', 'is_active']));

        return $redirect;
    }

    /**
     * Quick test: what happens when a visitor opens $path?
     *
     * @return array{matched:bool, status:?int, target:?string, hops:int, loop:bool}
     */
    public function resolve(string $path): array
    {
        $all = Redirect::where('is_active', true)->get();
        $current = self::normalizePath($path) ?? '/';
        $seen = [];
        $hops = 0;
        $status = null;
        while ($hit = $all->first(fn (Redirect $r) => self::key($r->from_path) === self::key($current))) {
            if (isset($seen[self::key($current)])) {
                return ['matched' => true, 'status' => 301, 'target' => $current, 'hops' => $hops, 'loop' => true];
            }
            $seen[self::key($current)] = true;
            $hops++;
            $status = (int) $hit->status;
            if ($status === 410 || $hit->to_path === null) {
                return ['matched' => true, 'status' => 410, 'target' => null, 'hops' => $hops, 'loop' => false];
            }
            $current = self::normalizePath($hit->to_path);
            if (preg_match('#^https?://#i', (string) $current)) {
                break;
            }
        }

        return ['matched' => $hops > 0, 'status' => $status, 'target' => $hops > 0 ? $current : null, 'hops' => $hops, 'loop' => false];
    }
}
