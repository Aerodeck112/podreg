<?php

namespace App\Filament\Resources\Cms\Reviews\Pages;

use App\Filament\Resources\Cms\Reviews\ReviewResource;
use Filament\Resources\Pages\ManageRecords;

class ManageReviews extends ManageRecords
{
    protected static string $resource = ReviewResource::class;

    protected function getHeaderActions(): array
    {
        return ReviewResource::headerActions();
    }
}
