<?php

namespace App\Filament\Resources\Cms\Redirects\Pages;

use App\Filament\Resources\Cms\Redirects\RedirectResource;
use Filament\Resources\Pages\ManageRecords;

class ManageRedirects extends ManageRecords
{
    protected static string $resource = RedirectResource::class;

    protected function getHeaderActions(): array
    {
        return RedirectResource::headerActions();
    }
}
