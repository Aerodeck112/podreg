<?php

namespace App\Filament\Resources\Shop\Support;

use App\Domain\Offers\MoneyInput;
use App\Domain\Shop\OrderLifecycle;
use App\Domain\Shop\PaymentLedger;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Gate;

/**
 * Acțiunile unei comenzi, folosite în listă și pe fișa comenzii.
 * Financiar (finance.confirm_payment): încasare, restituire, storno — numai pe baza extrasului bancar.
 * Operațional (shop.manage): stări de producție/livrare și anulare.
 */
final class OrderActions
{
    public static function canConfirm(): bool
    {
        return Gate::allows('finance.confirm_payment');
    }

    /** @return Action[] */
    public static function all(): array
    {
        return [self::confirmPayment(), self::refund(), self::reverse(), self::transition(), self::cancel()];
    }

    public static function confirmPayment(): Action
    {
        return Action::make('confirmPayment')
            ->label('Confirmă încasare')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn (Order $record) => self::canConfirm() && $record->balance()->minor > 0)
            ->modalHeading(fn (Order $record) => 'Încasare din extras — '.$record->number)
            ->modalDescription(fn (Order $record) => 'Introdu suma exact cum apare în extrasul bancar. Sold curent: '.$record->balance()->format('ro', true).'. Dovada încărcată de client NU este o încasare.')
            ->schema(fn (Order $record) => [
                TextInput::make('amount')->label('Sumă încasată ('.$record->currency.')')->required()->regex(MoneyInput::PATTERN)->helperText(MoneyInput::HELP),
                DatePicker::make('booked_on')->label('Data din extras')->required()->default(now(Shop::TZ)->toDateString())->maxDate(now(Shop::TZ)->toDateString()),
                TextInput::make('bank_reference')->label('Referința tranzacției din extras')->required()->maxLength(120)
                    ->helperText('Identificatorul unic al tranzacției în extras. Aceeași referință nu poate fi înregistrată de două ori.'),
                Textarea::make('note')->label('Notă internă')->rows(2)->maxLength(500),
            ])
            ->modalSubmitActionLabel('Înregistrează încasarea')
            ->action(function (Order $record, array $data): void {
                Shop::run(fn () => app(PaymentLedger::class)->record($record, auth()->user(), Money::of(MoneyInput::toMinor($data['amount'], 'amount', false), $record->currency),
                    $data['booked_on'], $data['bank_reference'], $data['note'] ?? null), 'Încasare înregistrată');
            });
    }

    public static function refund(): Action
    {
        return Action::make('refund')
            ->label('Restituire')->icon('heroicon-o-arrow-uturn-left')->color('warning')
            ->visible(fn (Order $record) => self::canConfirm() && $record->paid_minor > 0)
            ->modalHeading(fn (Order $record) => 'Restituire către client — '.$record->number)
            ->modalDescription(fn (Order $record) => 'Înregistrează o restituire deja făcută din bancă. Încasat confirmat: '.$record->paid()->format('ro', true).'.')
            ->schema(fn (Order $record) => [
                TextInput::make('amount')->label('Sumă restituită ('.$record->currency.')')->required()->regex(MoneyInput::PATTERN)->helperText(MoneyInput::HELP),
                DatePicker::make('booked_on')->label('Data din extras')->required()->default(now(Shop::TZ)->toDateString()),
                TextInput::make('bank_reference')->label('Referința tranzacției din extras')->required()->maxLength(120),
                Textarea::make('note')->label('Motiv')->rows(2)->required()->maxLength(500),
            ])
            ->action(function (Order $record, array $data): void {
                Shop::run(fn () => app(PaymentLedger::class)->refund($record, auth()->user(), Money::of(MoneyInput::toMinor($data['amount'], 'amount', false), $record->currency),
                    $data['booked_on'], $data['bank_reference'], $data['note']), 'Restituire înregistrată');
            });
    }

    public static function reverse(): Action
    {
        return Action::make('reverse')
            ->label('Storno înregistrare')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Order $record) => self::canConfirm() && $record->payments()->exists())
            ->modalHeading('Storno al unei înregistrări greșite')
            ->modalDescription('Rândul original rămâne în registru; se adaugă un rând de storno, iar soldul se recalculează.')
            ->schema(fn (Order $record) => [
                Select::make('payment_id')->label('Înregistrarea de stornat')->required()
                    ->options($record->payments()->where('type', '!=', 'reversal')->whereDoesntHave('reversal')->get()
                        ->mapWithKeys(fn (Payment $p) => [$p->id => ($p->type === 'refund' ? 'Restituire ' : 'Încasare ').Shop::money($p->amount_minor, $p->currency).' · '.$p->booked_on->format('d.m.Y').' · '.$p->bank_reference])->all()),
                Textarea::make('note')->label('Motivul stornării')->rows(2)->required()->maxLength(500),
            ])
            ->action(function (Order $record, array $data): void {
                $payment = $record->payments()->findOrFail($data['payment_id']);
                Shop::run(fn () => app(PaymentLedger::class)->reverse($payment, auth()->user(), $data['note']), 'Storno înregistrat');
            });
    }

    public static function transition(): Action
    {
        return Action::make('transition')
            ->label('Schimbă starea comenzii')->icon('heroicon-o-arrow-right-circle')->color('gray')
            ->visible(fn (Order $record) => Gate::allows('shop.manage') && isset(Order::TRANSITIONS[$record->fulfillment_status]))
            ->modalDescription('Starea de producție/livrare este separată de starea plății. Clientul primește un e-mail în limba comenzii.')
            ->schema(fn (Order $record) => [
                Select::make('to')->label('Starea nouă')->required()
                    ->options(collect(Order::TRANSITIONS[$record->fulfillment_status] ?? [])->mapWithKeys(fn ($s) => [$s => Order::FULFILLMENT[$s]])->all()),
            ])
            ->action(function (Order $record, array $data): void {
                Shop::run(fn () => app(OrderLifecycle::class)->transition($record, auth()->user(), $data['to']), 'Stare actualizată');
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Anulează comanda')->icon('heroicon-o-no-symbol')->color('danger')
            ->visible(fn (Order $record) => Gate::allows('shop.manage') && ! in_array($record->fulfillment_status, ['cancelled', 'delivered', 'handed_over'], true))
            ->requiresConfirmation()
            ->modalDescription(fn (Order $record) => 'Stocul rezervat se eliberează.'.($record->paid_minor > 0 ? ' ATENȚIE: există încasări confirmate ('.$record->paid()->format('ro', true).') — se deschide o excepție pentru restituire.' : ''))
            ->schema([Textarea::make('reason')->label('Motivul anulării')->rows(2)->required()->maxLength(255)])
            ->action(function (Order $record, array $data): void {
                Shop::run(fn () => app(OrderLifecycle::class)->cancel($record, auth()->user(), $data['reason']), 'Comandă anulată');
            });
    }
}
