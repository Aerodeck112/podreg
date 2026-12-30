<?php

namespace App\Filament\Resources\Ops\Users;

use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\Reauth;
use App\Enums\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

/**
 * Utilizatori și roluri. Reguli:
 *  - acces doar cu abilitatea `users.manage` (superadmin, admin);
 *  - un administrator NU poate crea, edita sau promova un superadmin;
 *  - nimeni nu își poate schimba propriul rol și nu se poate dezactiva pe sine;
 *  - conturile nu se șterg (istoric, audit) — se dezactivează;
 *  - schimbările sensibile cer reconfirmarea parolei și intră în jurnalul de audit.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Utilizatori și roluri';

    protected static ?string $modelLabel = 'utilizator';

    protected static ?string $pluralModelLabel = 'utilizatori';

    protected static ?string $slug = 'utilizatori';

    public static function canAccess(): bool
    {
        return Gate::allows('users.manage');
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('users.manage');
    }

    public static function canCreate(): bool
    {
        return Gate::allows('users.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Gate::allows('users.manage') && static::canManage($record);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // dezactivare în loc de ștergere
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Un admin nu poate administra un superadmin. */
    public static function canManage(Model $record): bool
    {
        $me = auth()->user();
        if (! $me instanceof User || ! $record instanceof User) {
            return false;
        }

        return $me->role === Role::Superadmin || $record->role !== Role::Superadmin;
    }

    /** @return array<string, string> rolurile pe care utilizatorul curent le poate acorda */
    public static function assignableRoles(): array
    {
        $me = auth()->user();
        $out = [];
        foreach (Role::cases() as $role) {
            if ($role === Role::Superadmin && $me?->role !== Role::Superadmin) {
                continue;
            }
            $out[$role->value] = $role->label();
        }

        return $out;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cont')->columns(2)->components([
                TextInput::make('name')->label('Nume')->required()->maxLength(120),
                TextInput::make('email')->label('E-mail')->email()->required()->maxLength(190)->unique(ignoreRecord: true),
                Select::make('role')->label('Rol')->options(fn () => static::assignableRoles())->required()->native(false)
                    ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                    ->helperText(fn (?User $record) => $record?->is(auth()->user()) ? 'Nu îți poți schimba propriul rol.' : 'Privilegii minime: alege rolul cel mai restrâns care acoperă munca persoanei.'),
                Select::make('locale')->label('Limba interfeței')->options(['ro' => 'Română', 'en' => 'English'])->default('ro')->native(false),
                Toggle::make('is_active')->label('Cont activ')->default(true)
                    ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                    ->helperText('Conturile nu se șterg; un cont inactiv nu se mai poate autentifica.'),
            ]),
            Section::make('Parolă')->columns(2)->components([
                TextInput::make('password')->label(fn (string $operation) => $operation === 'create' ? 'Parolă inițială' : 'Parolă nouă (opțional)')
                    ->password()->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->rule(Password::min((int) config('ops.security.password_min_length', 12))->letters()->numbers())
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->autocomplete('new-password')
                    ->helperText('Minimum 12 caractere, cu litere și cifre. Nu există parole implicite.'),
                Toggle::make('must_reset_password')->label('Blochează accesul până la resetarea parolei')
                    ->helperText('Folosit pentru conturile importate din vechiul CRM.'),
            ]),
            Section::make('Confirmare')->components([Reauth::field()])
                ->visible(fn (): bool => ! Reauth::isFresh()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('role')->label('Rol')->badge()->formatStateUsing(fn ($state) => $state instanceof Role ? $state->label() : (string) $state)
                    ->color(fn ($state) => match ($state instanceof Role ? $state : null) {
                        Role::Superadmin => 'danger', Role::Admin => 'warning', Role::Finance => 'info', default => 'gray',
                    }),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                IconColumn::make('two_factor_confirmed_at')->label('2FA')->boolean()->getStateUsing(fn (User $record) => $record->hasTwoFactor()),
                TextColumn::make('last_login_at')->label('Ultima autentificare')->dateTime('d.m.Y H:i', (string) config('podreg.display_timezone'))->placeholder('niciodată')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Rol')->options(collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => $r->label()])->all()),
                TernaryFilter::make('is_active')->label('Activ'),
            ])
            ->recordActions([
                EditAction::make()->label('Editează'),
                Reauth::protect(
                    Action::make('toggleActive')
                        ->label(fn (User $record) => $record->is_active ? 'Dezactivează' : 'Activează')
                        ->color(fn (User $record) => $record->is_active ? 'danger' : 'success')
                        ->icon(fn (User $record) => $record->is_active ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                        ->requiresConfirmation()
                        ->visible(fn (User $record) => static::canManage($record) && ! $record->is(auth()->user()))
                        ->action(function (User $record): void {
                            abort_unless(Gate::allows('users.manage') && static::canManage($record) && ! $record->is(auth()->user()), 403);
                            $before = ['is_active' => $record->is_active];
                            $record->forceFill(['is_active' => ! $record->is_active])->save();
                            Audit::log($record->is_active ? 'user.activated' : 'user.deactivated', $record, $before, ['is_active' => $record->is_active]);
                        }),
                    context: 'user.toggle_active',
                ),
                Reauth::protect(
                    Action::make('resetTwoFactor')
                        ->label('Resetează 2FA')
                        ->icon(Heroicon::OutlinedShieldExclamation)
                        ->color('gray')
                        ->requiresConfirmation()
                        ->modalDescription('Utilizatorul va trebui să configureze din nou aplicația de autentificare la următoarea intrare.')
                        ->visible(fn (User $record) => static::canManage($record) && $record->hasTwoFactor() && ! $record->is(auth()->user()))
                        ->action(function (User $record): void {
                            abort_unless(Gate::allows('users.manage') && static::canManage($record), 403);
                            $record->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
                            Audit::log('user.two_factor_reset', $record);
                        }),
                    context: 'user.reset_2fa',
                ),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/adauga'),
            'edit' => Pages\EditUser::route('/{record}/editeaza'),
        ];
    }
}
