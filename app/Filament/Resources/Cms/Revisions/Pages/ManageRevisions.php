<?php

namespace App\Filament\Resources\Cms\Revisions\Pages;

use App\Filament\Resources\Cms\Revisions\RevisionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageRevisions extends ManageRecords
{
    protected static string $resource = RevisionResource::class;

    protected function getHeaderActions(): array
    {
        return RevisionResource::headerActions();
    }
}
