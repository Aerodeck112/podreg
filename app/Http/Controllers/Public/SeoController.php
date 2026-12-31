<?php

namespace App\Http\Controllers\Public;

use App\Domain\Seo\Urls;
use App\Domain\Shop\SkuReadiness;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\Models\Shop\Sku;
use App\View\Img;
use Illuminate\Support\Facades\Route;

/** robots.txt (dynamic) + sitemap index + one sitemap per locale (with images). Only entities published in that locale. */
class SeoController extends Controller
{
    public function robots()
    {
        if (! app()->environment('production')) {
            $body = "# staging / development: nimic nu se indexează\nUser-agent: *\nDisallow: /\n";
        } else {
            $lines = ['User-agent: *'];
            $private = ['admin', 'api/', 'livewire', 'storage/private', 'cos', 'checkout', 'comanda', 'comenzi', 'cautare', 'compara', 'cerere', 'oferta', 'o/', 'd/', '_styleguide'];
            foreach (config('podreg.locales') as $cfg) {
                $prefix = $cfg['prefix'] ? '/'.$cfg['prefix'] : '';
                foreach ($private as $p) {
                    if ($prefix !== '' && in_array($p, ['admin', 'api/', 'livewire', 'storage/private', '_styleguide'], true)) {
                        continue;
                    }
                    $lines[] = 'Disallow: '.$prefix.'/'.$p;
                }
            }
            foreach (['token', 'q', 's', 'opt', 'deviz', 'm'] as $param) {
                $lines[] = "Disallow: /*?*{$param}=";
            }
            $lines[] = 'Allow: /';
            $lines[] = '';
            $lines[] = 'Sitemap: '.Urls::base().'/sitemap.xml';
            $body = implode("\n", $lines)."\n";
        }

        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function index()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_keys(config('podreg.locales')) as $locale) {
            if ($this->entries($locale)) {
                $xml .= '  <sitemap><loc>'.e(Urls::base()."/sitemap-{$locale}.xml").'</loc></sitemap>'."\n";
            }
        }

        return response($xml.'</sitemapindex>'."\n", 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function locale(string $locale)
    {
        abort_unless(array_key_exists($locale, config('podreg.locales')), 404);
        $entries = $this->entries($locale);
        abort_if(! $entries, 404);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach ($entries as $e) {
            $xml .= "  <url>\n    <loc>".e($e['loc'])."</loc>\n";
            if (! empty($e['lastmod'])) {
                $xml .= '    <lastmod>'.$e['lastmod']."</lastmod>\n";
            }
            if (count($e['alternates']) > 1) {
                foreach ($e['alternates'] as $l => $u) {
                    $xml .= '    <xhtml:link rel="alternate" hreflang="'.e(config("podreg.locales.{$l}.hreflang", $l)).'" href="'.e($u).'"/>'."\n";
                }
            }
            foreach ($e['images'] as $img) {
                $xml .= '    <image:image><image:loc>'.e($img)."</image:loc></image:image>\n";
            }
            $xml .= "  </url>\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /** @return array<int,array{loc:string,lastmod:?string,alternates:array<string,string>,images:string[]}> */
    private function entries(string $locale): array
    {
        $out = [];
        if (! in_array($locale, Urls::siteLocales(), true)) {
            return $out; // limbă neactivată: niciun URL în sitemap, indiferent de starea entităților
        }
        foreach (['home', 'configurator', 'contact', 'process', 'services', 'about', 'projects'] as $name) {
            $out[] = ['loc' => Urls::system($name, $locale, true), 'lastmod' => null, 'alternates' => Urls::systemAlternates($name), 'images' => []];
        }
        foreach (Category::query()->publishedIn($locale)->orderBy('position')->get() as $c) {
            if ($c->isPublishedIn($locale) && ($u = Urls::url($c, $locale, true)) && empty(((array) $c->t('seo', $locale, false))['noindex'])) {
                $out[] = ['loc' => $u, 'lastmod' => $c->updated_at?->toDateString(), 'alternates' => Urls::alternates($c), 'images' => []];
            }
        }
        foreach (CatalogItem::query()->publishedIn($locale)->with(['media', 'category'])->orderBy('id')->get() as $i) {
            if ($i->isPublishedIn($locale) && ($u = Urls::url($i, $locale, true)) && empty(((array) $i->t('seo', $locale, false))['noindex'])) {
                $out[] = ['loc' => $u, 'lastmod' => $i->updated_at?->toDateString(), 'alternates' => Urls::alternates($i),
                    'images' => Img::gallery($i)->take(10)->map(fn (Img $g) => $g->full && str_starts_with($g->full, 'http') ? $g->full : Urls::base().($g->full ?? $g->src))->all()];
            }
        }
        // Pagina produsului din magazin (Tiny House 22 m²): apare doar cât timp are pagină publică în această limbă.
        if (class_exists(Sku::class) && Route::has($locale.'.shop.campaign')) {
            $readiness = app(SkuReadiness::class);
            $sku = Sku::query()->get()->first(fn ($k) => $readiness->pageVisible($k, $locale));
            if ($sku) {
                $out[] = ['loc' => Urls::base().'/'.trim(route($locale.'.shop.campaign', [], false), '/').'/', 'lastmod' => $sku->updated_at?->toDateString(), 'alternates' => [], 'images' => []];
            }
        }
        $system = array_values(Urls::SYSTEM_PAGE_CODES);
        foreach (Page::query()->publishedIn($locale)->orderBy('id')->get() as $p) {
            $path = trim((string) Urls::path($p, $locale), '/');
            $isSystem = in_array($path, array_map(fn ($slugs) => $slugs[$locale] ?? null, Urls::SYSTEM), true); // contact, configurator: listed once, as system pages
            if ($p->code === 'home' || in_array($p->code, $system, true) || $isSystem || Urls::isThemeDemo($p) || ! $p->isPublishedIn($locale) || ! empty(((array) $p->t('seo', $locale, false))['noindex'])) {
                continue;
            }
            if ($u = Urls::url($p, $locale, true)) {
                $out[] = ['loc' => $u, 'lastmod' => $p->updated_at?->toDateString(), 'alternates' => Urls::alternates($p), 'images' => []];
            }
        }

        return $out;
    }
}
