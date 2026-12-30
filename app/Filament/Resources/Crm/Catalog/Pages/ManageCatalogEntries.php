<?php

namespace App\Filament\Resources\Crm\Catalog\Pages;

use App\Filament\Resources\Crm\Catalog\CatalogEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCatalogEntries extends ManageRecords
{
    protected static string $resource = CatalogEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Articol nou')->mutateDataUsing(fn (array $data) => CatalogEntryResource::toStorage($data)),
        ];
    }
}
