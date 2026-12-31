<?php

namespace App\Filament\Resources\Shop\Skus;

use App\Domain\Offers\MoneyInput;
use App\Domain\Shop\LaunchOffer;
use App\Filament\Resources\Cms\CatalogItems\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\Sku;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Fișa produsului de vânzare (SKU). Starea (ciornă/activ) NU se schimbă de aici: activarea trece prin
 * pagina „Tiny 22 — checklist”, care verifică toate condițiile. Ce rămâne gol nu apare pe site.
 */
class SkuResource extends Resource
{
    use ShopAccess;

    protected static ?string $model = Sku::class;

    protected static ?string $slug = 'magazin/produse';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Produse de vânzare';

    protected static ?string $modelLabel = 'produs';

    protected static ?string $pluralModelLabel = 'produse de vânzare';

    protected static ?int $navigationSort = 30;

    public const STATUSES = ['draft' => 'Ciornă', 'active' => 'Activ (se pot plasa comenzi)', 'paused' => 'Oprit temporar'];

    /** Câmpurile fișei de prezentare (un text pe rând pentru liste). */
    public const TEXT_FIELDS = [
        'name' => ['Numele afișat', 1], 'headline' => ['Titlul paginii (opțional)', 1], 'intro' => ['Introducere', 3], 'version' => ['Versiune / configurație', 1],
        'availability' => ['Disponibilitate (text afișat)', 1], 'first_stage' => ['Prima etapă după comandă', 2], 'plan' => ['Planul — descriere', 3],
        'sleeping' => ['Loc de dormit', 2], 'kitchen' => ['Bucătărie', 2], 'bathroom' => ['Baie', 2], 'transport_dimensions' => ['Dimensiuni de transport', 2],
        'badge' => ['Eticheta ofertei (ex. „Ofertă de lansare 2027”)', 1], 'dimensions' => ['Dimensiuni (text afișat)', 1], 'area' => ['Suprafață construită (text afișat)', 1],
        'usage' => ['Pentru cine este', 3], 'delivery' => ['Livrare și amplasare — descriere', 3], 'gallery_note' => ['Nota de sub galerie', 2],
        'contact_note' => ['Text la formularul de cerere', 2], 'tagline' => ['Semnătură (sub telefon)', 1],
    ];

    public const LIST_FIELDS = [
        'comes_with' => 'Vine cu casa / Ce include oferta', 'not_included' => 'Nu este inclus în preț', 'you_prepare' => 'Pregătești tu',
        'confirm_together' => 'Confirmăm împreună', 'details' => 'Câteva detalii importante',
    ];

    public const DELIVERY_MODES = [
        'zones' => 'Cost pe zone de livrare, inclus în totalul comenzii',
        'separate' => 'Calculat separat, în funcție de locație (nu intră în totalul comenzii)',
    ];

    public static function canCreate(): bool
    {
        return false; // SKU-urile se adaugă prin seeder/migrare, ca să rămână separate de modelele din catalog
    }

    public static function form(Schema $schema): Schema
    {
        $sheet = [];
        foreach (self::TEXT_FIELDS as $key => [$label, $rows]) {
            $sheet[] = $rows > 1
                ? Textarea::make("sheet.{$key}")->label($label)->rows($rows)->maxLength(2000)
                : TextInput::make("sheet.{$key}")->label($label)->maxLength(190);
        }
        foreach (self::LIST_FIELDS as $key => $label) {
            $sheet[] = Textarea::make("sheet.{$key}")->label($label)->rows(4)->helperText('Un element pe rând.');
        }
        $sheet[] = Textarea::make('sheet.faq')->label('Întrebări frecvente')->rows(8)->columnSpanFull()
            ->helperText('O întrebare pe rând, în forma: Întrebare | Răspuns. Numai din date confirmate. „:termen” se înlocuiește cu termenul de execuție de mai jos. Un rând care începe cu [lansare] apare numai cât timp prețul de lansare este disponibil; unul cu [transfer] numai cât timp comanda cu transfer este deschisă („:avans” = avansul din secțiunea Plată).');

        return $schema->components([
            Section::make('Stare')->columns(2)->schema([
                Placeholder::make('status_info')->label('Stare')->content(fn (?Sku $record) => self::STATUSES[$record?->status] ?? '—'),
                Placeholder::make('status_help')->label('Activare')->content('Din „Magazin → Tiny 22 — checklist”, după validarea tuturor punctelor.'),
                CheckboxList::make('published_locales')->label('Limbi în care pagina este publicată')->options(['ro' => 'Română', 'en' => 'English', 'fr' => 'Français', 'bg' => 'Български'])->columns(4)
                    ->helperText('Bifează o limbă numai după ce fișa de mai jos este tradusă și verificată în acea limbă.')->columnSpanFull(),
            ]),
            Section::make('Fișa de prezentare (română)')
                ->description('Completează numai date confirmate prin documente. Câmpurile goale nu se afișează pe site și rămân în checklist.')
                ->columns(2)->schema($sheet),
            Section::make('Preț de lansare limitat')
                ->description('Prețul aprobat din fila „Prețuri” este preț de lansare pentru un număr limitat de contracte. Se numără contractele CONFIRMATE: comenzi cu încasarea confirmată de rolul financiar + contractele semnate în afara site-ului, introduse aici. După epuizare, pagina trece singură pe „Necesită ofertă” (fără preț) până aprobi un preț nou și golești limita.')
                ->columns(4)->schema([
                    TextInput::make('launch_limit')->label('Număr de contracte la preț de lansare')->integer()->minValue(1)->maxValue(10000)
                        ->helperText('Gol = prețul nu este limitat la un număr de contracte.'),
                    TextInput::make('launch_offline_contracts')->label('Contracte semnate în afara site-ului')->integer()->minValue(0)->maxValue(10000)->default(0)
                        ->helperText('Contracte la preț de lansare încheiate prin telefon / ofertă.'),
                    Placeholder::make('launch_state')->label('Confirmate acum')->content(function (?Sku $record) {
                        $launch = app(LaunchOffer::class);

                        return ! $record || ! $launch->applies($record) ? '—'
                            : $launch->confirmed($record).' din '.$record->launch_limit.' confirmate · '.$launch->held($record).' în așteptarea plății';
                    }),
                    Toggle::make('launch_show_remaining')->label('Afișează public câte au rămas')->inline(false)
                        ->helperText('Implicit ascuns. Pagina arată oricum „Preț de lansare pentru primele N contracte”.'),
                ]),
            Section::make('Stoc și capacitate')->columns(3)->schema([
                TextInput::make('stock_qty')->label('Unități disponibile acum')->integer()->minValue(0)->maxValue(1000)
                    ->helperText('Gol = neconfirmat (nu se pot plasa comenzi). Rezervările scad stocul automat.'),
                Toggle::make('backorder_enabled')->label('Comandabil „la comandă” când stocul e 0')->inline(false)
                    ->helperText('Comenzile „la comandă” nu consumă stoc. Pagina arată „În stoc” sau „La comandă — termen de execuție …”.'),
                TextInput::make('lead_time_days')->label('Termen de execuție (zile)')->integer()->minValue(1)->maxValue(730)
                    ->helperText('Obligatoriu pentru „la comandă”.')->requiredIf('backorder_enabled', true),
                TextInput::make('capacity_per_month')->label('Capacitate pe lună')->integer()->minValue(0)->maxValue(1000),
                TextInput::make('capacity_note')->label('Notă capacitate (intern)')->maxLength(255),
            ]),
            Section::make('Livrare')->schema([
                Select::make('delivery_mode')->label('Cum se tratează transportul')->options(self::DELIVERY_MODES)->required()->default('zones')
                    ->helperText('La „calculat separat” nu există tarif automat: checkoutul cere localitatea și soluția de amplasare, iar transportul se confirmă separat, înainte de plata lui.'),
            ]),
            Section::make('Plată')->columns(3)->schema([
                Select::make('deposit_type')->label('Regula de avans')->live()
                    ->options(['fixed' => 'Avans fix', 'percent' => 'Avans procentual', 'none' => 'Doar plată integrală'])->placeholder('Neconfigurat — blochează comanda'),
                TextInput::make('deposit_fixed')->label('Avans fix')->regex(MoneyInput::PATTERN)->helperText(MoneyInput::HELP)
                    ->visible(fn (Get $get) => $get('deposit_type') === 'fixed')->requiredIf('deposit_type', 'fixed'),
                Select::make('deposit_currency')->label('Moneda avansului fix')->options(Shop::CURRENCIES)->placeholder('Moneda de plată')
                    ->visible(fn (Get $get) => $get('deposit_type') === 'fixed')
                    ->helperText('Dacă diferă de moneda prețului, NU se face conversie: comanda cere doar avansul, în această monedă, pe contul bancar din aceeași monedă. Totalul rămâne în moneda prețului, iar restul se achită conform contractului.'),
                TextInput::make('deposit_percent')->label('Avans (%)')->regex('/^\d{1,3}([.,]\d{1,2})?$/')
                    ->visible(fn (Get $get) => $get('deposit_type') === 'percent')->requiredIf('deposit_type', 'percent'),
                Toggle::make('allow_full_payment')->label('Permite plata integrală')->inline(false),
                Select::make('payment_currency')->label('Moneda de plată')->options(Shop::CURRENCIES)->placeholder('Aceeași cu a prețului')
                    ->helperText('Dacă diferă de moneda prețului, este nevoie de o regulă de curs aprobată.'),
                Toggle::make('reservation_no_expiry')->label('Fără termen de rezervare')->inline(false)->live()
                    ->helperText('Rezervarea nu expiră automat: stocul și locul la prețul de lansare rămân ținute până la plată sau până anulezi comanda. Comenzile neplătite mai vechi de 7 zile apar evidențiate în Magazin → Comenzi.'),
                TextInput::make('reservation_hours')->label('Termen de rezervare (ore)')->integer()->minValue(1)->maxValue(720)
                    ->visible(fn (Get $get) => ! $get('reservation_no_expiry'))
                    ->helperText('Cât rămâne rezervat produsul până la confirmarea încasării. Necompletat = comanda rămâne închisă.'),
                Toggle::make('proforma_enabled')->label('Proformă PDF')->inline(false)->disabled()
                    ->helperText('Oprită: necesită un șablon de proformă aprobat de contabilitate.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Cod')->weight('bold'),
                TextColumn::make('name')->label('Nume')->state(fn (Sku $r) => $r->c('name', 'ro') ?: '— necompletat —'),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['active' => 'success', 'paused' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('stock_qty')->label('Stoc')->placeholder('neconfirmat'),
                TextColumn::make('updated_at')->label('Actualizat')->state(fn (Sku $r) => Shop::dt($r->updated_at)),
            ])
            ->paginated(false);
    }

    public static function getRelations(): array
    {
        return [PricesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSkus::route('/'),
            'edit' => Pages\EditSku::route('/{record}/editeaza'),
        ];
    }
}
