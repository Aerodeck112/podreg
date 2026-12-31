<?php

namespace App\Filament\Support;

use App\Domain\Cms\HtmlSanitizer;
use App\Filament\Forms\BlockBuilder;
use App\Filament\Forms\HtmlField;
use App\Filament\Forms\MediaField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Server-side gate between any CMS form and the database. Runs on EVERY save, regardless of what the
 * browser shows or sends:
 *  - translators (no `cms.edit`) can change only non-RO values of translatable fields;
 *  - HTML is sanitized, plain fields are stripped of tags, slugs are normalized, blocks are validated;
 *  - per-locale values are merged over what is stored (a hidden/disabled language is never wiped).
 */
final class CmsFormData
{
    private const SEO_KEYS = ['title', 'description', 'og_media_id', 'noindex'];

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array{html?: list<string>, lists?: list<string>, validate_blocks?: bool}  $options
     */
    public static function prepare(string $modelClass, array $data, ?Model $record = null, array $options = []): array
    {
        $translatable = self::translatable($modelClass);
        $html = $options['html'] ?? [];
        $lists = $options['lists'] ?? [];
        $default = Cms::defaultLocale();

        if (! Cms::canEdit()) {
            abort_unless(Cms::canTranslate() && $record !== null, 403, 'Nu ai dreptul să modifici acest conținut.');
            $data = array_intersect_key($data, array_flip($translatable));
            foreach ($data as $field => $value) {
                if (! is_array($value)) {
                    unset($data[$field]);

                    continue;
                }
                unset($data[$field][$default]);
            }
        }

        // formatted text edited as HTML source (imported content the visual editor would damage) arrives in "{field}_source"
        foreach ($html as $field) {
            foreach ((array) ($data[$field.'_source'] ?? []) as $locale => $value) {
                $data[$field] = (array) ($data[$field] ?? []);
                $data[$field][$locale] = $value;
            }
            unset($data[$field.'_source'], $data[$field.'_mode']);
        }

        foreach ($translatable as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $stored = (array) ($record?->getAttribute($field) ?? []);
            $incoming = is_array($data[$field]) ? array_intersect_key($data[$field], Cms::locales()) : [];
            foreach ($incoming as $locale => $value) {
                $incoming[$locale] = match (true) {
                    $field === 'blocks' => BlockBuilder::fromForm(is_array($value) ? $value : [], "data.blocks.{$locale}", $options['validate_blocks'] ?? true,
                        is_array($stored[$locale] ?? null) ? $stored[$locale] : []),
                    $field === 'slug' => filled($value) ? Str::slug((string) $value) : null,
                    // keys the form does not edit (canonical, robots, og_* kept by the import) stay as they are
                    $field === 'seo' => self::seo(is_array($value) ? $value : []) + array_diff_key(is_array($stored[$locale] ?? null) ? $stored[$locale] : [], array_flip(self::SEO_KEYS)),
                    in_array($field, $html, true) => self::html($value, is_string($stored[$locale] ?? null) ? $stored[$locale] : null),
                    in_array($field, $lists, true) => self::lines($value),
                    // an untouched plain text is stored back exactly as it was (no re-encoding of imported text)
                    is_string($value) && is_string($stored[$locale] ?? null) && trim($value) === trim($stored[$locale]) => $stored[$locale],
                    is_string($value) => self::nullIfBlank(HtmlSanitizer::text($value)),
                    default => $value,
                };
            }
            // auto-slug from the title of the same language when the editor left it empty
            if ($field === 'slug' && is_array($data['title'] ?? null)) {
                foreach ($data['title'] as $locale => $title) {
                    if (blank($incoming[$locale] ?? null) && blank($record?->t('slug', $locale, false)) && filled($title) && isset(Cms::locales()[$locale])) {
                        $incoming[$locale] = Str::slug((string) HtmlSanitizer::text((string) $title)) ?: null;
                    }
                }
            }
            $existing = (array) ($record?->getAttribute($field) ?? []);
            $merged = array_replace($existing, $incoming);
            $data[$field] = array_filter($merged, fn ($v) => $v !== null && $v !== '' && $v !== []);
        }

        return $data;
    }

    /**
     * Stored attributes → form state (blocks, list fields, SEO image).
     *
     * @param  array{lists?: list<string>, html?: list<string>}  $options
     */
    public static function forForm(array $data, array $options = []): array
    {
        if (array_key_exists('blocks', $data)) {
            $data['blocks'] = BlockBuilder::toForm(is_array($data['blocks']) ? $data['blocks'] : []);
        }
        foreach ($options['html'] ?? [] as $field) {
            foreach ((array) ($data[$field] ?? []) as $locale => $value) {
                if (is_string($value) && HtmlField::needsSource($value)) {
                    $data[$field.'_source'][$locale] = $value;
                    $data[$field.'_mode'][$locale] = 'source';
                }
            }
        }
        foreach ($options['lists'] ?? [] as $field) {
            foreach ((array) ($data[$field] ?? []) as $locale => $value) {
                $data[$field][$locale] = is_array($value) ? implode("\n", $value) : $value;
            }
        }
        foreach ((array) ($data['seo'] ?? []) as $locale => $seo) {
            if (is_array($seo) && array_key_exists('og_media_id', $seo)) {
                $data['seo'][$locale]['og_media_id'] = MediaField::state($seo['og_media_id']);
            }
        }

        return $data;
    }

    /** @return list<string> */
    public static function translatable(string $modelClass): array
    {
        return (fn () => $this->translatable ?? [])->call(new $modelClass);
    }

    private static function seo(array $seo): array
    {
        return array_filter([
            'title' => self::nullIfBlank(HtmlSanitizer::text($seo['title'] ?? null)),
            'description' => self::nullIfBlank(HtmlSanitizer::text($seo['description'] ?? null)),
            'og_media_id' => MediaField::id($seo['og_media_id'] ?? null),
            'noindex' => ! empty($seo['noindex']) ? true : null,
        ], fn ($v) => $v !== null);
    }

    private static function html(mixed $value, ?string $stored = null): ?string
    {
        if (is_string($value) && HtmlField::unchanged($value, $stored)) {
            $value = $stored; // the editor only re-encoded it: keep the stored text byte for byte
        }
        $clean = HtmlSanitizer::clean(is_string($value) ? $value : null);

        return ($clean === null || trim(strip_tags($clean, '<img>')) === '') ? null : $clean;
    }

    /** "one item per line" textarea → list */
    private static function lines(mixed $value): ?array
    {
        $lines = is_array($value) ? $value : (preg_split('/\R/u', (string) $value) ?: []);
        $lines = array_values(array_filter(array_map(fn ($l) => HtmlSanitizer::text(is_scalar($l) ? (string) $l : ''), $lines), fn ($l) => $l !== '' && $l !== null));

        return $lines ?: null;
    }

    private static function nullIfBlank(?string $value): ?string
    {
        return ($value === null || $value === '') ? null : $value;
    }
}
