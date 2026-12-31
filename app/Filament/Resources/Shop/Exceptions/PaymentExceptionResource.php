<?php

namespace App\Filament\Resources\Shop\Exceptions;

use App\Domain\Shop\OrderLifecycle;
use App\Filament\Resources\Shop\Orders\OrderResource;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\PaymentException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Excepții de plată: bani sosiți după expirarea rezervării, sume peste total, anulări cu încasări. Se rezolvă de un om. */
class PaymentExceptionResource extends Resource
{
    use ShopAccess;

    public const VIEW = 'finance.view';

    protected static ?string $model = PaymentException::class;

    protected static ?string $slug = 'magazin/exceptii-plata';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Excepții de plată';

    protected static ?string $modelLabel = 'excepție de plată';

    protected static ?string $pluralModelLabel = 'excepții de plată';

    protected static ?int $navigationSort = 15;

    public const RESOLUTIONS = [
        'reassign' => 'Există stoc: realocă produsul și confirmă comanda',
        'refund_due' => 'Fără stoc / clientul renunță: urmează restituirea (se înregistrează în registru)',
        'other' => 'Altă rezolvare (descrisă în notă)',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = PaymentException::where('status', 'open')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('order.number')->label('Comandă')->weight('bold')->url(fn (PaymentException $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                TextColumn::make('kind')->label('Situație')->formatStateUsing(fn (string $state) => PaymentException::KINDS[$state] ?? $state)->wrap(),
                TextColumn::make('paid')->label('Încasat')->state(fn (PaymentException $r) => Shop::money($r->order?->paid_minor, $r->order?->currency)),
                TextColumn::make('note')->label('Detalii')->wrap(),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (string $state) => $state === 'open' ? 'Deschisă' : 'Rezolvată')
                    ->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                TextColumn::make('created_at')->label('Apărută')->state(fn (PaymentException $r) => Shop::dt($r->created_at)),
            ])
            ->filters([SelectFilter::make('status')->label('Stare')->options(['open' => 'Deschise', 'resolved' => 'Rezolvate'])->default('open')])
            ->recordActions([
                Action::make('resolve')->label('Rezolvă')->icon('heroicon-o-check-circle')
                    ->visible(fn (PaymentException $r) => $r->status === 'open' && (Gate::allows('finance.confirm_payment') || Gate::allows('shop.manage')))
                    ->modalDescription('Verifică întâi stocul real. Realocarea reușește numai dacă există o unitate liberă.')
                    ->schema([
                        Select::make('resolution')->label('Rezolvare')->options(self::RESOLUTIONS)->required(),
                        Textarea::make('note')->label('Notă')->rows(2)->required()->maxLength(500),
                    ])
                    ->action(function (PaymentException $record, array $data): void {
                        Shop::run(fn () => app(OrderLifecycle::class)->resolveException($record, auth()->user(), $data['resolution'], $data['note']), 'Excepție rezolvată');
                    }),
            ])
            ->emptyStateHeading('Nicio excepție');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePaymentExceptions::route('/')];
    }
}
