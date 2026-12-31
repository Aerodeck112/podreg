<?php

namespace App\Domain\Seo;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;

/** Resolves a public path (without locale prefix) to a published entity in the given locale. */
final class Resolver
{
    public function resolve(string $path, string $locale): ?Model
    {
        $path = trim($path, '/');
        if ($path === '' || mb_strlen($path) > 300) {
            return null;
        }
        $segments = explode('/', $path);
        $last = end($segments);

        if (count($segments) === 1) {
            $cat = Category::query()->publishedIn($locale)->where('slug->'.$locale, $last)->first();
            if ($cat) {
                return $cat;
            }
        }

        $items = CatalogItem::query()->publishedIn($locale)->with('category')
            ->where(function ($q) use ($locale, $path, $last) {
                $q->where('slug->'.$locale, $last);
                if ($locale === 'ro') {
                    $q->orWhere('path_ro', $path);
                }
            })->get();
        foreach ($items as $item) {
            if ($item->isPublishedIn($locale) && trim((string) Urls::path($item, $locale), '/') === $path) {
                return $item;
            }
        }

        $page = Page::query()->publishedIn($locale)->where(function ($q) use ($locale, $path) {
            $q->where('slug->'.$locale, $path);
            if ($locale === 'ro') {
                $q->orWhere('source_key', 'wp:/'.$path.'/');
            }
        })->get()->first(fn (Page $p) => trim((string) Urls::path($p, $locale), '/') === $path);
        if ($page && $page->code !== 'home' && $page->isPublishedIn($locale)) {
            return $page;
        }

        return null;
    }
}
