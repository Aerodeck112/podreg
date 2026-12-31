<?php

namespace App\View;

use App\Domain\Cms\BlockRegistry;
use App\Domain\Cms\HtmlSanitizer;
use App\Domain\Seo\Resolver;
use App\Domain\Seo\Urls;
use App\Models\Media;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns an entity's block list into renderable sections, in the ORIGINAL order.
 *
 * Two block shapes exist: the CMS contract ({type, enabled, data}) and the literal import from the old site
 * (flat keys: heading/html, images[], label/url, raw, provider/src/attrs). Imported text is never rewritten here;
 * only builder artefacts (slide counters), dead internal links and foreign scripts are left out.
 */
final class Content
{
    /** Third-party scripts that may be started on click (tour viewers). Anything else is never executed. */
    public const SCRIPT_EMBEDS = ['app.cloudpano.com' => 'https://app.cloudpano.com/public/shareScript.js'];

    private const OLD_HOSTS = ['podreg.ro', 'www.podreg.ro'];

    /**
     * @param  array<int,array<string,mixed>>  $blocks
     * @param  array{h1?:?string,form?:?string}  $opt  h1: page heading already shown (not repeated); form: lead form rendered by the page itself
     * @return array<int,array{kicker:?string,heading:?array{tag:string,text:string},nodes:array<int,array<string,mixed>>,figure:?Img,figureFirst:bool}>
     */
    public static function sections(array $blocks, array $opt = []): array
    {
        $blocks = self::flatten($blocks);
        $media = self::media($blocks);
        $h1 = self::key($opt['h1'] ?? '');
        $h1Used = false;
        $sections = [];
        $cur = null;
        $kicker = null;
        $flush = function () use (&$sections, &$cur) {
            if ($cur && ($cur['heading'] || $cur['nodes'])) {
                $sections[] = $cur;
            }
            $cur = null;
        };
        $open = fn (?array $heading = null, ?string $k = null) => ['kicker' => $k, 'heading' => $heading, 'nodes' => [], 'figure' => null, 'figureFirst' => false];

        foreach ($blocks as $i => $b) {
            if (array_key_exists('data', $b) && is_array($b['data'])) { // CMS contract block: rendered by the block partial as it is
                $cur ??= $open();
                $cur['nodes'][] = ['t' => 'cms', 'block' => $b];

                continue;
            }
            $type = $b['type'];

            if ($type === 'rich_text') {
                $html = self::html((string) ($b['html'] ?? ''));
                $heading = is_array($b['heading'] ?? null) ? trim((string) ($b['heading']['text'] ?? '')) : '';
                if ($heading === '') {
                    if ($html === '') {
                        continue;
                    }
                    $next = $blocks[$i + 1] ?? null;
                    $text = trim(html_entity_decode(strip_tags($html)));
                    $isKicker = ($next['type'] ?? null) === 'rich_text' && ! empty($next['heading']['text']) && ! isset($next['data'])
                        && mb_strlen($text) <= 40 && substr_count($html, '<p') <= 1 && ! str_contains($html, '<a ');
                    if ($isKicker) {
                        if (self::key($text) !== $h1 && self::key($text) !== self::key((string) $next['heading']['text'])) {
                            $kicker = $text;
                        }

                        continue;
                    }
                    if (! $h1Used && $h1 !== '' && self::key($text) === $h1) {
                        continue; // the page heading repeated as a plain line
                    }
                    $cur ??= $open();
                    $cur['nodes'][] = ['t' => 'html', 'html' => $html];

                    continue;
                }
                $flush();
                $level = (int) ($b['heading']['level'] ?? 2);
                if (! $h1Used && $h1 !== '' && self::key($heading) === $h1) {
                    $h1Used = true;          // shown once, as the page H1
                    $cur = $open(null, null);
                } else {
                    $cur = $open(['tag' => 'h'.max(2, min(4, $level)), 'text' => $heading], $kicker);
                }
                $kicker = null;
                if ($html !== '') {
                    $cur['nodes'][] = ['t' => 'html', 'html' => $html];
                }

                continue;
            }

            if ($type === 'gallery') {
                $images = [];
                foreach ((array) ($b['images'] ?? []) as $im) {
                    $m = isset($im['media_id']) ? $media->get($im['media_id']) : null;
                    if ($m && in_array($m->kind, ['image', 'plan'], true)) {
                        $images[] = Img::fromMedia($m, $m->kind === 'plan' ? 'plan' : 'gallery', $im['alt'] ?? null, $im['caption'] ?? null);
                    }
                }
                if (! $images) {
                    continue;
                }
                if ($cur && ! $cur['heading'] && $cur['nodes']) {
                    $flush(); // a headless run (old slider): every picture starts its own slide
                }
                $cur ??= $open();
                $cur['nodes'][] = ['t' => 'gallery', 'images' => $images];

                continue;
            }

            $cur ??= $open();
            if ($type === 'cta') {
                if (! empty($b['form'])) {
                    $cur['nodes'][] = ['t' => 'form'];
                } elseif (($href = self::href((string) ($b['url'] ?? $b['raw_href'] ?? ''))) && trim((string) ($b['label'] ?? '')) !== '') {
                    $cur['nodes'][] = ['t' => 'cta', 'label' => trim((string) $b['label']), 'url' => $href, 'external' => str_starts_with($href, 'http')];
                }
            } elseif ($type === 'price_note') {
                $cur['nodes'][] = ['t' => 'price', 'raw' => trim((string) ($b['raw'] ?? '')), 'approved' => ($b['amount_minor'] ?? null) !== null && empty($b['ambiguity'])];
            } elseif ($type === 'video') {
                $m = isset($b['media_id']) ? $media->get($b['media_id']) : null;
                if ($m && $m->kind === 'video') {
                    $cur['nodes'][] = ['t' => 'video', 'src' => $m->url(), 'poster' => $m->poster?->url(), 'title' => (string) ($m->t('caption') ?: '')];
                }
            } elseif ($type === 'embed') {
                $provider = (string) ($b['provider'] ?? '');
                if (($b['via'] ?? null) === 'script' && isset(self::SCRIPT_EMBEDS[$provider]) && ($b['src'] ?? null) === self::SCRIPT_EMBEDS[$provider]) {
                    $attrs = array_filter((array) ($b['attrs'] ?? []), fn ($v, $k) => is_string($v) && preg_match('/^data-[a-z-]+$/', (string) $k), ARRAY_FILTER_USE_BOTH);
                    $cur['nodes'][] = ['t' => 'script_embed', 'provider' => $provider, 'src' => self::SCRIPT_EMBEDS[$provider], 'attrs' => $attrs,
                        'link' => isset($attrs['data-short']) ? 'https://app.cloudpano.com/tours/'.rawurlencode(strtok($attrs['data-short'], '?')) : null];
                }
            }
        }
        $flush();

        return self::layout($sections);
    }

    /**
     * Enabled blocks in one working shape. Imported blocks are flat; the CMS wraps them as {type, enabled, data, source}.
     * An imported block the editors have not touched is read from its original (`source`, nothing lost: heading level, alt,
     * tour attributes); an edited one is read from `data`. Blocks with no flat equivalent stay in the contract shape.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function flatten(array $blocks): array
    {
        $registry = BlockRegistry::class;
        $out = [];
        foreach ($blocks as $b) {
            if (! is_array($b) || ! isset($b['type']) || ! ($b['enabled'] ?? true)) {
                continue;
            }
            if (! is_array($b['data'] ?? null)) {
                $out[] = $b; // flat (import)

                continue;
            }
            $d = $b['data'];
            $src = is_array($b['source'] ?? null) ? $b['source'] : null;
            if ($src && isset($src['type']) && class_exists($registry) && $registry::fromImport($src)['data'] == $registry::normalize([$b])[0]['data']) {
                $out[] = $src;

                continue;
            }
            switch ($b['type']) {
                case 'rich_text':
                    $html = (string) ($d['html'] ?? '');
                    $flat = ['type' => 'rich_text', 'html' => $html];
                    if (preg_match('#^\s*<h([2-4])>(.*?)</h\1>#su', $html, $m)) {
                        $flat = ['type' => 'rich_text', 'heading' => ['level' => (int) $m[1], 'text' => html_entity_decode(strip_tags($m[2]))], 'html' => substr($html, strlen($m[0]))];
                    }
                    $out[] = $flat;
                    break;
                case 'gallery':
                    $out[] = ['type' => 'gallery', 'images' => array_map(fn ($id) => ['media_id' => $id], (array) ($d['media_ids'] ?? []))];
                    break;
                case 'cta':
                    $label = trim((string) ($d['button_label'] ?? ''));
                    $plain = trim((string) ($d['text'] ?? '')) === '' && in_array(trim((string) ($d['title'] ?? '')), ['', $label], true);
                    $out[] = $plain ? ['type' => 'cta', 'label' => $label, 'url' => (string) ($d['button_url'] ?? '')] : $b;
                    break;
                case 'form':
                    $out[] = ($d['form'] ?? 'contact') === 'contact' ? ['type' => 'cta', 'form' => true] : $b;
                    break;
                case 'price_note':
                    $out[] = ['type' => 'price_note', 'raw' => (string) ($d['text'] ?? '')];
                    break;
                case 'video':
                    $out[] = ! empty($d['media_id']) && empty($d['embed_url']) ? ['type' => 'video', 'media_id' => $d['media_id']] : $b;
                    break;
                default:
                    $out[] = $b;
            }
        }

        return $out;
    }

    /** One picture + text = a row; a lone picture before a headed section becomes that section's picture. */
    private static function layout(array $sections): array
    {
        $out = [];
        $pending = null;
        foreach ($sections as $s) {
            $galleries = array_values(array_filter($s['nodes'], fn ($n) => $n['t'] === 'gallery'));
            $others = array_values(array_filter($s['nodes'], fn ($n) => $n['t'] !== 'gallery'));
            $single = count($galleries) === 1 && count($galleries[0]['images']) === 1;
            if ($single && ! $others && ! $s['heading']) {
                if ($pending) {
                    $out[] = $pending;
                }
                $pending = $s;

                continue;
            }
            if ($single && ($others || $s['heading'])) {
                $s['figure'] = $galleries[0]['images'][0];
                $s['figureFirst'] = ! $s['heading'] && ($s['nodes'][0]['t'] ?? null) === 'gallery';
                $s['nodes'] = $others;
            } elseif ($pending && $s['heading'] && ! $galleries) {
                $s['figure'] = $pending['nodes'][0]['images'][0];
                $s['figureFirst'] = true;
                $pending = null;
            }
            if ($pending) {
                $out[] = $pending;
                $pending = null;
            }
            $out[] = $s;
        }
        if ($pending) {
            $out[] = $pending;
        }

        return $out;
    }

    /** @return Collection<int,Img> every gallery picture of the block list, in order */
    public static function images(array $sections): Collection
    {
        $out = collect();
        foreach ($sections as $s) {
            if ($s['figure'] && $s['figureFirst']) {
                $out->push($s['figure']);
            }
            foreach ($s['nodes'] as $n) {
                if ($n['t'] === 'gallery') {
                    $out = $out->concat($n['images']);
                }
            }
            if ($s['figure'] && ! $s['figureFirst']) {
                $out->push($s['figure']);
            }
        }

        return $out;
    }

    /**
     * Model page: the pictures live in one gallery and the tours/films in one strip under it, so the text sections keep only
     * text. A picture that is NOT in the model's gallery (added later in the CMS) stays where the editor put it.
     *
     * @param  string[]  $galleryKeys  library paths already shown in the page gallery
     * @return array{0:array,1:array<int,array<string,mixed>>} text sections, tour/film nodes
     */
    public static function separateMedia(array $sections, array $galleryKeys): array
    {
        $text = [];
        $tours = [];
        foreach ($sections as $s) {
            if ($s['figure'] && in_array($s['figure']->key, $galleryKeys, true)) {
                $s['figure'] = null;
                $s['figureFirst'] = false;
            }
            $nodes = [];
            foreach ($s['nodes'] as $n) {
                if (in_array($n['t'], ['video', 'script_embed'], true)) {
                    $tours[] = $n;

                    continue;
                }
                if ($n['t'] === 'gallery') {
                    $n['images'] = array_values(array_filter($n['images'], fn (Img $i) => ! in_array($i->key, $galleryKeys, true)));
                    if (! $n['images']) {
                        continue;
                    }
                }
                $nodes[] = $n;
            }
            $s['nodes'] = $nodes;
            if ($s['nodes'] || $s['figure']) {
                $text[] = $s;
            }
        }

        return [$text, $tours];
    }

    /** Plain text of one section, shortened at a word: the line under a model's name in the category list. */
    public static function excerpt(array $section, int $limit = 170): string
    {
        foreach ($section['nodes'] as $n) {
            if ($n['t'] === 'html') {
                $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], ' ', $n['html'])), ENT_QUOTES | ENT_HTML5)));
                if ($text !== '') {
                    return Str::limit($text, $limit, '…', true);
                }
            }
        }

        return '';
    }

    /** True when the raw price string is already part of the visible text (then the price block is not repeated). */
    public static function mentions(array $sections, string $needle): bool
    {
        foreach ($sections as $s) {
            foreach ($s['nodes'] as $n) {
                if ($n['t'] === 'html' && $needle !== '' && str_contains(html_entity_decode(strip_tags($n['html'])), rtrim($needle, '*'))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Paths (without slashes) of the internal links used by call-to-action buttons. */
    public static function linkedPaths(array $sections): array
    {
        $out = [];
        foreach ($sections as $s) {
            foreach ($s['nodes'] as $n) {
                if ($n['t'] === 'cta' && ! $n['external'] && str_starts_with($n['url'], '/')) {
                    $out[] = trim(parse_url($n['url'], PHP_URL_PATH) ?: '', '/');
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Old-site absolute links become local paths; a link to a page that does not exist here is dropped. */
    public static function href(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^(tel:\+?[0-9 ]+|mailto:[^\s<>"]+)$#i', $url)) {
            return $url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && ! in_array(strtolower($host), self::OLD_HOSTS, true)) {
            return preg_match('#^https?://#i', $url) ? $url : null;
        }
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        if (str_starts_with($path, '/wp-content/') || preg_match('#\.[a-z0-9]{2,5}$#i', $path)) {
            return null; // files of the old site are served from Media, never hot-linked
        }
        $path = rtrim($path, '/').'/';

        return self::exists($path) ? ($path === '//' ? '/' : $path) : null;
    }

    private static array $known = [];

    private static function exists(string $path): bool
    {
        $p = trim($path, '/');

        return self::$known[app()->getLocale().'|'.$p] ??= (function () use ($p) {
            $locale = app()->getLocale();
            if ($locale !== 'ro' && str_starts_with($p.'/', $locale.'/')) {
                $rest = trim(substr($p, strlen($locale)), '/');
            } else {
                $rest = $p;
            }
            foreach (array_keys(Urls::SYSTEM) as $name) {
                if (trim((string) Urls::system($name, $locale), '/') === $p || (Urls::SYSTEM[$name]['ro'] ?? null) === $rest) {
                    return true;
                }
            }

            return app(Resolver::class)->resolve($rest, $locale) !== null || app(Resolver::class)->resolve($rest, 'ro') !== null;
        })();
    }

    public static function flush(): void
    {
        self::$known = [];
    }

    /** Sanitised HTML with old-site links made local and builder placeholders (slide counters) removed. */
    private static function html(string $html): string
    {
        if ($html === '') {
            return '';
        }
        $html = preg_replace('#<p>\s*(?:[^<]*\{\{[^<]*|0?\d{1,2})\s*</p>#u', '', $html);
        $html = class_exists(HtmlSanitizer::class) ? HtmlSanitizer::clean($html) : e(strip_tags($html));
        $html = preg_replace_callback('#href="(https?://(?:www\.)?podreg\.ro[^"]*)"#i', function ($m) {
            $local = self::href(html_entity_decode($m[1]));

            return $local ? 'href="'.e($local).'"' : 'href="'.e($m[1]).'" rel="nofollow"';
        }, $html);

        return trim((string) $html);
    }

    private static function media(array $blocks): Collection
    {
        $ids = [];
        foreach ($blocks as $b) {
            foreach ((array) ($b['images'] ?? []) as $im) {
                $ids[] = $im['media_id'] ?? null;
            }
            $ids[] = $b['media_id'] ?? null;
        }
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids ? Media::query()->with('poster')->whereIn('id', $ids)->get()->keyBy('id') : collect();
    }

    /** Comparison key: letters and digits only, lower case, no diacritics noise. */
    public static function key(string $s): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', html_entity_decode($s)));
    }
}
