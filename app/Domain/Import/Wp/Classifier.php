<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Support\RawArchive;
use App\Domain\Import\Support\UrlTool;

/** Decide în ce entitate comună ajunge o sursă (categorie / model de catalog / pagină) — numai din URL și meniu. */
final class Classifier
{
    /** @var array<string,string>|null cale model => slug categorie (din meniul principal) */
    private static ?array $menuParents = null;

    /**
     * @return array{kind:string,slug:string,code:string,path:string,category?:?string,construction_type?:string,template?:string}
     */
    public static function classify(string $url): array
    {
        $segments = UrlTool::segments($url);
        $path = implode('/', $segments);
        $slug = $segments ? end($segments) : '';
        $categories = config('import.categories', []);

        if (! $segments) {
            return ['kind' => 'page', 'slug' => '', 'code' => 'home', 'path' => '', 'template' => 'home'];
        }
        if (count($segments) === 1 && isset($categories[$slug])) {
            return ['kind' => 'category', 'slug' => $slug, 'code' => $slug, 'path' => $path];
        }
        if (count($segments) === 2 && isset($categories[$segments[0]])) {
            return ['kind' => 'catalog_item', 'slug' => $slug, 'code' => $slug, 'path' => $path, 'category' => $segments[0],
                'construction_type' => self::typeFromSlug($slug) ?? $categories[$segments[0]]];
        }
        if (count($segments) === 1 && ! isset(config('import.page_templates', [])[$slug])) {
            $type = self::typeFromSlug($slug);
            $menuCategory = self::menuParents()['/'.$slug.'/'] ?? null;
            if ($type !== null || $menuCategory !== null) {
                $type ??= $categories[$menuCategory] ?? 'other';

                return ['kind' => 'catalog_item', 'slug' => $slug, 'code' => $slug, 'path' => $path,
                    'category' => $menuCategory ?? (config('import.category_for_type', [])[$type] ?? null), 'construction_type' => $type];
            }
        }

        return ['kind' => 'page', 'slug' => $slug, 'code' => mb_substr(str_replace('/', '--', $path), 0, 80), 'path' => $path,
            'template' => config('import.page_templates', [])[$path] ?? 'free'];
    }

    public static function typeFromSlug(string $slug): ?string
    {
        foreach (config('import.construction_patterns', []) as $needle => $type) {
            if (preg_match('/(^|-)'.preg_quote($needle, '/').'(-|$)/', $slug)) {
                return $type;
            }
        }

        return null;
    }

    /** @return array<string,string> */
    public static function menuParents(): array
    {
        if (self::$menuParents !== null) {
            return self::$menuParents;
        }
        $map = [];
        $home = RawArchive::readJson(RawArchive::extractPath(rtrim((string) config('import.base_url'), '/').'/'));
        $categories = config('import.categories', []);
        $walk = function (array $items, ?string $category) use (&$walk, &$map, $categories) {
            foreach ($items as $item) {
                $path = $item['url'] ? (string) parse_url($item['url'], PHP_URL_PATH) : '';
                $slug = trim($path, '/');
                $current = isset($categories[$slug]) ? $slug : $category;
                if ($category !== null && $path !== '' && ! isset($categories[$slug])) {
                    $map[$path] ??= $category;
                }
                $walk($item['children'] ?? [], $current);
            }
        };
        $walk($home['menu'] ?? [], null);

        return self::$menuParents = $map;
    }

    public static function reset(): void
    {
        self::$menuParents = null;
    }
}
