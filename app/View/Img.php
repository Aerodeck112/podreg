<?php

namespace App\View;

use App\Models\CatalogItem;
use App\Models\Media;
use Illuminate\Support\Collection;

/** Uniform image descriptor for views: Media rows (imported originals with srcset + WebP); a few static site photos for chrome only. */
final class Img
{
    public function __construct(
        public readonly string $src,
        public readonly ?string $srcset,
        public readonly ?string $webpSrcset,
        public readonly ?int $w,
        public readonly ?int $h,
        public readonly string $alt,
        public readonly string $collection = 'gallery',
        public readonly ?string $full = null,
        public readonly ?string $position = null,
        public readonly ?string $caption = null,
        /** Library path of the original file (stable across variants). */
        public readonly ?string $key = null,
    ) {}

    /** $alt / $caption: the text used where the picture was placed on the old page (wins over the library's own). */
    public static function fromMedia(Media $m, ?string $collection = null, ?string $alt = null, ?string $caption = null): self
    {
        $pos = $m->focal_x !== null && $m->focal_y !== null ? round($m->focal_x * 100).'% '.round($m->focal_y * 100).'%' : null;
        $alt = $alt !== null && $alt !== '' ? $alt : (string) ($m->t('alt') ?? '');
        $caption = $caption !== null && $caption !== '' ? $caption : ($m->t('caption') ?: null);

        return new self($m->url(960), $m->srcset() ?: null, $m->srcset(true) ?: null, $m->width, $m->height,
            $alt, $collection ?? ($m->pivot->collection ?? 'gallery'), $m->url(1600), $pos, $caption, $m->path);
    }

    private static ?array $manifest = null;

    public static function fromStatic(string $name, string $alt = '', string $collection = 'gallery'): ?self
    {
        self::$manifest ??= require __DIR__.'/static-images.php';
        $e = self::$manifest[$name] ?? null;
        if (! $e) {
            return null;
        }
        $set = [];
        foreach ($e['webp'] as $w => $file) {
            $set[] = "/img/site/{$file} {$w}w";
        }
        $largest = end($e['webp']);

        return new self('/img/site/'.$e['jpg'], null, implode(', ', $set), $e['w'], $e['h'], $alt, $collection, '/img/site/'.$largest);
    }

    /** @return Collection<int,self> */
    public static function gallery(CatalogItem $item): Collection
    {
        $out = collect();
        foreach ($item->media as $m) {
            if (in_array($m->kind, ['image', 'plan'], true)) {
                $out->push(self::fromMedia($m));
            }
        }

        return $out;
    }

    public static function cover(CatalogItem $item): ?self
    {
        $g = self::gallery($item);

        return $g->firstWhere('collection', 'hero') ?? $g->first(fn (self $i) => $i->collection !== 'plan') ?? $g->first();
    }

    public function absolute(): string
    {
        return str_starts_with($this->src, 'http') ? $this->src : rtrim((string) config('app.url'), '/').$this->src;
    }
}
