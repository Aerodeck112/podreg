<?php

namespace App\Filament\Resources\Cms\Faqs\Pages;

use App\Filament\Resources\Cms\Faqs\FaqResource;
use Filament\Resources\Pages\ManageRecords;

class ManageFaqs extends ManageRecords
{
    protected static string $resource = FaqResource::class;

    protected function getHeaderActions(): array
    {
        return FaqResource::headerActions();
    }
}
