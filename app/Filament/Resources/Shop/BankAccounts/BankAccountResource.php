<?php

namespace App\Filament\Resources\Shop\BankAccounts;

use App\Domain\Shop\BankAccountManager;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\BankAccount;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Conturi bancare pentru transfer. Un cont nu se editează: „Schimbă contul” creează o versiune nouă
 * (cu parola reconfirmată, audit și alertă). Comenzile existente își păstrează instrucțiunile.
 */
class BankAccountResource extends Resource
{
    use ShopAccess;

    public const VIEW = 'finance.view';

    public const EDIT = 'finance.bank_accounts';

    protected static ?string $model = BankAccount::class;

    protected static ?string $slug = 'magazin/conturi-bancare';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Conturi bancare';

    protected static ?string $modelLabel = 'cont bancar';

    protected static ?string $pluralModelLabel = 'conturi bancare';

    protected static ?int $navigationSort = 50;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function passwordField(): TextInput
    {
        return TextInput::make('current_password')->label('Parola contului tău')->password()->required()->autocomplete('current-password')
            ->helperText('Acțiune sensibilă: îți cerem din nou parola. Modificarea este înregistrată în jurnal și anunțată responsabililor.');
    }

    public static function changeAction(): Action
    {
        return Action::make('changeAccount')
            ->label('Schimbă / adaugă contul')->icon('heroicon-o-pencil-square')
            ->visible(fn () => Gate::allows(self::EDIT))
            ->modalHeading('Cont bancar nou pentru transferuri')
            ->modalDescription('Contul activ în aceeași monedă este retras și înlocuit. Comenzile deja plasate păstrează instrucțiunile primite.')
            ->schema([
                TextInput::make('beneficiary')->label('Beneficiar (denumirea exactă)')->required()->maxLength(190),
                TextInput::make('bank_name')->label('Banca')->required()->maxLength(190),
                TextInput::make('iban')->label('IBAN')->required()->maxLength(40)->helperText('Se verifică cifra de control.'),
                TextInput::make('swift')->label('SWIFT / BIC (opțional)')->maxLength(20),
                Select::make('currency')->label('Moneda contului')->options(Shop::CURRENCIES)->required(),
                self::passwordField(),
            ])
            ->modalSubmitActionLabel('Salvează contul nou')
            ->action(function (array $data): void {
                Shop::run(fn () => app(BankAccountManager::class)->change(auth()->user(), (string) $data['current_password'], $data), 'Cont bancar actualizat');
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('currency')->label('Monedă')->badge(),
                TextColumn::make('version')->label('Vers.')->prefix('v'),
                TextColumn::make('beneficiary')->label('Beneficiar')->wrap(),
                TextColumn::make('bank_name')->label('Banca'),
                TextColumn::make('iban')->label('IBAN')->formatStateUsing(fn (string $state) => trim(chunk_split($state, 4, ' ')))->fontFamily('mono'),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                TextColumn::make('approved_at')->label('Aprobat')->state(fn (BankAccount $r) => Shop::dt($r->approved_at)),
                TextColumn::make('retired_at')->label('Retras')->state(fn (BankAccount $r) => $r->retired_at ? Shop::dt($r->retired_at) : ''),
            ])
            ->recordActions([
                Action::make('deactivate')->label('Dezactivează')->color('danger')->icon('heroicon-o-no-symbol')
                    ->visible(fn (BankAccount $r) => $r->is_active && Gate::allows(self::EDIT))
                    ->modalDescription('Fără cont activ în moneda de plată, pagina produsului trece automat în mod informativ (fără comenzi).')
                    ->schema([self::passwordField()])
                    ->action(function (BankAccount $record, array $data): void {
                        Shop::run(fn () => app(BankAccountManager::class)->deactivate($record, auth()->user(), (string) $data['current_password']), 'Cont dezactivat');
                    }),
            ])
            ->emptyStateHeading('Niciun cont bancar')
            ->emptyStateDescription('Fără IBAN aprobat nu se acceptă transfer: pagina produsului funcționează doar ca informare.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageBankAccounts::route('/')];
    }
}
