<?php

namespace App\Domain\Cms;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allowlist HTML sanitizer for editor content. Applied on SAVE (never trust stored HTML from the browser).
 * - unknown tags are unwrapped (their text is kept);
 * - dangerous tags are dropped together with their content;
 * - no style/class/on* attributes, no iframes (embeds go through the `embed` block with allowed providers);
 * - URLs limited to http(s), mailto, tel and site-relative paths.
 */
final class HtmlSanitizer
{
    /** tag => allowed attributes */
    /** tag => attributes allowed in addition to GLOBAL */
    private const ALLOWED = [
        'p' => [], 'br' => [], 'hr' => [], 'div' => [], 'span' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [], 'small' => [], 'mark' => [],
        'del' => [], 'ins' => [], 'abbr' => [], 'cite' => [], 'code' => [], 'pre' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'ul' => [], 'ol' => ['start', 'reversed', 'type'], 'li' => ['value'], 'dl' => [], 'dt' => [], 'dd' => [],
        'blockquote' => [], 'figure' => [], 'figcaption' => [],
        'a' => ['href', 'target', 'rel', 'download'],
        'img' => ['src', 'alt', 'width', 'height', 'loading', 'decoding', 'srcset', 'sizes'],
        'table' => [], 'caption' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'colgroup' => ['span'], 'col' => ['span'],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
    ];

    /** harmless presentation / language attributes kept on every allowed tag (imported content keeps its markup) */
    private const GLOBAL = ['class', 'id', 'title', 'lang', 'dir', 'style'];

    /** the only inline style kept (WordPress alignment); everything else in `style` is dropped */
    private const STYLE = '/^\s*text-align\s*:\s*(left|right|center|justify)\s*;?\s*$/i';

    private static bool $changed = false;

    /** removed together with everything inside */
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'applet', 'form', 'button', 'select', 'textarea',
        'svg', 'math', 'noscript', 'template', 'frameset', 'audio', 'video', 'canvas', 'head', 'title'];

    /** void elements: removed, never allowed to swallow what follows */
    private const VOID_DROP = ['embed', 'input', 'link', 'meta', 'base', 'source', 'frame', 'param', 'track'];

    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        // remove NULs and invalid control chars used to smuggle "java\0script:"
        $html = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $html) ?? '';

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="__root">'.$html.'</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__root');
        if (! $root) {
            foreach ($doc->getElementsByTagName('div') as $div) {
                if ($div->getAttribute('id') === '__root') {
                    $root = $div;
                    break;
                }
            }
        }
        if (! $root) {
            return e(strip_tags($html));
        }
        self::$changed = false;
        self::walk($root);
        if (! self::$changed && self::isStrictMarkup($html)) {
            // nothing had to be removed and the markup is unambiguous: keep the text byte for byte
            // (imported content must not be re-encoded just because somebody pressed "Salvează")
            return $html;
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /**
     * True when every tag in the string is a plainly written allowed tag (quoted attributes, no comments,
     * no stray "<"), so a browser cannot read it differently from the parser that just validated it.
     */
    private static function isStrictMarkup(string $html): bool
    {
        $rest = preg_replace('~</?[a-zA-Z][a-zA-Z0-9]*(?:\s+[a-zA-Z][a-zA-Z0-9:_-]*(?:\s*=\s*(?:"[^"<>]*"|\'[^\'<>]*\'))?)*\s*/?>~', '', $html, -1, $count);
        if ($rest === null || str_contains($rest, '<') || str_contains($rest, '>')) {
            return false;
        }
        preg_match_all('~</?([a-zA-Z][a-zA-Z0-9]*)~', $html, $m);
        foreach (array_unique(array_map('strtolower', $m[1])) as $tag) {
            if (! array_key_exists($tag, self::ALLOWED)) {
                return false;
            }
        }

        return true;
    }

    /** Plain text only (titles, labels, alt). */
    public static function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return trim(html_entity_decode(strip_tags(preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $value) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Is this URL safe to store in href/src/button_url? */
    public static function safeUrl(?string $url, bool $allowMail = true): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $probe = strtolower(preg_replace('/[\s\x00-\x1F]+/u', '', $url) ?? '');
        if (str_starts_with($probe, '//')) {
            return null; // protocol-relative: ambiguous
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/', $probe)) {
            $ok = str_starts_with($probe, 'http://') || str_starts_with($probe, 'https://')
                || ($allowMail && (str_starts_with($probe, 'mailto:') || str_starts_with($probe, 'tel:')));

            return $ok ? $url : null;
        }

        return $url; // relative path, #anchor, ?query
    }

    private static function walk(DOMNode $node): void
    {
        // iterate over a static copy: we mutate the tree
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                self::$changed = true;
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, self::VOID_DROP, true)) {
                self::$changed = true;
                // void in HTML5 but libxml may nest the following siblings inside: keep them, drop the element
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                self::walk($node);

                return;
            }
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                self::$changed = true;
                $node->removeChild($child);

                continue;
            }
            self::walk($child);
            if (! array_key_exists($tag, self::ALLOWED)) {
                self::$changed = true;
                // unwrap: keep (already sanitized) children
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }
            self::cleanAttributes($child, $tag);
        }
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        $allowed = array_merge(self::ALLOWED[$tag], self::GLOBAL);
        $drop = function (string $name) use ($el): void {
            self::$changed = true;
            $el->removeAttribute($name);
        };
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->nodeName);
            $value = (string) $attr->nodeValue;
            if (! in_array($name, $allowed, true)) {
                $drop($attr->nodeName);

                continue;
            }
            $ok = match ($name) {
                'href', 'src' => self::safeUrl($value, allowMail: $name === 'href') !== null,
                'srcset' => self::safeSrcset($value),
                'width', 'height', 'colspan', 'rowspan', 'start', 'span', 'value' => ctype_digit($value),
                'target' => $value === '_blank',
                'loading' => in_array($value, ['lazy', 'eager'], true),
                'decoding' => in_array($value, ['async', 'sync', 'auto'], true),
                'style' => preg_match(self::STYLE, $value) === 1,
                'id' => preg_match('/^[A-Za-z][A-Za-z0-9_:.-]{0,80}$/', $value) === 1 && ! str_starts_with($value, '__'),
                'class' => preg_match('/^[A-Za-z0-9 _:-]{0,300}$/', $value) === 1,
                'rel' => preg_match('/^[a-z ]{0,80}$/i', $value) === 1,
                'dir' => in_array(strtolower($value), ['ltr', 'rtl', 'auto'], true),
                'type' => in_array($value, ['1', 'a', 'A', 'i', 'I'], true),
                default => true,
            };
            if (! $ok) {
                $drop($attr->nodeName);
            }
        }
        if ($tag === 'a' && $el->getAttribute('target') === '_blank' && ! str_contains(strtolower($el->getAttribute('rel')), 'noopener')) {
            self::$changed = true;
            $el->setAttribute('rel', trim($el->getAttribute('rel').' noopener noreferrer'));
        }
        if ($tag === 'img' && ! $el->hasAttribute('src')) {
            self::$changed = true;
            $el->parentNode?->removeChild($el);
        }
    }

    private static function safeSrcset(string $value): bool
    {
        foreach (explode(',', $value) as $candidate) {
            $parts = preg_split('/\s+/', trim($candidate)) ?: [];
            if (($parts[0] ?? '') === '' || self::safeUrl($parts[0], allowMail: false) === null || count($parts) > 2
                || (isset($parts[1]) && ! preg_match('/^\d+(\.\d+)?[wx]$/', $parts[1]))) {
                return false;
            }
        }

        return true;
    }
}
