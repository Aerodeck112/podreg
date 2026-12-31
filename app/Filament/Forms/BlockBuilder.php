<?php

namespace App\Filament\Forms;

use App\Domain\Cms\BlockRegistry;
use App\Filament\Support\Cms;
use App\Models\Review;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;

/**
 * Reorderable content blocks, one list per language. Types and validation come from BlockRegistry.
 * Form state differs slightly from storage (toggle inside data, repeaters for rows) — use toForm()/fromForm().
 */
final class BlockBuilder
{
    public const TOOLBAR = [['bold', 'italic', 'underline', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList', 'blockquote'], ['undo', 'redo']];

    /** Tabs RO/EN/FR/BG, each with its own block list at "{name}.{locale}". */
    public static function make(string $name = 'blocks', string $label = 'Blocuri de conținut'): Tabs
    {
        $tabs = [];
        foreach (Cms::locales() as $locale => $localeName) {
            $tabs[] = Tab::make(strtoupper($locale))
                ->key("{$name}-{$locale}")
                ->badge(fn (Get $get) => count((array) $get("{$name}.{$locale}")) ?: null)
                ->schema([
                    Builder::make("{$name}.{$locale}")
                        ->label($label.' ('.strtoupper($locale).')')
                        ->blocks(self::blocks())
                        ->addActionLabel('Adaugă bloc')
                        ->blockNumbers(false)
                        ->collapsible()
                        ->cloneable()
                        ->reorderableWithButtons()
                        ->blockPickerColumns(2)
                        ->disabled(fn (): bool => ! Cms::canEditLocale($locale))
                        ->helperText($locale === Cms::defaultLocale() ? 'Trage blocurile pentru a le reordona. Un bloc dezactivat rămâne salvat, dar nu apare pe site.' : null),
                ]);
        }

        return Tabs::make($label)->key("blocks-{$name}")->tabs($tabs)->contained(false)->columnSpanFull();
    }

    /** @return list<Block> */
    public static function blocks(): array
    {
        $defs = BlockRegistry::definitions();
        $enabled = fn () => Toggle::make('enabled')->label('Afișat pe site')->default(true)->helperText('Dezactivarea ascunde blocul fără să șteargă conținutul.');
        // a switched-off block may stay incomplete (imported blocks that cannot be shown yet)
        $on = fn (Get $get): bool => (bool) ($get('enabled') ?? true);
        $block = fn (string $type, array $schema) => Block::make($type)
            ->label(fn (?array $state) => $defs[$type]['label'].(($state['enabled'] ?? true) ? '' : ' — dezactivat'))
            ->icon($defs[$type]['icon'])
            ->schema(array_merge($schema, [$enabled(), Hidden::make('_source')]));

        return [
            $block('rich_text', [
                HtmlField::visual('html', self::TOOLBAR, 'html_mode')->label('Text')->required($on),
                HtmlField::source('html_source', 'html_mode')->label('Text (HTML)')->required($on),
            ]),
            $block('gallery', [
                MediaField::make('media_ids', 'Fotografii')->required($on),
                Select::make('layout')->label('Aranjare')->options(BlockRegistry::GALLERY_LAYOUTS)->default('grid')->required()->selectablePlaceholder(false),
            ]),
            $block('specs_table', [
                Repeater::make('rows')->label('Rânduri')->schema([
                    TextInput::make('label')->label('Caracteristică')->required()->maxLength(190),
                    TextInput::make('value')->label('Valoare')->required()->maxLength(500),
                ])->columns(2)->addActionLabel('Adaugă rând')->reorderableWithButtons()->minItems(1)->defaultItems(1),
            ]),
            $block('table', [
                TextInput::make('head_line')->label('Cap de tabel')->helperText('Desparte coloanele cu bara verticală: Model | Suprafață | Preț')->maxLength(1000),
                Textarea::make('rows_text')->label('Rânduri')->rows(5)->required($on)->helperText('Un rând pe linie; coloanele despărțite cu bara verticală |'),
            ]),
            $block('faq', [
                Repeater::make('items')->label('Întrebări')->schema([
                    TextInput::make('q')->label('Întrebare')->required()->maxLength(300),
                    RichEditor::make('a')->label('Răspuns')->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList']])->required(),
                ])->addActionLabel('Adaugă întrebare')->reorderableWithButtons()->collapsible()->minItems(1)->defaultItems(1)
                    ->itemLabel(fn (array $state): ?string => $state['q'] ?? null),
            ]),
            $block('cta', [
                TextInput::make('title')->label('Titlu')->required($on)->maxLength(190),
                Textarea::make('text')->label('Text')->rows(2)->maxLength(1000),
                TextInput::make('button_label')->label('Textul butonului')->required($on)->maxLength(80),
                TextInput::make('button_url')->label('Adresa butonului')->required($on)->maxLength(500)->placeholder('/contact/'),
                Select::make('style')->label('Stil')->options(BlockRegistry::CTA_STYLES)->default('primary')->required()->selectablePlaceholder(false),
            ]),
            $block('video', [
                TextInput::make('title')->label('Titlu (pentru accesibilitate)')->maxLength(190),
                MediaField::make('media_id', 'Fișier video (MP4 sau WebM)', MediaField::VIDEOS, multiple: false),
                TextInput::make('embed_url')->label('sau adresă YouTube / Vimeo / Facebook')->maxLength(500)->url(),
                MediaField::make('poster_media_id', 'Imagine-poster', MediaField::IMAGES, multiple: false)
                    ->helperText('Se afișează până pornește filmul. Obligatorie pentru fișierele video proprii.'),
            ]),
            $block('embed', [
                Select::make('provider')->label('Furnizor')->options(['youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'facebook' => 'Facebook video'])->required($on),
                TextInput::make('url')->label('Adresa paginii video')->required($on)->url()->maxLength(500),
            ]),
            $block('reviews', [
                Select::make('review_ids')->label('Recenzii aprobate')->multiple()->required($on)
                    ->options(fn () => Review::where('is_approved', true)->orderByDesc('reviewed_on')->get()
                        ->mapWithKeys(fn (Review $r) => [$r->id => $r->author_name.' — '.str((string) $r->t('body'))->limit(60)])->all()),
            ]),
            $block('banner', [
                TextInput::make('title')->label('Titlu')->required($on)->maxLength(190),
                Textarea::make('text')->label('Text')->rows(2)->maxLength(1000),
                MediaField::make('media_id', 'Imagine', MediaField::IMAGES, multiple: false),
                TextInput::make('link')->label('Link')->maxLength(500)->placeholder('/tiny-house-22/'),
            ]),
            $block('price_note', [
                Textarea::make('text')->label('Notă')->rows(3)->required($on)->maxLength(2000)
                    ->helperText('Explicație despre preț (ce include, condiții). Nu scrie aici sume care nu sunt aprobate.'),
            ]),
            $block('form', [
                Select::make('form')->label('Formular')->options(BlockRegistry::FORMS)->required($on),
            ]),
        ];
    }

    /**
     * Stored blocks ({locale: [...]}) → form state.
     *
     * @param  array<string, mixed>|null  $stored
     */
    public static function toForm(?array $stored): array
    {
        $out = [];
        foreach (array_keys(Cms::locales()) as $locale) {
            $out[$locale] = [];
            foreach (BlockRegistry::normalize(is_array($stored[$locale] ?? null) ? $stored[$locale] : []) as $block) {
                $d = $block['data'];
                $d = match ($block['type']) {
                    'rich_text' => HtmlField::needsSource($d['html']) ? ['html' => null, 'html_source' => $d['html'], 'html_mode' => 'source'] : $d,
                    'gallery' => ['media_ids' => MediaField::state($d['media_ids'])] + $d,
                    'specs_table' => ['rows' => array_map(fn ($r) => ['label' => $r[0], 'value' => $r[1]], $d['rows'])],
                    'table' => ['head_line' => implode(' | ', $d['head']), 'rows_text' => implode("\n", array_map(fn ($r) => implode(' | ', $r), $d['rows']))],
                    'video' => ['media_id' => MediaField::state($d['media_id']), 'poster_media_id' => MediaField::state($d['poster_media_id'])] + $d,
                    'banner' => ['media_id' => MediaField::state($d['media_id'])] + $d,
                    default => $d,
                };
                $d['enabled'] = $block['enabled'];
                $d['_source'] = isset($block['source']) ? json_encode($block['source'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
                $out[$locale][] = ['type' => $block['type'], 'data' => $d];
            }
        }

        return $out;
    }

    /**
     * Form state of ONE locale → normalized storage list. Throws when an enabled block is invalid.
     *
     * @param  array<int|string, mixed>|null  $formBlocks
     * @return list<array{type:string, enabled:bool, data:array}>
     *
     * @throws ValidationException
     */
    public static function fromForm(?array $formBlocks, string $errorKey = 'data.blocks', bool $validate = true, array $stored = []): array
    {
        // texts already stored for this language: an untouched one is saved back byte for byte
        $storedHtml = [];
        foreach (BlockRegistry::normalize($stored) as $b) {
            foreach ($b['type'] === 'rich_text' ? [$b['data']['html']] : ($b['type'] === 'faq' ? array_column($b['data']['items'], 'a') : []) as $html) {
                if (is_string($html) && $html !== '') {
                    $storedHtml[HtmlField::canonical($html)] = $html;
                }
            }
        }
        $keep = fn (mixed $html) => is_string($html) ? ($storedHtml[HtmlField::canonical($html)] ?? $html) : $html;
        $blocks = [];
        foreach ($formBlocks ?? [] as $item) {
            if (! is_array($item) || empty($item['type'])) {
                continue;
            }
            $d = is_array($item['data'] ?? null) ? $item['data'] : [];
            $enabled = (bool) ($d['enabled'] ?? true);
            $source = is_string($d['_source'] ?? null) && strlen($d['_source']) < 500000 ? json_decode($d['_source'], true) : null;
            unset($d['enabled'], $d['_source']);
            $split = fn (?string $line) => array_map('trim', explode('|', (string) $line));
            if ($item['type'] === 'rich_text' && array_key_exists('html_source', $d) && ($d['html_mode'] ?? null) === 'source') {
                $d['html'] = $d['html_source'];
            }
            unset($d['html_source'], $d['html_mode']);
            $d = match ($item['type']) {
                'rich_text' => ['html' => $keep($d['html'] ?? null)] + $d,
                'gallery' => ['media_ids' => MediaField::ids($d['media_ids'] ?? [])] + $d,
                'specs_table' => ['rows' => array_map(fn ($r) => [$r['label'] ?? '', $r['value'] ?? ''], array_values((array) ($d['rows'] ?? [])))],
                'table' => [
                    'head' => filled($d['head_line'] ?? null) ? $split($d['head_line']) : [],
                    'rows' => array_map($split, array_values(array_filter(preg_split('/\R/u', (string) ($d['rows_text'] ?? '')) ?: [], fn ($l) => trim($l) !== ''))),
                ],
                'faq' => ['items' => array_map(fn ($it) => is_array($it) ? ['a' => $keep($it['a'] ?? null)] + $it : $it, array_values((array) ($d['items'] ?? [])))],
                'video' => ['media_id' => MediaField::id($d['media_id'] ?? null), 'poster_media_id' => MediaField::id($d['poster_media_id'] ?? null)] + $d,
                'banner' => ['media_id' => MediaField::id($d['media_id'] ?? null)] + $d,
                default => $d,
            };
            $blocks[] = ['type' => $item['type'], 'enabled' => $enabled, 'data' => $d] + (is_array($source) ? ['source' => $source] : []);
        }
        $blocks = BlockRegistry::normalize($blocks);
        if ($validate) {
            BlockRegistry::assertValid($blocks, $errorKey);
        }

        return $blocks;
    }
}
