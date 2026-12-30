<?php

namespace App\Filament\Pages\Cms;

use App\Domain\Cms\Audit;
use App\Domain\Cms\HtmlSanitizer;
use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Support\Settings;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * "Date firmă, CTA și subsol" — stored in `settings` (groups `company` and `site`).
 * Nothing is pre-filled: an empty field means "not set" and the site simply does not show it.
 */
class CompanySettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Date firmă și subsol';

    protected static ?string $title = 'Date firmă, îndemn și subsol';

    protected static ?string $slug = 'cms/date-firma';

    protected static ?int $navigationSort = 95;

    protected string $view = 'filament.cms.settings-page';

    /** setting key => group. Plain values. */
    public const PLAIN = [
        'company.name' => 'company', 'company.legal_name' => 'company', 'company.cui' => 'company', 'company.reg_com' => 'company',
        'company.street' => 'company', 'company.locality' => 'company', 'company.county' => 'company', 'company.postal_code' => 'company',
        'company.phone' => 'company', 'company.email' => 'company', 'company.founding_year' => 'company', 'company.map_url' => 'company',
        'site.cta_url' => 'site',
    ];

    /** setting key => group. Values per language: {"ro": "...", "en": "..."} */
    public const TRANSLATED = [
        'company.schedule' => 'company', 'site.cta_label' => 'site', 'site.cta_text' => 'site', 'site.footer_text' => 'site', 'site.footer_note' => 'site',
    ];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Cms::canView();
    }

    public function mount(): void
    {
        Settings::flush();
        $state = [];
        foreach (array_keys(self::PLAIN) as $key) {
            data_set($state, $key, Settings::get($key));
        }
        foreach (array_keys(self::TRANSLATED) as $key) {
            data_set($state, $key, (array) Settings::get($key, []));
        }
        $state['company']['social_urls'] = array_map(fn ($u) => ['url' => $u], array_values((array) Settings::get('company.social_urls', [])));
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key, string $label, bool $long = false, ?string $help = null) => Translatable::make($key, $label,
            fn (string $l) => $long ? Textarea::make($l)->rows(2)->maxLength(1000) : TextInput::make($l)->maxLength(250), helperText: $help);

        return $schema->statePath('data')->columns(1)->components([
            Section::make('Date de identificare')->description('Apar în subsol, pe pagina de contact, în documente și în datele pentru Google. Completează exact ca în actele firmei.')->schema([
                Translatable::editorOnly([
                    TextInput::make('company.name')->label('Denumire comercială')->maxLength(190),
                    TextInput::make('company.legal_name')->label('Denumire juridică')->maxLength(190)->placeholder('ex. … S.R.L.'),
                    TextInput::make('company.cui')->label('CUI')->maxLength(20),
                    TextInput::make('company.reg_com')->label('Nr. Registrul Comerțului')->maxLength(30)->placeholder('J…/…/…'),
                    TextInput::make('company.founding_year')->label('Anul înființării')->numeric()->minValue(1900)->maxValue((int) date('Y')),
                ], 2),
            ])->compact(),
            Section::make('Adresă și contact')->schema([
                Translatable::editorOnly([
                    TextInput::make('company.street')->label('Stradă și număr')->maxLength(190),
                    TextInput::make('company.locality')->label('Localitate')->maxLength(120),
                    TextInput::make('company.county')->label('Județ')->maxLength(120),
                    TextInput::make('company.postal_code')->label('Cod poștal')->maxLength(12),
                    TextInput::make('company.phone')->label('Telefon')->tel()->maxLength(30)->placeholder('+40…'),
                    TextInput::make('company.email')->label('E-mail')->email()->maxLength(190),
                    TextInput::make('company.map_url')->label('Link hartă (Google Maps)')->url()->maxLength(500)->columnSpanFull(),
                ], 2),
                $t('company.schedule', 'Program', true, 'ex. Luni–Vineri 8:00–16:00'),
                Translatable::editorOnly([
                    Repeater::make('company.social_urls')->label('Rețele sociale')->simple(
                        TextInput::make('url')->url()->required()->maxLength(300)->placeholder('https://www.facebook.com/…'),
                    )->defaultItems(0)->addActionLabel('Adaugă adresă')->reorderableWithButtons(),
                ]),
            ])->compact(),
            Section::make('Îndemn principal (CTA)')->description('Butonul care apare în antet și la finalul paginilor.')->schema([
                $t('site.cta_label', 'Textul butonului'),
                $t('site.cta_text', 'Text de lângă buton', true),
                Translatable::editorOnly([TextInput::make('site.cta_url')->label('Adresa butonului')->maxLength(300)->placeholder('/contact/')]),
            ])->compact()->collapsible(),
            Section::make('Subsol')->schema([
                $t('site.footer_text', 'Text în subsol', true),
                $t('site.footer_note', 'Notă legală scurtă', true, 'ex. mențiunea despre prețuri orientative'),
            ])->compact()->collapsible(),
        ]);
    }

    public function save(): void
    {
        abort_unless(Cms::canEdit() || Cms::canTranslate(), 403);
        $state = $this->form->getState();
        $before = [];
        $after = [];
        $write = function (string $key, mixed $value, string $group) use (&$before, &$after) {
            $old = Settings::get($key);
            if ($old !== $value) {
                $before[$key] = $old;
                $after[$key] = $value;
                Settings::set($key, $value, $group);
            }
        };

        foreach (self::TRANSLATED as $key => $group) {
            $incoming = data_get($state, $key);
            if (! is_array($incoming)) {
                continue;
            }
            $value = (array) Settings::get($key, []);
            foreach ($incoming as $locale => $text) {
                if (isset(Cms::locales()[$locale]) && Cms::canEditLocale($locale)) {
                    $value[$locale] = filled($text) ? HtmlSanitizer::text((string) $text) : null;
                }
            }
            $value = array_filter($value, fn ($v) => filled($v));
            $write($key, $value ?: null, $group);
        }
        if (Cms::canEdit()) {
            foreach (self::PLAIN as $key => $group) {
                if (! data_has($state, $key)) {
                    continue;
                }
                $value = data_get($state, $key);
                $value = filled($value) ? HtmlSanitizer::text((string) $value) : null;
                if (in_array($key, ['site.cta_url', 'company.map_url'], true)) {
                    $value = HtmlSanitizer::safeUrl($value, allowMail: false);
                }
                $write($key, $value, $group);
            }
            if (data_has($state, 'company.social_urls')) {
                $urls = array_values(array_filter(array_map(fn ($r) => HtmlSanitizer::safeUrl(is_array($r) ? ($r['url'] ?? null) : $r, allowMail: false), (array) data_get($state, 'company.social_urls'))));
                $write('company.social_urls', $urls ?: null, 'company');
            }
        }
        if ($after) {
            Audit::log('cms.settings.updated', null, $before, $after);
        }
        Notification::make()->success()->title('Date salvate')->send();
    }
}
