<?php

namespace App\Filament\Resources\Cms\Categories\Pages;

use App\Filament\Resources\Cms\Categories\CategoryResource;
use App\Filament\Support\ManagesCmsRecord;
use App\Filament\Support\PublishActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditCategory extends EditRecord
{
    use ManagesCategoryCover, ManagesCmsRecord {
        ManagesCategoryCover::cmsExtraFill insteadof ManagesCmsRecord;
        ManagesCategoryCover::cmsExtraSave insteadof ManagesCmsRecord;
        ManagesCategoryCover::cmsAfterPersist insteadof ManagesCmsRecord;
    }

    protected static string $resource = CategoryResource::class;

    public function getTitle(): string|Htmlable
    {
        return (string) ($this->getRecord()->t('title', 'ro') ?: 'Categorie');
    }

    protected function getHeaderActions(): array
    {
        return [
            PublishActions::publish(fn () => $this->getRecord()),
            PublishActions::unpublish(fn () => $this->getRecord()),
        ];
    }
}
