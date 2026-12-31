<?php

namespace App\Filament\Resources\Shop\FxRules;

use App\Domain\Shop\Audit;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\FxRule;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Reguli de curs. O conversie (de ex. EUR → RON) se face numai cu o regulă aprobată și valabilă; regula se salvează în comandă. */
class FxRuleResource extends Resource
{
    use ShopAccess;

    public const VIEW = 'finance.view';

    public const EDIT = 'finance.bank_accounts';

    protected static ?string $model = FxRule::class;

    protected static ?string $slug = 'magazin/reguli-curs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Reguli de curs';

    protected static ?string $modelLabel = 'regulă de curs';

    protected static ?string $pluralModelLabel = 'reguli de curs';

    protected static ?int $navigationSort = 55;

    public static function canEdit(Model $record): bool
    {
        return false; // o regulă greșită se retrage și se creează alta
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('from_currency')->label('Din moneda')->options(Shop::CURRENCIES)->required()->default('EUR'),
            Select::make('to_currency')->label('În moneda')->options(Shop::CURRENCIES)->required()->default('RON')->different('from_currency'),
            TextInput::make('rate')->label('Curs (1 unitate din prima monedă = …)')->required()->regex('/^\d{1,6}\.\d{1,6}$/')->helperText('Cu punct zecimal, de ex. 4.9750. Nu se preia automat de nicăieri.'),
            TextInput::make('source')->label('Sursa cursului')->required()->maxLength(190)->helperText('De ex. „curs BNR din 03.02.2027” sau clauza din contract.'),
            DatePicker::make('rate_date')->label('Data cursului')->required(),
            DateTimePicker::make('valid_from')->label('Valabilă de la')->required()->timezone(Shop::TZ)->seconds(false),
            DateTimePicker::make('valid_until')->label('Valabilă până la')->required()->timezone(Shop::TZ)->seconds(false)->after('valid_from'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('pair')->label('Conversie')->state(fn (FxRule $r) => "1 {$r->from_currency} = {$r->rate} {$r->to_currency}")->weight('bold'),
                TextColumn::make('source')->label('Sursă')->wrap(),
                TextColumn::make('valid')->label('Valabilitate')->state(fn (FxRule $r) => Shop::dt($r->valid_from).' – '.Shop::dt($r->valid_until)),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (string $state) => ['draft' => 'Ciornă', 'approved' => 'Aprobată', 'retired' => 'Retrasă'][$state] ?? $state)
                    ->color(fn (string $state) => ['approved' => 'success', 'retired' => 'gray'][$state] ?? 'warning'),
            ])
            ->recordActions([
                Action::make('approve')->label('Aprobă')->color('success')->icon('heroicon-o-check-badge')
                    ->visible(fn (FxRule $r) => $r->status === 'draft' && Gate::allows(self::EDIT))->requiresConfirmation()
                    ->action(function (FxRule $record): void {
                        $record->forceFill(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()])->save();
                        Audit::log('shop.fx_rule.approved', $record, null, $record->snapshot(), auth()->id());
                        Notification::make()->success()->title('Regulă aprobată')->send();
                    }),
                Action::make('retire')->label('Retrage')->color('gray')
                    ->visible(fn (FxRule $r) => $r->status !== 'retired' && Gate::allows(self::EDIT))->requiresConfirmation()
                    ->action(function (FxRule $record): void {
                        $record->forceFill(['status' => 'retired'])->save();
                        Audit::log('shop.fx_rule.retired', $record, null, null, auth()->id());
                    }),
            ])
            ->emptyStateHeading('Nicio regulă de curs')
            ->emptyStateDescription('Necesară doar dacă prețul și plata sunt în monede diferite.');
    }

    public static function headerActions(): array
    {
        return [CreateAction::make()->label('Regulă nouă (ciornă)')->mutateDataUsing(fn (array $data) => $data + ['status' => 'draft'])];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageFxRules::route('/')];
    }
}
