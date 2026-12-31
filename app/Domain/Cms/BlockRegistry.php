<?php

namespace App\Domain\Cms;

use App\Models\Media;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * SINGLE SOURCE of content block types (shared with the public renderer and the importer).
 *
 * Storage contract — `blocks` column is JSON per locale:
 *   {"ro": [ {"type": "rich_text", "enabled": true, "data": {"html": "<p>…</p>"}}, … ], "en": [...]}
 * Disabling a block (`enabled: false`) hides it publicly but NEVER deletes its data.
 * See docs/CMS-BLOCURI.md.
 */
final class BlockRegistry
{
    public const EMBED_PROVIDERS = ['youtube', 'vimeo', 'facebook'];

    public const FORMS = ['contact' => 'Formular de contact', 'model' => 'Cerere pentru model', 'logistics' => 'Întrebare despre livrare'];

    public const GALLERY_LAYOUTS = ['grid' => 'Grilă', 'carousel' => 'Carusel', 'masonry' => 'Mozaic'];

    public const CTA_STYLES = ['primary' => 'Principal', 'secondary' => 'Secundar'];

    /** @return array<string, array{label:string, icon:string, rules:array<string, mixed>}> */
    public static function definitions(): array
    {
        return [
            'rich_text' => ['label' => 'Text', 'icon' => 'heroicon-o-bars-3-bottom-left', 'rules' => [
                'html' => ['required', 'string', 'max:100000'],
            ]],
            'gallery' => ['label' => 'Galerie foto', 'icon' => 'heroicon-o-photo', 'rules' => [
                'media_ids' => ['required', 'array', 'min:1', 'max:60'],
                'media_ids.*' => ['integer', 'exists:media,id'],
                'layout' => ['required', 'in:'.implode(',', array_keys(self::GALLERY_LAYOUTS))],
            ]],
            'specs_table' => ['label' => 'Tabel date tehnice', 'icon' => 'heroicon-o-list-bullet', 'rules' => [
                'rows' => ['required', 'array', 'min:1', 'max:80'],
                'rows.*' => ['array', 'size:2'],
                'rows.*.0' => ['required', 'string', 'max:190'],
                'rows.*.1' => ['required', 'string', 'max:500'],
            ]],
            'table' => ['label' => 'Tabel', 'icon' => 'heroicon-o-table-cells', 'rules' => [
                'head' => ['present', 'array', 'max:12'],
                'head.*' => ['nullable', 'string', 'max:190'],
                'rows' => ['required', 'array', 'min:1', 'max:200'],
                'rows.*' => ['array', 'max:12'],
                'rows.*.*' => ['nullable', 'string', 'max:500'],
            ]],
            'faq' => ['label' => 'Întrebări frecvente', 'icon' => 'heroicon-o-question-mark-circle', 'rules' => [
                'items' => ['required', 'array', 'min:1', 'max:40'],
                'items.*.q' => ['required', 'string', 'max:300'],
                'items.*.a' => ['required', 'string', 'max:20000'],
            ]],
            'cta' => ['label' => 'Îndemn (CTA)', 'icon' => 'heroicon-o-cursor-arrow-rays', 'rules' => [
                'title' => ['required', 'string', 'max:190'],
                'text' => ['nullable', 'string', 'max:1000'],
                'button_label' => ['required', 'string', 'max:80'],
                'button_url' => ['required', 'string', 'max:500'],
                'style' => ['required', 'in:'.implode(',', array_keys(self::CTA_STYLES))],
            ]],
            'video' => ['label' => 'Video', 'icon' => 'heroicon-o-play-circle', 'rules' => [
                'media_id' => ['nullable', 'integer', 'exists:media,id', 'required_without:embed_url'],
                'embed_url' => ['nullable', 'string', 'max:500', 'required_without:media_id'],
                'poster_media_id' => ['nullable', 'integer', 'exists:media,id'],
                'title' => ['nullable', 'string', 'max:190'],
            ]],
            'embed' => ['label' => 'Conținut încorporat (YouTube, Vimeo, Facebook)', 'icon' => 'heroicon-o-code-bracket-square', 'rules' => [
                'provider' => ['required', 'in:'.implode(',', self::EMBED_PROVIDERS)],
                'url' => ['required', 'string', 'max:500'],
            ]],
            'reviews' => ['label' => 'Recenzii', 'icon' => 'heroicon-o-chat-bubble-left-right', 'rules' => [
                'review_ids' => ['required', 'array', 'min:1', 'max:30'],
                'review_ids.*' => ['integer', 'exists:reviews,id'],
            ]],
            'banner' => ['label' => 'Banner', 'icon' => 'heroicon-o-megaphone', 'rules' => [
                'title' => ['required', 'string', 'max:190'],
                'text' => ['nullable', 'string', 'max:1000'],
                'media_id' => ['nullable', 'integer', 'exists:media,id'],
                'link' => ['nullable', 'string', 'max:500'],
            ]],
            'price_note' => ['label' => 'Notă despre preț', 'icon' => 'heroicon-o-banknotes', 'rules' => [
                'text' => ['required', 'string', 'max:2000'],
            ]],
            'form' => ['label' => 'Formular', 'icon' => 'heroicon-o-envelope', 'rules' => [
                'form' => ['required', 'in:'.implode(',', array_keys(self::FORMS))],
            ]],
        ];
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(self::definitions());
    }

    public static function label(string $type): string
    {
        return self::definitions()[$type]['label'] ?? $type;
    }

    /**
     * Normalize + sanitize one locale's block list for storage. Unknown types are dropped,
     * unknown data keys are dropped, HTML is sanitized, plain-text fields are stripped of tags.
     *
     * @param  array<int, mixed>|null  $blocks
     * @return list<array{type:string, enabled:bool, data:array<string, mixed>}>
     */
    public static function normalize(?array $blocks): array
    {
        $out = [];
        foreach ($blocks ?? [] as $block) {
            if (! is_array($block) || ! isset($block['type']) || ! is_string($block['type'])) {
                continue;
            }
            if (! is_array($block['data'] ?? null) && ! array_key_exists('enabled', $block)) {
                // block written by the site import (flat shape): convert, keeping the imported block verbatim in `source`
                $block = self::fromImport($block);
            }
            if (! array_key_exists($block['type'], self::definitions())) {
                continue;
            }
            $normalized = [
                'type' => $block['type'],
                'enabled' => (bool) ($block['enabled'] ?? true),
                'data' => self::normalizeData($block['type'], is_array($block['data'] ?? null) ? $block['data'] : []),
            ];
            if (is_array($block['source'] ?? null) && $block['source'] !== []) {
                $normalized['source'] = $block['source']; // imported original, never rendered, never modified
            }
            $out[] = $normalized;
        }

        return $out;
    }

    /**
     * Convert a block in the importer's flat shape (`{type, html, heading…}`) to the contract shape.
     * Nothing is thrown away: the imported block is kept under `source`. A block that cannot be
     * displayed as imported (no downloaded photo, provider not allowed…) is kept but switched off.
     *
     * @param  array<string, mixed>  $b
     * @return array{type:string, enabled:bool, data:array<string, mixed>, source:array<string, mixed>}
     */
    public static function fromImport(array $b): array
    {
        $str = fn ($v): string => is_scalar($v) ? (string) $v : '';
        $type = (string) $b['type'];
        $data = [];
        switch ($type) {
            case 'rich_text':
                $html = '';
                if ($str($b['eyebrow'] ?? '') !== '' && isset($b['heading'])) {
                    $html .= '<p>'.e($str($b['eyebrow'])).'</p>';
                }
                if (is_array($b['heading'] ?? null) && $str($b['heading']['text'] ?? '') !== '') {
                    $level = max(2, min(4, (int) ($b['heading']['level'] ?? 2)));
                    $html .= "<h{$level}>".e($str($b['heading']['text']))."</h{$level}>";
                }
                $data = ['html' => $html.$str($b['html'] ?? '')];
                break;
            case 'gallery':
                $ids = [];
                foreach (is_array($b['images'] ?? null) ? $b['images'] : [] as $image) {
                    if (is_array($image) && ! empty($image['media_id'])) {
                        $ids[] = (int) $image['media_id'];
                    }
                }
                $data = ['media_ids' => $ids ?: (is_array($b['media_ids'] ?? null) ? $b['media_ids'] : []), 'layout' => $b['layout'] ?? 'grid'];
                break;
            case 'specs_table':
                $rows = array_values(array_filter(is_array($b['rows'] ?? null) ? $b['rows'] : [], 'is_array'));
                $widest = $rows ? max(array_map('count', $rows)) : 0;
                if ($widest > 2) {
                    $type = 'table'; // more than label + value: a plain table keeps every column
                    $data = ['head' => [], 'rows' => array_map('array_values', $rows)];
                } else {
                    $data = ['rows' => array_map(fn ($r) => [array_values($r)[0] ?? '', array_values($r)[1] ?? ''], $rows)];
                }
                break;
            case 'faq':
                $data = ['items' => array_map(fn ($it) => [
                    'q' => $str($it['q'] ?? $it['question'] ?? ''), 'a' => $str($it['a'] ?? $it['answer'] ?? ''),
                ], array_values(array_filter(is_array($b['items'] ?? null) ? $b['items'] : [], 'is_array')))];
                break;
            case 'cta':
                if (! empty($b['form'])) {
                    $type = 'form';
                    $data = ['form' => 'contact'];
                } else {
                    $label = $str($b['label'] ?? $b['button_label'] ?? '');
                    $data = ['title' => $str($b['title'] ?? '') ?: $label, 'text' => $b['text'] ?? null, 'button_label' => $label,
                        'button_url' => $str($b['url'] ?? $b['button_url'] ?? ''), 'style' => 'primary'];
                }
                break;
            case 'video':
                $self = ($b['provider'] ?? null) === 'self' || ! empty($b['media_id']);
                $data = ['media_id' => $b['media_id'] ?? null, 'embed_url' => $self ? null : $str($b['url'] ?? ''), 'poster_media_id' => $b['poster_media_id'] ?? null,
                    'title' => $str($b['title'] ?? '')];
                break;
            case 'embed':
                $url = $str($b['src'] ?? $b['url'] ?? '');
                $data = ['provider' => self::detectProvider($url), 'url' => $url];
                break;
            case 'price_note':
                $data = ['text' => $str($b['text'] ?? $b['raw'] ?? '')];
                break;
            default:
                if (array_key_exists($type, self::definitions())) {
                    $data = array_diff_key($b, ['type' => 1]);
                } else {
                    $type = 'rich_text'; // unknown imported block: kept (switched off) so nothing is lost
                    $data = ['html' => ''];
                }
        }
        $block = ['type' => $type, 'enabled' => true, 'data' => self::normalizeData($type, $data), 'source' => $b];
        if (self::validate([$block]) !== []) {
            $block['enabled'] = false;
        }

        return $block;
    }

    /**
     * Validate one locale's block list. Disabled blocks are validated too only when they are being
     * enabled; a disabled block may stay incomplete (it is not rendered).
     *
     * @return array<string, list<string>> errors keyed by "index.field"
     */
    public static function validate(array $blocks): array
    {
        $errors = [];
        foreach (array_values($blocks) as $i => $block) {
            $type = $block['type'] ?? null;
            if (! is_string($type) || ! array_key_exists($type, self::definitions())) {
                $errors["{$i}.type"][] = 'Tip de bloc necunoscut.';

                continue;
            }
            if (! ($block['enabled'] ?? true)) {
                continue;
            }
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $v = Validator::make($data, self::definitions()[$type]['rules']);
            foreach ($v->errors()->messages() as $field => $messages) {
                $errors["{$i}.{$field}"] = array_map(fn ($m) => self::label($type).': '.$m, $messages);
            }
            foreach (self::extraErrors($type, $data) as $field => $message) {
                $errors["{$i}.{$field}"][] = self::label($type).': '.$message;
            }
        }

        return $errors;
    }

    /** @throws ValidationException */
    public static function assertValid(array $blocks, string $errorKey = 'blocks'): void
    {
        $errors = self::validate($blocks);
        if ($errors !== []) {
            throw ValidationException::withMessages([$errorKey => array_merge(...array_values($errors))]);
        }
    }

    /**
     * Canonical iframe src for an allowed provider, or null when the URL is not from that provider.
     * The public renderer must use ONLY this value for iframes.
     */
    public static function embedSrc(string $provider, ?string $url): ?string
    {
        $url = trim((string) $url);
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true) || empty($parts['host'])) {
            return null;
        }
        $host = preg_replace('/^(www\.|m\.)/', '', strtolower($parts['host']));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        switch ($provider) {
            case 'youtube':
                $id = null;
                if ($host === 'youtu.be') {
                    $id = trim($path, '/');
                } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
                    if (preg_match('#^/(embed|shorts|live)/([A-Za-z0-9_-]{6,20})#', $path, $m)) {
                        $id = $m[2];
                    } elseif ($path === '/watch') {
                        $id = is_string($query['v'] ?? null) ? $query['v'] : null;
                    }
                }

                return $id && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id) ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
            case 'vimeo':
                if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(\d{5,12})(?:/|$)#', $path, $m)) {
                    return 'https://player.vimeo.com/video/'.$m[1];
                }

                return null;
            case 'facebook':
                if (in_array($host, ['facebook.com', 'fb.watch'], true) && ($host === 'fb.watch' || preg_match('#/(videos|watch|reel)(/|$)#', $path) || $path === '/watch/')) {
                    return 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($url).'&show_text=false';
                }

                return null;
        }

        return null;
    }

    /** Guess provider from URL (used by the video block's `embed_url`). */
    public static function detectProvider(?string $url): ?string
    {
        foreach (self::EMBED_PROVIDERS as $p) {
            if (self::embedSrc($p, $url) !== null) {
                return $p;
            }
        }

        return null;
    }

    /** Media ids referenced by a locale's block list (for "unde e folosită"). */
    public static function mediaIds(?array $blocks): array
    {
        $ids = [];
        foreach ($blocks ?? [] as $b) {
            $d = $b['data'] ?? [];
            foreach (['media_id', 'poster_media_id'] as $k) {
                if (! empty($d[$k])) {
                    $ids[] = (int) $d[$k];
                }
            }
            foreach ($d['media_ids'] ?? [] as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<string, string> */
    private static function extraErrors(string $type, array $data): array
    {
        $e = [];
        if ($type === 'embed' && isset($data['provider'], $data['url']) && self::embedSrc((string) $data['provider'], (string) $data['url']) === null) {
            $e['url'] = 'Adresa nu aparține furnizorului ales (sunt permise doar YouTube, Vimeo și Facebook video).';
        }
        if ($type === 'video' && ! empty($data['embed_url']) && self::detectProvider((string) $data['embed_url']) === null) {
            $e['embed_url'] = 'Adresa video trebuie să fie de la YouTube, Vimeo sau Facebook.';
        }
        if ($type === 'video' && ! empty($data['media_id']) && empty($data['poster_media_id'])
            && ! Media::whereKey($data['media_id'])->whereNotNull('poster_media_id')->exists()) {
            $e['poster_media_id'] = 'Un fișier video propriu are nevoie de o imagine-poster.';
        }
        if ($type === 'cta' && ! empty($data['button_url']) && HtmlSanitizer::safeUrl((string) $data['button_url']) === null) {
            $e['button_url'] = 'Adresa butonului nu este validă.';
        }
        if ($type === 'banner' && ! empty($data['link']) && HtmlSanitizer::safeUrl((string) $data['link']) === null) {
            $e['link'] = 'Adresa linkului nu este validă.';
        }

        return $e;
    }

    private static function normalizeData(string $type, array $d): array
    {
        $text = fn ($v) => is_scalar($v) ? HtmlSanitizer::text((string) $v) : null;
        $ids = fn ($v) => array_values(array_unique(array_filter(array_map('intval', is_array($v) ? array_values($v) : []))));
        $id = fn ($v) => (is_numeric($v) && (int) $v > 0) ? (int) $v : null;
        $url = fn ($v) => is_scalar($v) ? HtmlSanitizer::safeUrl((string) $v) : null;

        return match ($type) {
            'rich_text' => ['html' => (function (string $html): string {
                $html = (string) HtmlSanitizer::clean($html);

                return trim(strip_tags($html, '<img><table><hr>')) === '' ? '' : $html; // "<p></p>" from an empty editor is no text
            })(is_scalar($d['html'] ?? null) ? (string) $d['html'] : '')],
            'gallery' => ['media_ids' => $ids($d['media_ids'] ?? []), 'layout' => array_key_exists((string) ($d['layout'] ?? ''), self::GALLERY_LAYOUTS) ? $d['layout'] : 'grid'],
            'specs_table' => ['rows' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) ? [$text(array_values($r)[0] ?? ''), $text(array_values($r)[1] ?? '')] : null,
                is_array($d['rows'] ?? null) ? $d['rows'] : [],
            ), fn ($r) => $r && ($r[0] !== '' || $r[1] !== '')))],
            'table' => [
                'head' => array_values(array_map($text, is_array($d['head'] ?? null) ? $d['head'] : [])),
                'rows' => array_values(array_filter(array_map(
                    fn ($r) => is_array($r) ? array_values(array_map($text, $r)) : null,
                    is_array($d['rows'] ?? null) ? $d['rows'] : [],
                ), fn ($r) => $r !== null && $r !== [])),
            ],
            'faq' => ['items' => array_values(array_filter(array_map(
                fn ($it) => is_array($it) ? ['q' => $text($it['q'] ?? ''), 'a' => HtmlSanitizer::clean(is_scalar($it['a'] ?? null) ? (string) $it['a'] : '')] : null,
                is_array($d['items'] ?? null) ? $d['items'] : [],
            )))],
            'cta' => ['title' => $text($d['title'] ?? ''), 'text' => $text($d['text'] ?? null), 'button_label' => $text($d['button_label'] ?? ''),
                'button_url' => $url($d['button_url'] ?? null), 'style' => array_key_exists((string) ($d['style'] ?? ''), self::CTA_STYLES) ? $d['style'] : 'primary'],
            'video' => ['media_id' => $id($d['media_id'] ?? null), 'embed_url' => $url($d['embed_url'] ?? null),
                'poster_media_id' => $id($d['poster_media_id'] ?? null), 'title' => $text($d['title'] ?? '')],
            'embed' => ['provider' => in_array($d['provider'] ?? null, self::EMBED_PROVIDERS, true) ? $d['provider'] : null, 'url' => $url($d['url'] ?? null)],
            'reviews' => ['review_ids' => $ids($d['review_ids'] ?? [])],
            'banner' => ['title' => $text($d['title'] ?? ''), 'text' => $text($d['text'] ?? null), 'media_id' => $id($d['media_id'] ?? null), 'link' => $url($d['link'] ?? null)],
            'price_note' => ['text' => $text($d['text'] ?? '')],
            'form' => ['form' => array_key_exists((string) ($d['form'] ?? ''), self::FORMS) ? $d['form'] : null],
        };
    }
}
