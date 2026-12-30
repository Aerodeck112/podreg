<?php

namespace App\Filament\Resources\Crm\Contacts\Pages;

use App\Filament\Resources\Crm\Contacts\ContactResource;
use App\Models\Contact;
use Filament\Resources\Pages\EditRecord;

class EditContact extends EditRecord
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['email_normalized'] = Contact::normalizeEmail($data['email'] ?? null);
        $data['phone_normalized'] = Contact::normalizePhone($data['phone'] ?? null);
        $data['country'] = filled($data['country'] ?? null) ? strtoupper($data['country']) : null;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ContactResource::getUrl();
    }
}
