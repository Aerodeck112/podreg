<?php

namespace App\Domain\Ops\Security;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Reautentificare (confirmarea parolei) pentru acțiuni sensibile: cont bancar, actualizări, descărcare backup, roluri.
 *
 *   // într-o acțiune Filament (formularul cere parola doar dacă ultima confirmare e mai veche de N minute):
 *   Reauth::protect(Action::make('salveazaIban')->action(fn () => ...));
 *
 *   // în cod obișnuit (controller, Livewire):
 *   Reauth::ensure($parola);          // aruncă ValidationException dacă lipsește/greșită
 *   if (! Reauth::isFresh()) { ... }
 */
final class Reauth
{
    public const SESSION_KEY = 'ops.reauth_at';

    public const FIELD = 'reauth_password';

    public static function isFresh(): bool
    {
        $at = (int) session(self::SESSION_KEY, 0);

        return $at > 0 && (now()->timestamp - $at) < ((int) config('ops.security.reauth_minutes', 10) * 60);
    }

    public static function markFresh(): void
    {
        session([self::SESSION_KEY => now()->timestamp]);
    }

    public static function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public static function check(?string $password): bool
    {
        $user = Auth::user();
        if (! $user || $password === null || $password === '') {
            return false;
        }

        return Hash::check($password, $user->getAuthPassword());
    }

    /** Trece dacă sesiunea e proaspăt confirmată sau parola dată e corectă; altfel aruncă eroare de validare. */
    public static function ensure(?string $password = null, string $context = 'actiune', ?string $errorKey = null): void
    {
        if (self::isFresh()) {
            return;
        }
        if (! self::check($password)) {
            Audit::log('auth.reauth_failed', null, null, ['context' => $context]);
            $message = __('Parola nu este corectă. Confirmă parola contului pentru a continua.');
            throw ValidationException::withMessages($errorKey ? [$errorKey => $message] : [
                self::FIELD => $message,
                'mountedActions.0.data.'.self::FIELD => $message,
                'data.'.self::FIELD => $message,
            ]);
        }
        self::markFresh();
        Audit::log('auth.reauth_ok', null, null, ['context' => $context]);
    }

    /** Câmpul de parolă pentru formulare proprii. */
    public static function field(): TextInput
    {
        return TextInput::make(self::FIELD)
            ->label(__('Confirmă parola contului tău'))
            ->helperText(__('Acțiune sensibilă: din motive de siguranță îți cerem din nou parola.'))
            ->password()
            ->revealable(false)
            ->autocomplete('current-password')
            ->required(fn (): bool => ! self::isFresh())
            ->visible(fn (): bool => ! self::isFresh())
            ->dehydrated(true);
    }

    /**
     * Învelește o acțiune Filament: adaugă câmpul de parolă (când e cazul) și verifică parola ÎNAINTE de execuție.
     * Păstrează schema existentă a acțiunii: pasează componentele tale prin $schema.
     *
     * @param  array<int, mixed>  $schema  componente suplimentare ale formularului acțiunii
     */
    public static function protect(Action $action, array $schema = [], ?string $context = null): Action
    {
        return $action
            ->schema([...$schema, self::field()])
            ->before(function (array $data) use ($action, $context): void {
                self::ensure($data[self::FIELD] ?? null, $context ?? (string) $action->getName());
            });
    }
}
