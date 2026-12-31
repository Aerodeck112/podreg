<?php

namespace App\Domain\Seo;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * O limbă care nu este în `site.published_locales` nu are pagini publice. Adresele din acea limbă (inclusiv cele vechi,
 * de pe site-ul WordPress) sunt trimise TEMPORAR (302) către aceeași entitate în limba implicită; fără echivalent, către
 * prima pagină. Rezolvarea este dinamică: în clipa în care limba este activată, redirecționarea dispare de la sine.
 */
final class LocaleFallback
{
    /**
     * Adresa (relativă, cu bara finală) din limba implicită pentru o cale dintr-o limbă nepublicată, sau null dacă
     * calea nu este cunoscută deloc (⇒ 404).
     */
    public function target(string $path, string $locale): ?string
    {
        $default = (string) config('podreg.default_locale', 'ro');
        $path = trim($path, '/');
        $home = Urls::system('home', $default);
        if ($path === '') {
            return $home;
        }
        if (mb_strlen($path) > 300) {
            return null;
        }
        foreach (Urls::SYSTEM as $name => $slugs) {
            if ($name !== 'home' && in_array($path, [$slugs[$locale] ?? null, $slugs[$default]], true)) {
                return Urls::system($name, $default);
            }
        }
        if ($entity = $this->entity($path, $locale)) {
            return $this->publicUrl($entity, $default) ?? $home;
        }

        return $this->knownLegacy($path, $locale) ? $home : null;
    }

    /** Entitatea de la o adresă veche („wp:/cale/”) sau de la slugul ei în limba cerută — indiferent de starea de publicare. */
    public function entity(string $path, string $locale): ?Model
    {
        $path = trim($path, '/');
        $last = basename($path);
        foreach ([CatalogItem::class, Category::class, Page::class] as $class) {
            if ($hit = $class::query()->where('source_key', 'wp:/'.$path.'/')->first()) {
                return $hit;
            }
        }
        if (! str_contains($path, '/') && ($cat = Category::query()->where('slug->'.$locale, $path)->first())) {
            return $cat;
        }
        $items = CatalogItem::query()->with('category')->where('slug->'.$locale, $last)->get();
        if ($item = $items->first(fn (CatalogItem $i) => trim((string) Urls::path($i, $locale), '/') === $path) ?? ($items->count() === 1 ? $items->first() : null)) {
            return $item;
        }

        return Page::query()->where('slug->'.$locale, $path)->where('code', '!=', 'home')->first();
    }

    /** URL-ul public al entității în limba dată, doar dacă pagina chiar se servește acolo. */
    public function publicUrl(Model $entity, string $locale): ?string
    {
        if (! in_array($locale, Urls::siteLocales(), true) || ! method_exists($entity, 'isPublishedIn') || ! $entity->isPublishedIn($locale)) {
            return null;
        }
        $url = Urls::url($entity, $locale);
        if ($url === null) {
            return null;
        }
        $resolved = $url === lpath('', $locale) ? $entity : app(Resolver::class)->resolve(trim((string) Urls::path($entity, $locale), '/'), $locale);

        return $resolved && $resolved->is($entity) ? $url : null;
    }

    /** Adresă care răspundea 200 pe site-ul vechi (inventarul importului), chiar dacă nu mai are entitate echivalentă. */
    private function knownLegacy(string $path, string $locale): bool
    {
        $prefix = (string) config("podreg.locales.{$locale}.prefix", '');
        try {
            return DB::table('import_sources')->where('type', 'page')->where('http_status', 200)
                ->where('source_key', 'wp:/'.($prefix !== '' ? $prefix.'/' : '').$path.'/')->exists();
        } catch (\Throwable) {
            return false; // tabelele de import pot lipsi
        }
    }
}
