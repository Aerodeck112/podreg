<?php

namespace App\Filament\Resources\Shop\Orders;

use App\Filament\Resources\Shop\Support\OrderActions;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\Order;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Comenzi: starea plății (financiar) și starea comenzii (producție/livrare) sunt coloane separate. */
class OrderResource extends Resource
{
    use ShopAccess;

    protected static ?string $model = Order::class;

    protected static ?string $slug = 'magazin/comenzi';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Comenzi';

    protected static ?string $modelLabel = 'comandă';

    protected static ?string $pluralModelLabel = 'comenzi';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'number';

    public static function canCreate(): bool
    {
        return false; // comenzile se creează numai din checkout
    }

    public static function canEdit(Model $record): bool
    {
        return false; // snapshot imuabil; modificările trec prin acțiuni auditate
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Order::where('financial_status', 'in_verification')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Plăți de verificat în extras';
    }

    public const FINANCIAL_COLORS = ['awaiting_payment' => 'gray', 'in_verification' => 'warning', 'partially_paid' => 'info', 'paid' => 'success', 'deposit_paid' => 'success', 'refunded' => 'gray', 'cancelled' => 'danger'];

    public const FULFILLMENT_COLORS = ['reserved' => 'warning', 'expired' => 'danger', 'confirmed' => 'success', 'cancelled' => 'danger'];

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('lead'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Număr')->searchable()->weight('bold')
                    ->color(fn (Order $r) => $r->isStaleUnpaid() ? 'danger' : null)
                    ->icon(fn (Order $r) => $r->isStaleUnpaid() ? 'heroicon-m-exclamation-triangle' : null)
                    ->description(fn (Order $r) => Shop::dt($r->created_at).($r->isStaleUnpaid() ? ' · neplătită de peste '.Order::STALE_UNPAID_DAYS.' zile' : '')),
                TextColumn::make('customer_name')->label('Client')->state(fn (Order $r) => $r->customer['company_name'] ?? $r->customer['name'] ?? '—')
                    ->description(fn (Order $r) => trim(($r->site['locality'] ?? '').' '.($r->site['country'] ?? ''))),
                TextColumn::make('total_minor')->label('Total')->alignEnd()
                    ->state(fn (Order $r) => $r->balanceByContract() ? Shop::money($r->total_price_minor, $r->price_currency) : Shop::money($r->total_minor, $r->currency))
                    ->description(fn (Order $r) => $r->balanceByContract() ? 'avans '.Shop::money($r->deposit_minor, $r->currency) : null),
                TextColumn::make('paid_minor')->label('Încasat confirmat')->state(fn (Order $r) => Shop::money($r->paid_minor, $r->currency))->alignEnd()
                    ->description(fn (Order $r) => ($r->balanceByContract() ? 'Avans de încasat: ' : 'Sold: ').Shop::money($r->balance()->minor, $r->currency)),
                TextColumn::make('financial_status')->label('Plată')->badge()
                    ->formatStateUsing(fn (string $state) => Order::FINANCIAL[$state] ?? $state)->color(fn (string $state) => self::FINANCIAL_COLORS[$state] ?? 'gray'),
                TextColumn::make('fulfillment_status')->label('Comandă')->badge()
                    ->formatStateUsing(fn (string $state) => Order::FULFILLMENT[$state] ?? $state)->color(fn (string $state) => self::FULFILLMENT_COLORS[$state] ?? 'info')
                    ->description(fn (Order $r) => $r->fulfillment_status === 'reserved' ? ($r->reserved_until ? 'până la '.Shop::dt($r->reserved_until) : 'fără termen') : null),
            ])
            ->filters([
                Filter::make('stale_unpaid')->label('Neplătite de peste '.Order::STALE_UNPAID_DAYS.' zile')->query(fn (Builder $query) => $query->staleUnpaid()),
                SelectFilter::make('financial_status')->label('Plată')->options(Order::FINANCIAL),
                SelectFilter::make('fulfillment_status')->label('Comandă')->options(Order::FULFILLMENT),
            ])
            ->recordUrl(fn (Order $r) => static::getUrl('view', ['record' => $r]))
            ->recordActions([
                Action::make('open')->label('Deschide')->icon('heroicon-o-eye')->url(fn (Order $r) => static::getUrl('view', ['record' => $r])),
                ActionGroup::make(OrderActions::all()),
            ])
            ->emptyStateHeading('Nicio comandă')
            ->emptyStateDescription('Comenzile apar aici după plasarea din pagina produsului. O comandă în așteptare nu este venit.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'view' => Pages\ViewOrder::route('/{record}'),
        ];
    }
}
