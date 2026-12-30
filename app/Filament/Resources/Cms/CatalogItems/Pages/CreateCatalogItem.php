<?php

namespace App\Filament\Resources\Cms\CatalogItems\Pages;

use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Resources\Cms\CatalogItems\Schemas\CatalogItemForm;
use App\Filament\Support\ManagesCmsRecord;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;

/** "Adaugă model": six short steps; only the title, category and price mode are mandatory. */
class CreateCatalogItem extends CreateRecord
{
    use HasWizard;
    use ManagesCmsRecord, ManagesItemExtras {
        ManagesItemExtras::cmsOptions insteadof ManagesCmsRecord;
        ManagesItemExtras::cmsExtraFill insteadof ManagesCmsRecord;
        ManagesItemExtras::cmsExtraSave insteadof ManagesCmsRecord;
        ManagesItemExtras::cmsAfterPersist insteadof ManagesCmsRecord;
    }

    protected static string $resource = CatalogItemResource::class;

    protected static ?string $title = 'Adaugă model';

    protected static bool $canCreateAnother = false;

    public function getSteps(): array
    {
        $steps = [];
        foreach (CatalogItemForm::steps(creating: true) as $key => $step) {
            $steps[] = Step::make($step['label'])->key($key)->icon($step['icon'])->description($step['description'])->schema($step['schema']);
        }

        return $steps;
    }

    /** every step except the first can be skipped: the checklist on the edit page shows what is still missing */
    protected function hasSkippableSteps(): bool
    {
        return true;
    }

    protected function getSubmitFormAction(): Action
    {
        return parent::getSubmitFormAction()->label('Salvează modelul');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Model salvat ca ciornă';
    }

    protected function getRedirectUrl(): string
    {
        return CatalogItemResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
