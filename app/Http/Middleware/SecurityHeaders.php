<?php

namespace App\Http\Middleware;

use App\Domain\Google\GoogleTags;
use App\View\Content;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antete de securitate pentru toate răspunsurile web.
 * CSP: compatibil cu Filament/Livewire/Alpine (au nevoie de 'unsafe-inline' și 'unsafe-eval' pentru expresiile Alpine)
 * și cu asseturile Vite servite de pe același domeniu. Paginile publice primesc o politică mai strictă (fără 'unsafe-eval').
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! config('ops.security.headers.enabled', true)) {
            return $response;
        }

        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', $this->csp($request));
        }

        // HSTS doar pe HTTPS și doar în producție (altfel blochează mediile locale pe http).
        if ($request->isSecure() && app()->environment('production')) {
            $h->set('Strict-Transport-Security', 'max-age='.(int) config('ops.security.headers.hsts_max_age', 15552000));
        }

        if ($this->isPrivateArea($request)) {
            $h->set('X-Robots-Tag', 'noindex, nofollow');
            if (! $h->has('Cache-Control') || str_contains((string) $h->get('Cache-Control'), 'public')) {
                $h->set('Cache-Control', 'no-store, private');
            }
        }

        return $response;
    }

    public function csp(Request $request): string
    {
        $cfg = (array) config('ops.security.headers', []);
        $admin = $this->isPrivateArea($request);
        $vite = $this->viteDevServer();

        $script = ["'self'", "'unsafe-inline'"];
        if ($admin) {
            $script[] = "'unsafe-eval'"; // Alpine/Livewire în panoul Filament
        }
        $connect = ["'self'"];
        $style = ["'self'", "'unsafe-inline'"];
        if ($vite) {
            $script[] = $vite;
            $style[] = $vite;
            $connect[] = $vite;
            $connect[] = preg_replace('#^http#', 'ws', $vite);
        }

        // gc.360-data.com: imaginile de pornire ale tururilor CloudPano.
        // Pe paginile publice: furnizorii de tur virtual (porniți la click), harta proiectelor și serviciile Google configurate în panou.
        $tours = array_map(fn ($host) => 'https://'.$host, array_keys(Content::SCRIPT_EMBEDS));
        $public = $admin ? [] : array_merge_recursive([
            'script-src' => $tours, 'connect-src' => $tours, 'frame-src' => $tours, 'img-src' => [...$tours, 'https://gc.360-data.com', 'https://tile.openstreetmap.org'],
        ], GoogleTags::csp());

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'object-src' => ["'none'"],
            'script-src' => [...$script, ...$this->extra($cfg['csp_extra_script'] ?? '')],
            'style-src' => $style,
            'img-src' => ["'self'", 'data:', 'blob:', ...$this->extra($cfg['csp_extra_img'] ?? '')],
            'font-src' => ["'self'", 'data:'],
            'media-src' => ["'self'", 'blob:'],
            'connect-src' => [...$connect, ...$this->extra($cfg['csp_extra_connect'] ?? '')],
            'frame-src' => ["'self'", ...$this->extra($cfg['csp_extra_frame'] ?? '')],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
        ];

        $out = [];
        foreach ($directives as $name => $values) {
            $out[] = $name.' '.implode(' ', array_unique(array_filter([...$values, ...($public[$name] ?? [])])));
        }
        if ($request->isSecure()) {
            $out[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $out);
    }

    private function isPrivateArea(Request $request): bool
    {
        return $request->is('admin', 'admin/*', 'livewire/*', 'livewire-*', 'ops/*', 'filament/*');
    }

    /** @return list<string> */
    private function extra(string $sources): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim($sources)) ?: [], fn ($s) => (bool) preg_match('#^(https://[a-z0-9.*-]+(:\d+)?|\'[a-z0-9-]+\')$#i', $s)));
    }

    private function viteDevServer(): ?string
    {
        if (app()->environment('production') || ! is_file($hot = public_path('hot'))) {
            return null;
        }
        $url = trim((string) @file_get_contents($hot));

        return preg_match('#^https?://[\[\]a-z0-9.:-]+$#i', $url) ? $url : null;
    }
}
