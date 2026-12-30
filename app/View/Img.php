<?php

namespace App\View;

use App\Models\CatalogItem;
use App\Models\Media;
use Illuminate\Support\Collection;

/** Uniform image descriptor for views: real Media rows first, local real-photo fallback second (never stock / AI renders). */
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
    ) {}

    public static function fromMedia(Media $m, ?string $collection = null): self
    {
        $pos = $m->focal_x !== null && $m->focal_y !== null ? round($m->focal_x * 100).'% '.round($m->focal_y * 100).'%' : null;

        return new self($m->url(), $m->srcset() ?: null, $m->srcset(true) ?: null, $m->width, $m->height,
            (string) ($m->t('alt') ?? ''), $collection ?? ($m->pivot->collection ?? 'gallery'), $m->url(), $pos);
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

    /** Local-only fallback galleries (real photos from podreg.ro) until the media import attaches the model's own files. */
    private const LOCAL = [
        'poiana-marului' => [
            ['poiana-marului-exterior', 'Cabana Poiana Mărului, fațada cu terasă acoperită', 'exterior'],
            ['poiana-marului-iarna', 'Cabana Poiana Mărului iarna, văzută din pantă', 'exterior'],
            ['poiana-marului-terasa', 'Terasa acoperită a cabanei, cu balustradă din lemn', 'exterior'],
            ['poiana-marului-interior', 'Livingul cu mezanin și scară din lemn', 'interior'],
            ['poiana-marului-living', 'Zona de zi cu șemineu și mezanin', 'interior'],
            ['poiana-marului-plan', 'Planul parterului cabanei Poiana Mărului', 'plan'],
        ],
        'tiny-house-23' => [['tiny-imbinari', 'Tiny House cu pereți din lemn masiv și îmbinări la colțuri', 'exterior']],
    ];

    /** @return Collection<int,self> */
    public static function gallery(CatalogItem $item): Collection
    {
        $out = collect();
        foreach ($item->media as $m) {
            if (in_array($m->kind, ['image', 'plan'], true)) {
                $out->push(self::fromMedia($m));
            }
        }
        if ($out->isEmpty() && ! app()->environment('production')) {
            foreach (self::LOCAL[$item->code] ?? [] as [$name, $alt, $col]) {
                if ($i = self::fromStatic($name, $alt, $col)) {
                    $out->push($i);
                }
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
