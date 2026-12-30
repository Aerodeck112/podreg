<?php

namespace App\Filament\Resources\Crm\Offers\Pages;

use App\Filament\Pages\Crm\ImportOffer;
use App\Filament\Resources\Crm\Offers\OfferResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListOffers extends ListRecords
{
    protected static string $resource = OfferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Importă un deviz existent')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn () => Gate::allows('offers.edit'))->url(fn () => ImportOffer::getUrl()),
        ];
    }
}
