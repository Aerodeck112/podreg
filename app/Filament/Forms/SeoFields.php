<?php

namespace App\Filament\Forms;

use App\Filament\Support\Cms;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;

/**
 * SEO per entity and per language. Stored in `seo`: {"ro": {"title", "description", "og_media_id", "noindex"}, ...}.
 */
final class SeoFields
{
    public static function make(): Section
    {
        $tabs = [];
        foreach (Cms::locales() as $locale => $name) {
            $tabs[] = Tab::make(strtoupper($locale))
                ->key("seo-{$locale}")
                ->icon(fn (Get $get) => filled($get("seo.{$locale}.title")) ? 'heroicon-m-check-circle' : 'heroicon-o-minus-circle')
                ->schema([
                    TextInput::make("seo.{$locale}.title")->label('Titlu pentru Google ('.strtoupper($locale).')')->maxLength(70)
                        ->helperText('Recomandat sub 60 de caractere. Gol = se folosește titlul paginii.')
                        ->disabled(fn () => ! Cms::canEditLocale($locale)),
                    Textarea::make("seo.{$locale}.description")->label('Descriere pentru Google ('.strtoupper($locale).')')->rows(2)->maxLength(200)
                        ->helperText('Recomandat 120–160 de caractere.')
                        ->disabled(fn () => ! Cms::canEditLocale($locale)),
                    MediaField::make("seo.{$locale}.og_media_id", 'Imagine pentru distribuire (Facebook, WhatsApp)', MediaField::IMAGES, multiple: false)
                        ->helperText('Gol = imaginea principală.')
                        ->disabled(fn () => ! Cms::canEdit()),
                    Toggle::make("seo.{$locale}.noindex")->label('Ascunde de motoarele de căutare (noindex)')
                        ->disabled(fn () => ! Cms::canEdit()),
                ]);
        }

        return Section::make('SEO')
            ->description('Cum apare pagina în Google și când este distribuită.')
            ->schema([Tabs::make('SEO')->key('seo-tabs')->tabs($tabs)->contained(false)])
            ->collapsible()
            ->columnSpanFull();
    }
}
