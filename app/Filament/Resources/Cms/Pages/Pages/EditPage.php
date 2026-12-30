<?php

namespace App\Filament\Resources\Cms\Pages\Pages;

use App\Filament\Resources\Cms\Pages\PageResource;
use App\Filament\Support\ManagesCmsRecord;
use App\Filament\Support\PublishActions;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class EditPage extends EditRecord
{
    use ManagesCmsRecord;

    protected static string $resource = PageResource::class;

    public function getTitle(): string|Htmlable
    {
        return (string) ($this->getRecord()->t('title', 'ro') ?: 'Pagină');
    }

    public function getSubheading(): ?string
    {
        $r = $this->getRecord();

        return $r->status === 'published' ? 'Publicată în: '.implode(', ', array_map('strtoupper', $r->published_locales ?? [])) : 'Ciornă — nu apare pe site';
    }

    protected function cmsExtraSave(array $data): array
    {
        if (array_key_exists('code', $data) && blank($data['code'])) {
            unset($data['code']);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Previzualizare')->icon('heroicon-o-eye')->color('gray')
                ->url(fn () => PageResource::getUrl('preview', ['record' => $this->getRecord()])),
            PublishActions::publish(fn () => $this->getRecord()),
            PublishActions::unpublish(fn () => $this->getRecord()),
            DeleteAction::make()->visible(fn (Model $record) => PageResource::canDelete($record) && ! (method_exists($record, 'trashed') && $record->trashed()))->label('Șterge')->modalHeading('Ștergi pagina?'),
            RestoreAction::make()->visible(fn (Model $record) => PageResource::canRestore($record) && $record->trashed())->label('Recuperează'),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Salvat. Versiunea anterioară rămâne în Istoric.';
    }
}
