<?php

namespace App\Filament\Resources\Shop\Skus\Pages;

use App\Filament\Resources\Shop\Skus\SkuResource;
use Filament\Resources\Pages\ListRecords;

class ListSkus extends ListRecords
{
    protected static string $resource = SkuResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
