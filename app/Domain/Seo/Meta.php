<?php

namespace App\Domain\Seo;

/** Everything the public layout needs for <head>: unique title/description, canonical, reciprocal hreflang, OG, JSON-LD. */
final class Meta
{
    /** @var array<int,array{0:string,1:?string}> visible breadcrumbs [label, url] */
    public array $breadcrumbs = [];

    /** @var array<int,array<string,mixed>> */
    public array $jsonLd = [];

    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $canonical = null,
        /** @var array<string,string> */
        public array $alternates = [],
        public bool $noindex = false,
        public ?string $image = null,
        public string $type = 'website',
    ) {
        $this->description = $description ? self::clip($description, 160) : null;
    }

    public static function clip(?string $text, int $max = 160): ?string
    {
        // spațiu înaintea fiecărui tag: altfel blocurile vecine se lipesc („CabanaPoiana MaruluiCabana…”, QA m13)
        $t = trim(preg_replace(['/\s+/u', '/ ([,.;:!?])/u'], [' ', '$1'], html_entity_decode(strip_tags(str_replace('<', ' <', (string) $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($t === '') {
            return null;
        }

        return mb_strlen($t) <= $max ? $t : rtrim(mb_substr($t, 0, $max - 1), ' ,.;:-').'…';
    }

    public function crumb(string $label, ?string $url = null): static
    {
        $this->breadcrumbs[] = [$label, $url];

        return $this;
    }

    public function ld(?array $node): static
    {
        if ($node) {
            $this->jsonLd[] = $node;
        }

        return $this;
    }

    /** Called by the layout: adds BreadcrumbList for the visible breadcrumbs. */
    public function allJsonLd(): array
    {
        $nodes = $this->jsonLd;
        if (count($this->breadcrumbs) > 1) {
            $nodes[] = JsonLd::breadcrumbs($this->breadcrumbs, $this->canonical);
        }

        return $nodes;
    }

    public static function encode(array $node): string
    {
        return json_encode($node, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
