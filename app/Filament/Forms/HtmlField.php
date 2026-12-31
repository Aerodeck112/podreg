<?php

namespace App\Filament\Forms;

use DOMDocument;
use DOMElement;
use DOMNode;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Tiptap\Editor;

/**
 * Formatted text that must survive editing unchanged ("datele identic cum sunt pe site").
 *
 * The visual editor rewrites HTML it loads (drops figures, captions, classes…). So:
 *  - text the visual editor can hold completely is edited visually, and an untouched save keeps the
 *    stored string byte for byte (see unchanged());
 *  - text it would damage (imported tables with captions, images in figures…) is edited as HTML source,
 *    in a plain textarea, where nothing is rewritten.
 *
 * State: "{name}" for the visual editor, "{name}_source" for the textarea, "{name}_mode" = 'source'|'visual'.
 */
final class HtmlField
{
    public const SOURCE_HELP = 'Text preluat de pe site, păstrat exact așa cum este (tabele, imagini, legende). Se editează ca HTML, ca editorul vizual să nu-i schimbe structura.';

    /** @var array<string, string> */
    private static array $roundTrips = [];

    public static function visual(string $name, array $toolbar, string $modePath): RichEditor
    {
        return RichEditor::make($name)->toolbarButtons($toolbar)
            ->visible(fn (Get $get): bool => $get($modePath) !== 'source');
    }

    public static function source(string $name, string $modePath): Textarea
    {
        return Textarea::make($name)->rows(14)->autosize()
            ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8125rem; line-height: 1.5;'])
            ->helperText(self::SOURCE_HELP)
            ->visible(fn (Get $get): bool => $get($modePath) === 'source');
    }

    /** Would the visual editor lose something from this text? */
    public static function needsSource(?string $html): bool
    {
        if (blank($html)) {
            return false;
        }

        return self::canonical(self::roundTrip($html)) !== self::canonical($html);
    }

    /** Is the editor's output the same content as what is stored (only re-encoded)? */
    public static function unchanged(?string $incoming, ?string $stored): bool
    {
        if (blank($stored) || blank($incoming)) {
            return false;
        }

        return $incoming === $stored || self::canonical($incoming) === self::canonical($stored);
    }

    /** What the visual editor makes of a text when it loads and saves it. */
    public static function roundTrip(string $html): string
    {
        return self::$roundTrips[md5($html)] ??= (function () use ($html): string {
            try {
                return (string) app(Editor::class, ['configuration' => RichContentRenderer::make()->getTipTapPhpConfiguration()])->setContent($html)->getHTML();
            } catch (\Throwable) {
                return ''; // cannot tell => treat as "would be damaged" => source mode
            }
        })();
    }

    /** Structure + text, without presentation details: tags (b=strong, i=em), meaningful attributes, collapsed text. */
    public static function canonical(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $body = $doc->getElementsByTagName('body')->item(0);

        return $body ? self::walk($body) : '';
    }

    private static function walk(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $child->nodeValue) ?? '');
                $out .= $text === '' ? '' : '|'.$text;

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = ['b' => 'strong', 'i' => 'em'][strtolower($child->nodeName)] ?? strtolower($child->nodeName);
            $inner = self::walk($child);
            if ($inner === '' && in_array($tag, ['p', 'span', 'div'], true)) {
                continue; // empty wrappers carry no content
            }
            $attrs = '';
            foreach (['href', 'src', 'alt', 'target', 'colspan', 'rowspan', 'start'] as $name) {
                if ($child->hasAttribute($name) && ! in_array([$name, $child->getAttribute($name)], [['colspan', '1'], ['rowspan', '1'], ['start', '1']], true)) {
                    $attrs .= ' '.$name.'='.trim($child->getAttribute($name));
                }
            }
            if ($tag === 'p' && in_array(strtolower((string) $child->parentNode?->nodeName), ['li', 'td', 'th'], true)) {
                $out .= $inner; // the browser editor writes <li><p>text</p></li>: same content as <li>text</li>

                continue;
            }
            $out .= "<{$tag}{$attrs}>{$inner}</{$tag}>";
        }

        return $out;
    }
}
