<?php

namespace App\Filament\Resources\Crm\Support;

use App\Domain\Offers\OfferLockedException;
use App\Domain\Offers\QuoteApproval;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Models\Offer;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * „Aprob trimiterea" / „Modifică înainte de trimitere" / „Nu trimite" for a quote prepared automatically.
 * Used on the offer card and on the lead card; $offer resolves the pending draft (or null → actions hidden).
 */
final class QuoteApprovalActions
{
    /** @param Closure():?Offer $offer */
    public static function all(Closure $offer, ?Closure $after = null): array
    {
        $pending = fn (): bool => ($o = $offer()) !== null && QuoteApproval::isPending($o);
        $run = function (Closure $fn, string $success) use ($after): void {
            try {
                $fn();
                Notification::make()->title($success)->success()->send();
            } catch (ValidationException $e) {
                Notification::make()->title('Operațiunea nu a fost efectuată')->body(collect($e->errors())->flatten()->implode(' '))->danger()->persistent()->send();
            } catch (OfferLockedException $e) {
                Notification::make()->title('Operațiunea nu a fost efectuată')->body($e->getMessage())->danger()->persistent()->send();
            }
            if ($after) {
                $after();
            }
        };

        return [
            Action::make('approveSend')->label('Aprob trimiterea')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn () => $pending() && Gate::allows('offers.send'))
                ->modalHeading('Aprob trimiterea devizului')
                ->modalDescription('Verifică PDF-ul și e-mailul de mai jos. La aprobare, versiunea se blochează și clientul primește un singur e-mail cu PDF-ul atașat și linkul privat.')
                ->modalContent(fn () => view('filament.crm.quote-approval-preview', ['offer' => $offer()]))
                ->modalSubmitActionLabel('Aprob și trimite')
                ->fillForm(fn () => ['recipient' => $offer()?->lead?->email])
                ->schema([TextInput::make('recipient')->label('E-mailul clientului')->email()->required()])
                ->action(fn (array $data) => $run(fn () => app(QuoteApproval::class)->approve($offer(), $data['recipient']), 'Aprobat: e-mailul cu devizul a intrat în coada de trimitere')),

            Action::make('editBeforeSend')->label('Modifică înainte de trimitere')->icon('heroicon-o-pencil')->color('gray')
                ->visible(fn () => $pending() && Gate::allows('offers.edit'))
                ->url(fn () => OfferResource::getUrl('edit', ['record' => $offer()])),

            Action::make('declineSend')->label('Nu trimite')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn () => $pending() && Gate::allows('offers.send'))
                ->modalHeading('Nu trimite devizul')
                ->modalDescription('Clientul nu primește nimic. Devizul rămâne în fișă, iar motivul se înregistrează în cronologie.')
                ->modalSubmitActionLabel('Nu trimite')
                ->schema([Textarea::make('reason')->label('Motiv')->required()->rows(2)->maxLength(255)->placeholder('ex. clientul a sunat și vrea alt model; date incomplete')])
                ->action(fn (array $data) => $run(fn () => app(QuoteApproval::class)->decline($offer(), $data['reason']), 'Devizul nu se trimite')),
        ];
    }
}
