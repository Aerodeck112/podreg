<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Găzduire fără symlink: servește fișierele PUBLICE din storage/app/public la /storage/... direct din aplicație.
 * (Dacă public/storage există, serverul web le livrează singur și cererea nu ajunge aici.)
 * Doar tipuri media cunoscute, fără fișiere ascunse, fără ieșire din director; cu antete de cache.
 * Cererile care nu corespund unui fișier public merg mai departe (ex. ruta semnată Laravel pentru discul privat).
 */
class ServePublicStorage
{
    public const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'pdf' => 'application/pdf',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'vtt' => 'text/vtt',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $path = rawurldecode($request->getPathInfo());
            if (str_starts_with($path, '/storage/') && ($file = $this->resolve(substr($path, 9))) !== null) {
                return $this->serve($request, $file);
            }
        }

        return $next($request);
    }

    private function resolve(string $path): ?string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || preg_match('#(^|/)\.#', $path)) {
            return null; // fără „..”, fără fișiere ascunse
        }
        if (! isset(self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))])) {
            return null;
        }
        $root = realpath(storage_path('app/public'));
        $file = $root ? realpath($root.'/'.$path) : false;
        if (! $root || ! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return null;
        }

        return $file;
    }

    private function serve(Request $request, string $file): Response
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $response = new BinaryFileResponse($file, 200, ['Content-Type' => self::TYPES[$ext], 'X-Content-Type-Options' => 'nosniff'], true, null, true, true);
        $response->setPublic();
        $response->setMaxAge(604800);
        if ($ext === 'svg') {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        }
        $response->isNotModified($request);

        return $response;
    }
}
