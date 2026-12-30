<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Resources\Crm\Leads\LeadResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLead extends EditRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['country'] = filled($data['country'] ?? null) ? strtoupper($data['country']) : null;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);
        $changed = array_keys($record->getDirty());
        $record->save();
        if ($changed) {
            $record->log('edited', 'Datele cererii au fost modificate: '.implode(', ', $changed).'.', ['fields' => $changed]);
        }

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return LeadResource::getUrl('view', ['record' => $this->record]);
    }
}
