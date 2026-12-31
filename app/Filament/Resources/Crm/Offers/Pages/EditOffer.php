<?php

namespace App\Filament\Resources\Crm\Offers\Pages;

use App\Domain\Offers\OfferEditor;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Models\Offer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditOffer extends EditRecord
{
    protected static string $resource = OfferResource::class;

    public function mount(int|string $record): void
    {
        $offer = Offer::find($record);
        if ($offer?->isLocked()) {
            // sent versions are immutable — show them instead of an error page
            $this->record = $offer;
            $this->redirect(OfferResource::getUrl('view', ['record' => $offer]));

            return;
        }
        parent::mount($record);
    }

    public function getTitle(): string
    {
        return 'Editează '.$this->record->number.' v'.$this->record->version_no;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Previzualizare PDF')->icon('heroicon-o-eye')->color('gray')
                ->url(fn () => route('crm.files.offer.preview', $this->record), shouldOpenInNewTab: true)
                ->tooltip('Previzualizarea arată ultima variantă SALVATĂ.'),
            Action::make('back')->label('Înapoi la ofertă')->icon('heroicon-o-arrow-uturn-left')->color('gray')->url(fn () => OfferResource::getUrl('view', ['record' => $this->record])),
            DeleteAction::make()->label('Șterge ciorna')->successRedirectUrl(OfferResource::getUrl()),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(OfferEditor::class)->formData($this->record, OfferResource::canSeeCost());
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(OfferEditor::class)->save($record, $data, OfferResource::canSeeCost());
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Oferta a fost salvată și totalurile recalculate';
    }

    protected function getRedirectUrl(): string
    {
        return OfferResource::getUrl('view', ['record' => $this->record]);
    }
}
