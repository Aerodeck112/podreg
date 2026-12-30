<?php

namespace App\Filament\Resources\Crm\Templates\Pages;

use App\Filament\Resources\Crm\Templates\OfferTemplateResource;
use Filament\Resources\Pages\ManageRecords;

class ManageOfferTemplates extends ManageRecords
{
    protected static string $resource = OfferTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
