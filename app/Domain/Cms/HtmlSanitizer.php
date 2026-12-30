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
    private const ALLOWED = [
        'p' => [], 'br' => [], 'hr' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [], 'small' => [], 'mark' => [],
        'h2' => [], 'h3' => [], 'h4' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [],
        'blockquote' => [], 'figure' => [], 'figcaption' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
        'span' => [],
    ];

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
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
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
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, self::VOID_DROP, true)) {
                // void in HTML5 but libxml may nest the following siblings inside: keep them, drop the element
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                self::walk($node);

                return;
            }
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);

                continue;
            }
            self::walk($child);
            if (! array_key_exists($tag, self::ALLOWED)) {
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
        $allowed = self::ALLOWED[$tag];
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->nodeName);
            if (! in_array($name, $allowed, true)) {
                $el->removeAttribute($attr->nodeName);

                continue;
            }
            if (in_array($name, ['href', 'src'], true)) {
                $safe = self::safeUrl($attr->nodeValue, allowMail: $name === 'href');
                if ($safe === null) {
                    $el->removeAttribute($attr->nodeName);
                } else {
                    $el->setAttribute($name, $safe);
                }
            }
            if (in_array($name, ['width', 'height', 'colspan', 'rowspan', 'start'], true) && ! ctype_digit((string) $attr->nodeValue)) {
                $el->removeAttribute($attr->nodeName);
            }
            if ($name === 'target' && $attr->nodeValue !== '_blank') {
                $el->removeAttribute($attr->nodeName);
            }
            if ($name === 'loading' && ! in_array($attr->nodeValue, ['lazy', 'eager'], true)) {
                $el->removeAttribute($attr->nodeName);
            }
        }
        if ($tag === 'a') {
            if ($el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', 'noopener noreferrer');
            } elseif ($el->hasAttribute('rel')) {
                $el->setAttribute('rel', 'noopener noreferrer');
            }
        }
        if ($tag === 'img' && ! $el->hasAttribute('src')) {
            $el->parentNode?->removeChild($el);
        }
    }
}
