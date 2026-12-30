<?php

namespace App\Filament\Resources\Cms\Media\Pages;

use App\Filament\Resources\Cms\Media\MediaResource;
use Filament\Resources\Pages\ManageRecords;

class ManageMedia extends ManageRecords
{
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return MediaResource::headerActions();
    }
}
