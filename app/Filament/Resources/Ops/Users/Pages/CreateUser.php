<?php

namespace App\Filament\Resources\Ops\Users\Pages;

use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\Reauth;
use App\Filament\Resources\Ops\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        Reauth::ensure($data[Reauth::FIELD] ?? null, 'user.create', 'data.'.Reauth::FIELD);
        unset($data[Reauth::FIELD]);

        if (! array_key_exists((string) ($data['role'] ?? ''), UserResource::assignableRoles())) {
            throw ValidationException::withMessages(['data.role' => 'Nu poți acorda acest rol.']);
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $class = static::getModel();
        $user = new $class;
        // role / is_active / must_reset_password se setează explicit (nu prin mass-assignment din cerere)
        $user->forceFill([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'locale' => $data['locale'] ?? 'ro',
            'must_reset_password' => (bool) ($data['must_reset_password'] ?? false),
        ])->save();

        return $user;
    }

    protected function afterCreate(): void
    {
        Audit::log('user.created', $this->record, null, ['email' => $this->record->email, 'role' => $this->record->role?->value]);
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('index');
    }
}
