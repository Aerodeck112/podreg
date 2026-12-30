<?php

namespace App\Domain\Import\Support;

/** Normalizare URL-uri, chei sursă stabile și reguli de limbă pentru site-ul vechi. */
final class UrlTool
{
    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'svg'];

    public const VIDEO_EXT = ['mp4', 'webm', 'mov', 'm4v', 'ogv'];

    public const DOC_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'dwg'];

    public static function baseHost(): string
    {
        return strtolower((string) parse_url((string) config('import.base_url'), PHP_URL_HOST));
    }

    /** Rezolvă un URL relativ și îl normalizează (fără fragment, host cu litere mici). Null pentru scheme nefolosibile. */
    public static function absolute(string $url, string $base): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || preg_match('#^(mailto:|tel:|javascript:|data:|\#|whatsapp:|sms:|viber:)#i', $url)) {
            return null;
        }
        $b = parse_url($base) ?: [];
        $scheme = $b['scheme'] ?? 'https';
        $host = $b['host'] ?? self::baseHost();
        if (str_starts_with($url, '//')) {
            $url = $scheme.':'.$url;
        } elseif (str_starts_with($url, '/')) {
            $url = $scheme.'://'.$host.$url;
        } elseif (str_starts_with($url, '?')) {
            $url = $scheme.'://'.$host.($b['path'] ?? '/').$url;
        } elseif (! preg_match('#^https?://#i', $url)) {
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
                return null;
            }
            $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');
            $url = $scheme.'://'.$host.$dir.$url;
        }
        $p = parse_url($url);
        if (! $p || empty($p['host'])) {
            return null;
        }
        $path = $p['path'] ?? '/';
        // rezolvă ./ și ../
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($out);

                continue;
            }
            $out[] = $seg;
        }
        $path = implode('/', $out);
        if ($path === '' || $path[0] !== '/') {
            $path = '/'.$path;
        }
        $query = '';
        if (! empty($p['query'])) {
            parse_str($p['query'], $q);
            foreach (array_keys($q) as $k) {
                if (preg_match('/^(utm_|fbclid|gclid|_ga|ver$|v$)/', (string) $k)) {
                    unset($q[$k]);
                }
            }
            ksort($q);
            $query = $q ? '?'.http_build_query($q) : '';
        }

        return strtolower($p['scheme'] ?? 'https').'://'.strtolower($p['host']).(isset($p['port']) ? ':'.$p['port'] : '').$path.$query;
    }

    public static function isInternal(string $url, ?string $canonicalHost = null): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $canon = $canonicalHost ?: self::baseHost();
        $bare = preg_replace('/^www\./', '', $canon);

        return $host === $bare || $host === 'www.'.$bare;
    }

    public static function ext(string $url): string
    {
        return strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    }

    public static function isAsset(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $ext = self::ext($url);

        return str_contains($path, '/wp-content/') || str_contains($path, '/wp-includes/')
            || in_array($ext, [...self::IMAGE_EXT, ...self::VIDEO_EXT, ...self::DOC_EXT, 'css', 'js', 'ico', 'woff', 'woff2', 'ttf', 'xml', 'json', 'txt'], true);
    }

    public static function isMedia(string $url): bool
    {
        return in_array(self::ext($url), [...self::IMAGE_EXT, ...self::VIDEO_EXT, ...self::DOC_EXT], true);
    }

    public static function mediaKind(string $url): string
    {
        $ext = self::ext($url);

        return match (true) {
            in_array($ext, self::VIDEO_EXT, true) => 'video',
            $ext === 'pdf' => 'pdf',
            in_array($ext, self::DOC_EXT, true) => 'document',
            default => 'image',
        };
    }

    /** Cheie stabilă pentru o pagină: "wp:/cale/" (+ "?interogare"). Independentă de domeniu (www / non-www). */
    public static function sourceKey(string $url): string
    {
        $p = parse_url($url) ?: [];
        $key = 'wp:'.($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');

        return strlen($key) <= 190 ? $key : 'wp:#'.sha1($key);
    }

    /** Cheie stabilă pentru media: varianta originală (fără sufixul -LxH generat de WordPress). */
    public static function mediaKey(string $url): string
    {
        $path = (string) parse_url(self::stripSizeSuffix($url), PHP_URL_PATH);
        $key = 'wpmedia:'.$path;

        return strlen($key) <= 190 ? $key : 'wpmedia:#'.sha1($key);
    }

    /** x-300x200.jpg → x.jpg (originalul încărcat). */
    public static function stripSizeSuffix(string $url): string
    {
        return preg_replace('/-\d{2,5}x\d{2,5}(\.[a-z0-9]{3,4})(\?.*)?$/i', '$1', $url);
    }

    public static function locale(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        foreach (config('import.locales', ['ro' => '', 'en' => 'en']) as $locale => $prefix) {
            if ($prefix !== '' && ($path === '/'.$prefix || str_starts_with($path, '/'.$prefix.'/'))) {
                return $locale;
            }
        }

        return 'ro';
    }

    /** Calea fără prefixul de limbă: /en/contact/ → /contact/. */
    public static function pathWithoutLocale(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $locale = self::locale($url);
        $prefix = config('import.locales')[$locale] ?? '';
        if ($prefix !== '') {
            $path = substr($path, strlen('/'.$prefix)) ?: '/';
        }

        return $path === '' ? '/' : $path;
    }

    /** @return string[] segmentele căii fără limbă */
    public static function segments(string $url): array
    {
        return array_values(array_filter(explode('/', self::pathWithoutLocale($url)), fn ($s) => $s !== ''));
    }
}
