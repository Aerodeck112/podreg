<?php

namespace App\Domain\Import\Support;

use App\Domain\Import\Http\FetchResult;

/** Arhiva originalelor: storage/app/import/raw/<limbă>/<cale>.html + .meta.json (sursă, limbă, dată, sha256). */
final class RawArchive
{
    public static function root(): string
    {
        return rtrim((string) config('import.storage_root'), '/');
    }

    public static function relPath(string $url, string $ext = 'html'): string
    {
        $locale = UrlTool::locale($url);
        $p = parse_url($url) ?: [];
        $slug = trim(preg_replace('#[^a-zA-Z0-9/_.-]+#', '_', $p['path'] ?? '/'), '/');
        $slug = $slug === '' ? '_root' : str_replace('/', '__', $slug);
        if (! empty($p['query'])) {
            $slug .= '--q'.substr(sha1($p['query']), 0, 10);
        }
        if (strlen($slug) > 150) {
            $slug = substr($slug, 0, 110).'-'.sha1($slug);
        }

        return "raw/$locale/$slug.$ext";
    }

    /** @return array{path:string,sha256:string} */
    public static function store(FetchResult $res, string $ext = 'html'): array
    {
        $rel = self::relPath($res->requestedUrl, $ext);
        $abs = self::root().'/'.$rel;
        if (! is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0775, true);
        }
        $sha = $res->sha256();
        // păstrăm și versiunea anterioară dacă s-a schimbat (originalul rămâne recuperabil)
        if (is_file($abs) && hash_file('sha256', $abs) !== $sha) {
            $meta = json_decode((string) @file_get_contents($abs.'.meta.json'), true) ?: [];
            $stamp = preg_replace('/\D/', '', (string) ($meta['fetched_at'] ?? date('c', filemtime($abs))));
            @rename($abs, preg_replace('/\.'.$ext.'$/', ".$stamp.$ext", $abs));
        }
        file_put_contents($abs, $res->body);
        file_put_contents($abs.'.meta.json', json_encode([
            'source_url' => $res->requestedUrl,
            'final_url' => $res->finalUrl,
            'source_key' => UrlTool::sourceKey($res->requestedUrl),
            'locale' => UrlTool::locale($res->requestedUrl),
            'status' => $res->status,
            'chain' => $res->chain,
            'content_type' => $res->headers['content-type'] ?? null,
            'last_modified' => $res->headers['last-modified'] ?? null,
            'fetched_at' => now()->toIso8601String(),
            'sha256' => $sha,
            'bytes' => strlen($res->body),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return ['path' => $rel, 'sha256' => $sha];
    }

    public static function read(?string $rel): ?string
    {
        if (! $rel) {
            return null;
        }
        $abs = self::root().'/'.$rel;

        return is_file($abs) ? file_get_contents($abs) : null;
    }

    public static function writeJson(string $rel, array $data): void
    {
        $abs = self::root().'/'.$rel;
        if (! is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0775, true);
        }
        file_put_contents($abs, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public static function readJson(string $rel): ?array
    {
        $abs = self::root().'/'.$rel;

        return is_file($abs) ? json_decode(file_get_contents($abs), true) : null;
    }

    public static function extractPath(string $url): string
    {
        return preg_replace('#^raw/#', 'extracted/', self::relPath($url, 'json'));
    }
}
