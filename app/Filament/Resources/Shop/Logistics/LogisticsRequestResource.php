<?php

namespace App\Filament\Resources\Shop\Logistics;

use App\Domain\Offers\MoneyInput;
use App\Domain\Shop\DeliveryResolver;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\DeliveryCheck;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Cereri de confirmare logistică: clientul a lăsat datele de contact; după cotare primește linkul de reluare a coșului. */
class LogisticsRequestResource extends Resource
{
    use ShopAccess;

    protected static ?string $model = DeliveryCheck::class;

    protected static ?string $slug = 'magazin/cereri-logistice';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Cereri logistice';

    protected static ?string $modelLabel = 'cerere logistică';

    protected static ?string $pluralModelLabel = 'cereri logistice';

    protected static ?int $navigationSort = 20;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('lead_id')->with('lead');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = DeliveryCheck::whereNotNull('lead_id')->whereNull('quoted_at')->where('result', 'needs_quote')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('lead.reference')->label('Cerere')->weight('bold')->description(fn (DeliveryCheck $r) => Shop::dt($r->created_at)),
                TextColumn::make('lead.name')->label('Client')->description(fn (DeliveryCheck $r) => trim(($r->lead?->phone ?? '').' '.($r->lead?->email ?? ''))),
                TextColumn::make('locality')->label('Amplasament')->description(fn (DeliveryCheck $r) => trim($r->country.' '.$r->postal_code)),
                TextColumn::make('reasons')->label('De ce e nevoie de confirmare')->wrap()
                    ->state(fn (DeliveryCheck $r) => implode(' ', array_map(fn ($k) => DeliveryResolver::REASONS[$k] ?? $k, $r->reasons ?? []))),
                TextColumn::make('quoted_at')->label('Cotație')->badge()
                    ->state(fn (DeliveryCheck $r) => $r->quoted_at ? 'trimisă '.Shop::dt($r->quoted_at) : ($r->result === 'not_served' ? 'în afara zonei' : 'de făcut'))
                    ->color(fn (DeliveryCheck $r) => $r->quoted_at ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('quote')->label('Introdu cotația')->icon('heroicon-o-calculator')
                    ->visible(fn (DeliveryCheck $r) => Gate::allows('shop.manage') && $r->result !== 'known' || ($r->quoted_at && Gate::allows('shop.manage')))
                    ->modalHeading('Cotație logistică')
                    ->modalDescription(fn (DeliveryCheck $r) => 'Sume în '.($r->currency ?: 'moneda prețului produsului').', în același regim de TVA ca prețul. După salvare clientul primește pe e-mail linkul de reluare a coșului.')
                    ->schema([
                        TextInput::make('transport')->label('Transport')->required()->regex(MoneyInput::PATTERN)->helperText(MoneyInput::HELP),
                        TextInput::make('crane')->label('Macara')->regex(MoneyInput::PATTERN)->helperText('Gol dacă nu se aplică în această zonă.'),
                        TextInput::make('assembly')->label('Amplasare / montaj')->regex(MoneyInput::PATTERN),
                        DatePicker::make('valid_until')->label('Cotație valabilă până la')->minDate(now(Shop::TZ)->toDateString()),
                        TextInput::make('note')->label('Notă pentru client (apare în e-mail)')->maxLength(500),
                    ])
                    ->action(function (DeliveryCheck $record, array $data): void {
                        Shop::run(fn () => app(DeliveryResolver::class)->quote($record, auth()->user(),
                            MoneyInput::toMinor($data['transport'], 'transport', false), MoneyInput::toMinor($data['crane'] ?? ''), MoneyInput::toMinor($data['assembly'] ?? ''),
                            $data['valid_until'] ?? null, $data['note'] ?? null), 'Cotație salvată; linkul de reluare a fost pus în coada de e-mail');
                    }),
            ])
            ->emptyStateHeading('Nicio cerere de confirmare logistică');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLogisticsRequests::route('/')];
    }
}
