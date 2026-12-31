<?php

namespace App\Filament\Resources\Shop\Campaigns;

use App\Domain\Shop\Audit;
use App\Domain\Shop\CampaignGate;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\Campaign;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Campania de promovare (card pe prima pagină, buton pe mobil, pop-up). Apare numai dacă produsul are pagina publică,
 * în intervalul setat (ora României), în limbile și pe paginile alese. Nu apare niciodată la checkout, coș sau pe pagina comenzii.
 */
class CampaignResource extends Resource
{
    use ShopAccess;

    protected static ?string $model = Campaign::class;

    protected static ?string $slug = 'magazin/campanie';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Campanie';

    protected static ?string $modelLabel = 'campanie';

    protected static ?string $pluralModelLabel = 'campanii';

    protected static ?int $navigationSort = 35;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Când')->columns(3)->schema([
                Toggle::make('is_enabled')->label('Campanie pornită')->inline(false),
                DateTimePicker::make('starts_at')->label('Început (ora României)')->timezone(Shop::TZ)->seconds(false),
                DateTimePicker::make('ends_at')->label('Sfârșit (ora României)')->timezone(Shop::TZ)->seconds(false)->after('starts_at'),
            ]),
            Section::make('Unde și cui')->columns(2)->schema([
                CheckboxList::make('locales')->label('Limbi')->options(['ro' => 'Română', 'en' => 'English', 'fr' => 'Français', 'bg' => 'Български'])->columns(4)
                    ->helperText('Nimic bifat = toate limbile în care produsul este publicat.')->columnSpanFull(),
                TagsInput::make('pages')->label('Pagini')->placeholder('ex. / sau proiecte/*')
                    ->helperText('Căi fără limbă; * ține loc de orice. Gol = toate paginile publice (mai puțin checkout, coș, comandă, pagina produsului).'),
                TagsInput::make('sources')->label('Surse (utm_source)')->placeholder('ex. facebook')->helperText('Gol = toți vizitatorii.'),
                Select::make('device')->label('Dispozitiv')->options(['all' => 'Toate', 'mobile' => 'Doar mobil', 'desktop' => 'Doar desktop'])->required()->default('all'),
            ]),
            Section::make('Ce apare')->columns(4)->schema([
                Toggle::make('show_home_card')->label('Card pe prima pagină')->inline(false),
                Toggle::make('show_mobile_cta')->label('Buton compact pe mobil')->inline(false),
                Toggle::make('show_popup')->label('Pop-up')->inline(false)
                    ->helperText('După interacțiune sau 30% derulare; închis = nu mai apare 7 zile; niciodată peste formulare sau chat.'),
                Toggle::make('ab_test_enabled')->label('Test A/B: pop-up vs. card simplu')->inline(false),
            ]),
            Section::make('Texte (română)')->description('Fără urgență artificială și fără promisiuni neverificate. Prețul apare automat numai dacă este aprobat și public.')->schema([
                TextInput::make('texts.ro.title')->label('Titlu')->maxLength(90)->placeholder('Ai terenul? Vezi cum ajunge casa de 22 m² la tine.'),
                TextInput::make('texts.ro.benefit')->label('Beneficiu verificat (opțional)')->maxLength(140)->helperText('Numai un fapt confirmat prin documente. Gol = nu se afișează nimic.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Campanie')->weight('bold'),
                IconColumn::make('is_enabled')->label('Pornită')->boolean(),
                TextColumn::make('window')->label('Interval (ora României)')->state(fn (Campaign $r) => ($r->starts_at ? Shop::dt($r->starts_at) : 'fără început').' – '.($r->ends_at ? Shop::dt($r->ends_at) : 'fără sfârșit')),
                TextColumn::make('live')->label('Vizibilă acum pe site')->badge()
                    ->state(fn () => app(CampaignGate::class)->isLive('ro') ? 'da' : 'nu')
                    ->color(fn (string $state) => $state === 'da' ? 'success' : 'gray')
                    ->description('Cere și pagina produsului publică.'),
            ])
            ->recordActions([
                EditAction::make()->label('Setări')->slideOver()
                    ->after(function (Campaign $record): void {
                        Audit::log('shop.campaign.updated', $record, null, $record->only(['is_enabled', 'starts_at', 'ends_at', 'locales', 'pages', 'sources', 'device', 'show_popup', 'show_mobile_cta', 'show_home_card', 'ab_test_enabled']), auth()->id());
                        app(CampaignGate::class)->sync();
                    }),
            ])
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCampaigns::route('/')];
    }
}
