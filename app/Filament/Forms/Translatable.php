<?php

namespace App\Filament\Forms;

use App\Filament\Support\Cms;
use Closure;
use Filament\Resources\Pages\CreateRecord;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Reusable per-field translation tabs (RO / EN / FR / BG) with a completion indicator per language.
 *
 *   Translatable::make('title', 'Titlu', fn (string $locale) => TextInput::make($locale)->maxLength(190), required: true)
 *
 * The closure receives the locale and must return a field whose NAME is the locale; state is stored at
 * "{name}.{locale}" — exactly the JSON-per-locale layout used by HasTranslations.
 * RO can be edited only with `cms.edit`; other languages also with `cms.translate` (translator role).
 */
final class Translatable
{
    /**
     * @param  Closure(string $locale): Field  $field
     * @param  bool  $required  the default language (RO) is required
     * @param  Closure(mixed $state): bool|null  $filledUsing  custom "is this language filled?" check
     * @param  Closure(string $locale): list<Component>|null  $extra  more components in the same language tab (own state paths)
     */
    public static function make(string $name, string $label, Closure $field, bool $required = false, ?Closure $filledUsing = null, ?string $helperText = null, ?Closure $extra = null): Tabs
    {
        $tabs = [];
        foreach (Cms::locales() as $locale => $localeName) {
            /** @var Field $component */
            $component = $field($locale);
            $component
                ->statePath("{$name}.{$locale}")
                ->label($label.' ('.strtoupper($locale).')')
                ->disabled(fn (): bool => ! Cms::canEditLocale($locale));
            if ($required && $locale === Cms::defaultLocale()) {
                $component->required();
            }
            if ($helperText && $locale === Cms::defaultLocale()) {
                $component->helperText($helperText);
            }
            $isFilled = function (Get $get) use ($name, $locale, $filledUsing): bool {
                $state = $get("{$name}.{$locale}");
                if ($filledUsing) {
                    return (bool) $filledUsing($state);
                }

                return is_string($state) ? trim(strip_tags($state)) !== '' : filled($state);
            };
            $tabs[] = Tab::make(strtoupper($locale))
                ->key("{$name}-{$locale}")
                ->icon(fn (Get $get) => $isFilled($get) ? 'heroicon-m-check-circle' : 'heroicon-o-minus-circle')
                ->badge(fn (Get $get) => $isFilled($get) ? null : ($locale === Cms::defaultLocale() ? null : 'lipsă'))
                ->badgeColor('gray')
                ->extraAttributes(['title' => $localeName])
                // a new record is written in the default language first; translations come after the first save
                ->visible(fn ($livewire): bool => $locale === Cms::defaultLocale() || ! ($livewire instanceof CreateRecord))
                ->schema(array_merge([$component], $extra ? $extra($locale) : []));
        }

        return Tabs::make($label)
            ->key("translatable-{$name}")
            ->tabs($tabs)
            ->contained(false)
            ->extraAttributes(['class' => 'cms-translatable'])
            ->columnSpanFull();
    }

    /** Wrap non-translatable components: read-only for users without `cms.edit` (translators). */
    public static function editorOnly(array $components, int|array $columns = 1): Component
    {
        return Group::make($components)
            ->columns($columns)
            ->columnSpanFull()
            ->disabled(fn (): bool => ! Cms::canEdit());
    }
}
