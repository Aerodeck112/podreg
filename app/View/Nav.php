<?php

namespace App\View;

use App\Domain\Seo\Urls;
use App\Models\Category;
use App\Models\MenuItem;

/** Header/footer navigation: CMS menus when defined, otherwise published categories + built-in pages. */
final class Nav
{
    private static array $cache = [];

    /** @return array<int,array{label:string,url:string}> */
    public static function main(): array
    {
        $locale = app()->getLocale();

        return self::$cache['main'.$locale] ??= self::fromCms('main') ?: array_merge(self::categories(), self::system(['projects', 'process', 'about', 'contact']));
    }

    public static function footer(): array
    {
        $locale = app()->getLocale();

        return self::$cache['footer'.$locale] ??= self::fromCms('footer') ?: self::system(['process', 'services', 'about', 'configurator', 'contact']);
    }

    public static function legal(): array
    {
        return self::$cache['legal'.app()->getLocale()] ??= self::fromCms('legal');
    }

    public static function categories(): array
    {
        try {
            return Category::query()->publishedIn()->orderBy('position')->get()
                ->map(fn ($c) => ['label' => (string) $c->t('title'), 'url' => (string) Urls::url($c)])->filter(fn ($l) => $l['url'] !== '')->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    private static function system(array $names): array
    {
        if (! in_array(app()->getLocale(), Urls::siteLocales(), true)) {
            return [];
        }
        $labels = ['projects' => __('Proiecte'), 'process' => __('Proces'), 'services' => __('Servicii'), 'about' => __('Despre noi'), 'contact' => __('Contact'), 'configurator' => __('Configurator')];

        return array_map(fn ($n) => ['label' => $labels[$n], 'url' => Urls::system($n)], $names);
    }

    private static function fromCms(string $menu): array
    {
        try {
            $locale = app()->getLocale();
            $out = [];
            foreach (MenuItem::query()->where('menu', $menu)->whereNull('parent_id')->where('is_active', true)->with('linkable')->orderBy('position')->get() as $m) {
                $label = $m->t('label', $locale, false);
                $url = null;
                if ($m->linkable && method_exists($m->linkable, 'isPublishedIn')) {
                    $url = $m->linkable->isPublishedIn($locale) ? Urls::url($m->linkable, $locale) : null;
                } elseif ($path = $m->t('url', $locale, false)) {
                    $url = preg_match('#^(https?:)?//#', $path) ? $path : lpath(ltrim($path, '/'), $locale);
                }
                if ($label && $url) {
                    $out[] = ['label' => (string) $label, 'url' => $url];
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }
}
