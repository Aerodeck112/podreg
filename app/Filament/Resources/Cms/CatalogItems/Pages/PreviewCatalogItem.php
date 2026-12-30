<?php

namespace App\Filament\Resources\Cms\CatalogItems\Pages;

use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Support\PreviewsRecord;
use Filament\Resources\Pages\Page;

class PreviewCatalogItem extends Page
{
    use PreviewsRecord;

    protected static string $resource = CatalogItemResource::class;
}
