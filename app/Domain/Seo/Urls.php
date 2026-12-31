<?php

namespace App\Domain\Seo;

use App\Models\CatalogItem;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;

/**
 * Public URL rules (trailing slash kept, as in WordPress; ro at root, other locales prefixed).
 * An entity has a URL in a locale ONLY when it is published in that locale and has its own slug there.
 */
final class Urls
{
    /** System pages: route name => slug per locale. Published only in the locales from setting `site.published_locales`. */
    public const SYSTEM = [
        'home' => ['ro' => '', 'en' => '', 'fr' => '', 'bg' => ''],
        'configurator' => ['ro' => 'configurator-cabane-lemn', 'en' => 'log-cabin-configurator', 'fr' => 'configurateur-chalet-bois', 'bg' => 'konfigurator-darveni-kashti'],
        'contact' => ['ro' => 'contact', 'en' => 'contact', 'fr' => 'contact', 'bg' => 'kontakt'],
        'process' => ['ro' => 'proces', 'en' => 'process', 'fr' => 'processus', 'bg' => 'proces'],
        'services' => ['ro' => 'servicii', 'en' => 'services', 'fr' => 'services', 'bg' => 'uslugi'],
        'about' => ['ro' => 'despre-noi', 'en' => 'about-us', 'fr' => 'a-propos', 'bg' => 'za-nas'],
        'projects' => ['ro' => 'proiecte', 'en' => 'projects', 'fr' => 'realisations', 'bg' => 'proekti'],
    ];

    /** Page codes that override a built-in system page when a published CMS page exists. */
    public const SYSTEM_PAGE_CODES = ['process' => 'proces', 'services' => 'servicii', 'about' => 'despre-noi'];

    /** @return string[] locales in which the built-in (system) pages are complete and public */
    public static function siteLocales(): array
    {
        $all = array_keys(config('podreg.locales'));
        $set = array_values(array_intersect($all, (array) setting('site.published_locales', ['ro'])));

        return $set ?: ['ro'];
    }

    public static function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** Absolute URL for a locale-relative path ("contact/"). */
    public static function abs(string $path = '', ?string $locale = null): string
    {
        return self::base().lpath($path, $locale);
    }

    public static function system(string $name, ?string $locale = null, bool $absolute = false): string
    {
        $locale ??= app()->getLocale();
        $slug = self::SYSTEM[$name][$locale] ?? self::SYSTEM[$name]['ro'];
        $path = $slug === '' ? '' : $slug.'/';

        return $absolute ? self::abs($path, $locale) : lpath($path, $locale);
    }

    /** @return array<string,string> hreflang alternates for a system page (absolute) */
    public static function systemAlternates(string $name): array
    {
        $out = [];
        foreach (self::siteLocales() as $l) {
            $out[$l] = self::system($name, $l, true);
        }

        return $out;
    }

    /** Locale-relative path with trailing slash, or null when the entity has no URL in that locale. */
    public static function path(Model $e, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $slug = fn (Model $m) => is_array($m->slug) ? ($m->slug[$locale] ?? null) : null;

        if ($e instanceof CatalogItem) {
            if ($locale === 'ro' && $e->path_ro) {
                return trim($e->path_ro, '/').'/';
            }
            if (! ($s = $slug($e))) {
                return null;
            }
            $cat = $e->category;
            $cs = $cat && $cat->isPublishedIn($locale) ? $slug($cat) : null;

            return ($cs ? $cs.'/' : '').$s.'/';
        }
        if ($e instanceof Page && $e->code === 'home') {
            return '';
        }
        if ($e instanceof Page && $locale === 'ro' && ($legacy = self::legacyPath($e))) {
            return $legacy; // pages imported from the old site keep their full old path (e.g. layouts/header-default/)
        }
        $s = $slug($e);

        return $s ? trim($s, '/').'/' : null;
    }

    /** Old-site path kept in source_key ("wp:/a/b/"), or null. */
    public static function legacyPath(Model $e): ?string
    {
        $key = (string) ($e->source_key ?? '');
        if (! str_starts_with($key, 'wp:/')) {
            return null;
        }
        $path = trim(substr($key, 3), '/');

        return $path === '' ? null : $path.'/';
    }

    /** Demo pages of the old WordPress theme (English filler text): shown if published, never indexed, never listed. */
    public static function isThemeDemo(Page $p): bool
    {
        return str_starts_with((string) $p->code, 'layouts--') || in_array($p->code, ['404-page', 'our-clients', 'service-plus', 'privacy-policy'], true);
    }

    public static function url(Model $e, ?string $locale = null, bool $absolute = false): ?string
    {
        $p = self::path($e, $locale);
        if ($p === null) {
            return null;
        }

        return $absolute ? self::abs($p, $locale) : lpath($p, $locale);
    }

    /** @return array<string,string> absolute URLs for every locale in which the entity is published (reciprocal hreflang set). */
    public static function alternates(Model $e): array
    {
        $out = [];
        foreach (self::siteLocales() as $l) { // o limbă neactivată la nivel de site nu apare în hreflang / sitemap / selectorul de limbă
            if (method_exists($e, 'isPublishedIn') && $e->isPublishedIn($l) && ($u = self::url($e, $l, true))) {
                $out[$l] = $u;
            }
        }

        return $out;
    }
}
