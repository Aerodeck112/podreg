<?php

namespace App\Filament\Resources\Cms\CatalogItems\Pages;

use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCatalogItems extends ListRecords
{
    protected static string $resource = CatalogItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Adaugă model')->icon('heroicon-o-plus')];
    }
}
