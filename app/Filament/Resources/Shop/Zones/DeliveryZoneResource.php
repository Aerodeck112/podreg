<?php

namespace App\Filament\Resources\Shop\Zones;

use App\Domain\Offers\MoneyInput;
use App\Domain\Shop\Audit;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Http\Requests\Shop\DeliveryCheckRequest;
use App\Models\Shop\DeliveryZone;
use App\Models\Shop\Sku;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

/** Zone de livrare și costuri (transport, macara, amplasare). Cost gol = „necesită cotare”, niciodată zero presupus. */
class DeliveryZoneResource extends Resource
{
    use ShopAccess;

    protected static ?string $model = DeliveryZone::class;

    protected static ?string $slug = 'magazin/zone-livrare';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Zone de livrare';

    protected static ?string $modelLabel = 'zonă de livrare';

    protected static ?string $pluralModelLabel = 'zone de livrare';

    protected static ?int $navigationSort = 40;

    public const MONEY = ['transport' => 'Transport', 'crane' => 'Macara', 'assembly' => 'Amplasare / montaj'];

    public static function form(Schema $schema): Schema
    {
        $money = [];
        foreach (self::MONEY as $key => $label) {
            $money[] = TextInput::make($key)->label($label)->regex(MoneyInput::PATTERN)
                ->helperText('Gol = necesită cotare. 0 = cost confirmat zero / inclus în preț.');
        }

        return $schema->components([
            TextInput::make('name')->label('Nume zonă')->required()->maxLength(120),
            Select::make('sku_id')->label('Produs')->options(fn () => Sku::pluck('code', 'id')->all())->placeholder('Toate produsele'),
            Select::make('country')->label('Țara')->options(DeliveryCheckRequest::COUNTRIES)->required()->searchable(),
            TextInput::make('postal_prefix')->label('Prefix cod poștal')->maxLength(12)->helperText('Gol = toată țara. Cel mai lung prefix potrivit câștigă.'),
            Toggle::make('is_served')->label('Livrăm în această zonă')->default(true)->inline(false),
            Select::make('currency')->label('Moneda costurilor')->options(Shop::CURRENCIES)->helperText('Trebuie să fie moneda prețului produsului.'),
            ...$money,
            Select::make('vat_mode')->label('TVA pentru aceste costuri')->options(Shop::VAT_MODES)->required()->default('unknown')
                ->helperText('Trebuie să fie același regim ca al prețului produsului.'),
            TextInput::make('vat_rate')->label('Cota TVA (%)')->regex('/^\d{1,2}([.,]\d{1,2})?$/')->helperText('Numai pentru „fără TVA (se adaugă)”.'),
            Toggle::make('crane_required')->label('Macara obligatorie')->default(true)->inline(false),
            Toggle::make('assembly_required')->label('Amplasare obligatorie')->default(true)->inline(false),
            TextInput::make('notes')->label('Note interne')->maxLength(500)->columnSpanFull(),
        ]);
    }

    /** Formular → coloane (sume în unități minore). Orice modificare retrage aprobarea. */
    public static function toRecord(array $data): array
    {
        foreach (array_keys(self::MONEY) as $key) {
            $data[$key.'_minor'] = MoneyInput::toMinor($data[$key] ?? '', 'mountedActions.0.data.'.$key);
            unset($data[$key]);
        }
        $data['vat_rate_bp'] = MoneyInput::percentToBp($data['vat_rate'] ?? '', 'mountedActions.0.data.vat_rate');
        unset($data['vat_rate']);
        $data['postal_prefix'] = ($data['postal_prefix'] ?? '') === '' ? null : strtoupper(trim($data['postal_prefix']));
        $data['is_active'] = false;
        $data['approved_by'] = null;
        $data['approved_at'] = null;

        return $data;
    }

    public static function fromRecord(array $data): array
    {
        foreach (array_keys(self::MONEY) as $key) {
            $data[$key] = MoneyInput::fromMinor($data[$key.'_minor'] ?? null);
        }
        $data['vat_rate'] = isset($data['vat_rate_bp']) ? rtrim(rtrim(number_format($data['vat_rate_bp'] / 100, 2, ',', ''), '0'), ',') : null;

        return $data;
    }

    public static function table(Table $table): Table
    {
        $cost = fn (string $col) => fn (DeliveryZone $r) => $r->{$col} === null ? 'necesită cotare' : Shop::money($r->{$col}, $r->currency);

        return $table
            ->defaultSort('country')
            ->columns([
                TextColumn::make('name')->label('Zonă')->weight('bold')->description(fn (DeliveryZone $r) => $r->country.($r->postal_prefix ? ' · cod '.$r->postal_prefix.'…' : ' · toată țara')),
                IconColumn::make('is_served')->label('Livrăm')->boolean(),
                TextColumn::make('transport_minor')->label('Transport')->state($cost('transport_minor')),
                TextColumn::make('crane_minor')->label('Macara')->state($cost('crane_minor')),
                TextColumn::make('assembly_minor')->label('Amplasare')->state($cost('assembly_minor')),
                TextColumn::make('vat_mode')->label('TVA')->formatStateUsing(fn (string $state) => Shop::VAT_MODES[$state] ?? $state),
                IconColumn::make('is_active')->label('Aprobată')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->label('Editează')
                    ->mutateRecordDataUsing(fn (array $data) => self::fromRecord($data))
                    ->mutateDataUsing(fn (array $data) => self::toRecord($data))
                    ->modalDescription('După salvare zona trebuie aprobată din nou.'),
                Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (DeliveryZone $r) => ! $r->is_active && Gate::allows('pricing.approve'))
                    ->requiresConfirmation()
                    ->modalDescription('Costurile aprobate apar clienților în verificarea livrării.')
                    ->action(function (DeliveryZone $record): void {
                        $record->forceFill(['is_active' => true, 'approved_by' => auth()->id(), 'approved_at' => now()])->save();
                        Audit::log('shop.zone.approved', $record, null, $record->only(['name', 'country', 'postal_prefix', 'transport_minor', 'crane_minor', 'assembly_minor', 'currency', 'vat_mode']), auth()->id());
                        Notification::make()->success()->title('Zonă aprobată')->send();
                    }),
                Action::make('retire')->label('Retrage')->color('gray')
                    ->visible(fn (DeliveryZone $r) => $r->is_active && Gate::allows('shop.manage'))->requiresConfirmation()
                    ->action(function (DeliveryZone $record): void {
                        $record->forceFill(['is_active' => false])->save();
                        Audit::log('shop.zone.retired', $record, null, null, auth()->id());
                    }),
            ])
            ->emptyStateHeading('Nicio zonă de livrare')
            ->emptyStateDescription('Fără zone aprobate, orice verificare de livrare devine cerere de confirmare logistică.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDeliveryZones::route('/')];
    }
}
