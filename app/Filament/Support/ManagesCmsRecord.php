<?php

namespace App\Filament\Support;

use App\Domain\Cms\RevisionService;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;

/**
 * Shared behaviour of CMS Create/Edit pages: sanitize + translator guard on save,
 * a revision at every save, periodic autosave (edit pages).
 *
 * The page declares: protected function cmsOptions(): array  → ['html' => [...], 'lists' => [...]]
 */
trait ManagesCmsRecord
{
    protected function cmsOptions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->cmsExtraFill(CmsFormData::forForm($data, $this->cmsOptions()));
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(Cms::canEdit(), 403);

        return $this->cmsExtraSave(CmsFormData::prepare(static::getResource()::getModel(), $data, null, $this->cmsOptions()));
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();
        if (RevisionService::supports($record)) {
            app(RevisionService::class)->ensureBaseline($record);
        }

        return $this->cmsExtraSave(CmsFormData::prepare(static::getResource()::getModel(), $data, $record, $this->cmsOptions()));
    }

    protected function afterCreate(): void
    {
        $this->cmsAfterPersist($this->getRecord(), created: true);
        $this->recordRevision('Creat');
    }

    protected function afterSave(): void
    {
        $this->cmsAfterPersist($this->getRecord(), created: false);
        $this->recordRevision(null);
    }

    /** hook: extra keys for the form (media sets, etc.) */
    protected function cmsExtraFill(array $data): array
    {
        return $data;
    }

    /** hook: pull non-column keys out of the form data before it is written */
    protected function cmsExtraSave(array $data): array
    {
        return $data;
    }

    /** hook: after the record is written (sync media, create price…) */
    protected function cmsAfterPersist(Model $record, bool $created): void {}

    protected function recordRevision(?string $note): void
    {
        $record = $this->getRecord();
        if (RevisionService::supports($record)) {
            app(RevisionService::class)->record($record->refresh(), 'manual', $note);
        }
    }

    #[On('cms-content-restored')]
    public function refillAfterRestore(): void
    {
        if (method_exists($this, 'getRecord') && $this->getRecord()?->exists) {
            $this->getRecord()->refresh();
            $this->fillForm();
        }
    }

    /** Called every ~45 s by the autosave script on edit pages. Stores the unsaved form state as a revision. */
    #[Renderless]
    public function autosave(): void
    {
        $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
        if (! $record?->exists || ! RevisionService::supports($record) || ! (Cms::canEdit() || Cms::canTranslate())) {
            return;
        }
        try {
            $state = $this->form->getStateSnapshot(); // dehydrated, NOT validated
            $prepared = CmsFormData::prepare($record::class, $this->cmsAutosaveState($state), $record, $this->cmsOptions() + ['validate_blocks' => false]);
        } catch (\Throwable) {
            return; // an incomplete form must never break typing
        }
        $service = app(RevisionService::class);
        $fields = array_flip(RevisionService::fields($record));
        $prepared = array_intersect_key($prepared, $fields);
        $current = array_intersect_key($service->snapshot($record), $prepared);
        if ($service->diff($current, $prepared) === []) {
            return; // nothing unsaved
        }
        $service->autosave($record, $prepared);
    }

    /** hook: raw form state → something prepare() accepts (drop uploads in progress etc.) */
    protected function cmsAutosaveState(array $state): array
    {
        return $this->cmsExtraSave($state);
    }
}
