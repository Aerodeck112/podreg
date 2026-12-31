<?php

namespace App\Filament\Resources\Shop\Orders\Pages;

use App\Filament\Resources\Shop\Orders\OrderResource;
use App\Filament\Resources\Shop\Support\OrderActions;
use App\Models\Shop\Order;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;

/** Fișa comenzii: snapshot, tranșe, registrul de încasări, dovezi (fișiere private), excepții. */
class ViewOrder extends Page
{
    use InteractsWithRecord;

    protected static string $resource = OrderResource::class;

    protected string $view = 'shop.filament.order-view';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Comanda '.$this->record->number;
    }

    public function getSubheading(): ?string
    {
        return 'Plată: '.$this->record->financialLabel().' · Comandă: '.$this->record->fulfillmentLabel();
    }

    protected function getHeaderActions(): array
    {
        return array_merge(
            array_map(fn (Action $a) => $a->record(fn () => $this->record)->after(fn () => $this->record->refresh()), OrderActions::all()),
            [
                Action::make('clientPage')->label('Pagina clientului')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->visible(fn () => Gate::allows('shop.manage') || Gate::allows('finance.view'))
                    ->url(fn () => $this->record->accessUrl())->openUrlInNewTab(),
            ],
        );
    }

    protected function getViewData(): array
    {
        /** @var Order $order */
        $order = $this->record->load(['installments', 'payments.confirmer', 'proofs', 'exceptions', 'lead', 'reservation']);

        return ['order' => $order, 'canFiles' => Gate::allows('finance.view') || Gate::allows('shop.manage')];
    }
}
