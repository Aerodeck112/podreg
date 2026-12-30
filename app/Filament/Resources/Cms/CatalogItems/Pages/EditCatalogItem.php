<?php

namespace App\Filament\Resources\Cms\CatalogItems\Pages;

use App\Domain\Cms\PublishChecklist;
use App\Domain\Cms\Publisher;
use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Support\Cms;
use App\Filament\Support\ManagesCmsRecord;
use App\Filament\Support\PublishActions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class EditCatalogItem extends EditRecord
{
    use ManagesCmsRecord, ManagesItemExtras {
        ManagesItemExtras::cmsOptions insteadof ManagesCmsRecord;
        ManagesItemExtras::cmsExtraFill insteadof ManagesCmsRecord;
        ManagesItemExtras::cmsExtraSave insteadof ManagesCmsRecord;
        ManagesItemExtras::cmsAfterPersist insteadof ManagesCmsRecord;
    }

    protected static string $resource = CatalogItemResource::class;

    public function getTitle(): string|Htmlable
    {
        return (string) ($this->getRecord()->t('title', 'ro') ?: 'Model');
    }

    public function getSubheading(): ?string
    {
        $r = $this->getRecord();
        if ($r->trashed()) {
            return 'Model șters';
        }

        return $r->status === 'published'
            ? 'Publicat în: '.implode(', ', array_map('strtoupper', $r->published_locales ?? []))
            : 'Ciornă — nu apare pe site';
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Conținut';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Previzualizare')->icon('heroicon-o-eye')->color('gray')
                ->url(fn () => CatalogItemResource::getUrl('preview', ['record' => $this->getRecord()])),
            PublishActions::publish(fn () => $this->getRecord(), function (array $locales) {
                return collect(app(PublishChecklist::class)->for($this->getRecord(), $locales))->where('ok', false)->where('blocking', false)->pluck('label')->all();
            }),
            PublishActions::unpublish(fn () => $this->getRecord()),
            ActionGroup::make([
                CatalogItemResource::duplicateAction()->record(fn () => $this->getRecord()),
                DeleteAction::make()->visible(fn (Model $record) => CatalogItemResource::canDelete($record) && ! (method_exists($record, 'trashed') && $record->trashed()))->label('Șterge')->modalHeading('Ștergi modelul?')->modalDescription('Îl poți recupera din lista de modele, filtrul „Șterse”.'),
                RestoreAction::make()->visible(fn (Model $record) => CatalogItemResource::canRestore($record) && $record->trashed())->label('Recuperează'),
            ]),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return Cms::canEdit() ? 'Salvat. Versiunea anterioară rămâne în Istoric.' : 'Traducere salvată';
    }

    /** used by the checklist view */
    public function publisher(): Publisher
    {
        return app(Publisher::class);
    }
}
