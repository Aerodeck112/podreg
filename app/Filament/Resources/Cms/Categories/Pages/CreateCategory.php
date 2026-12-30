<?php

namespace App\Filament\Resources\Cms\Categories\Pages;

use App\Filament\Resources\Cms\Categories\CategoryResource;
use App\Filament\Support\ManagesCmsRecord;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use ManagesCategoryCover, ManagesCmsRecord {
        ManagesCategoryCover::cmsExtraFill insteadof ManagesCmsRecord;
        ManagesCategoryCover::cmsExtraSave insteadof ManagesCmsRecord;
        ManagesCategoryCover::cmsAfterPersist insteadof ManagesCmsRecord;
    }

    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Adaugă categorie';

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return CategoryResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
