<?php

namespace App\Filament\Resources\Ops\Users\Pages;

use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\Reauth;
use App\Filament\Resources\Ops\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var array<string, mixed> */
    private array $before = [];

    protected function getHeaderActions(): array
    {
        return []; // fără ștergere
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $record */
        $record = $this->record;
        abort_unless(UserResource::canManage($record), 403);

        Reauth::ensure($data[Reauth::FIELD] ?? null, 'user.update', 'data.'.Reauth::FIELD);
        unset($data[Reauth::FIELD]);

        $self = $record->is(auth()->user());
        if ($self) {
            // propriul cont: rolul și starea nu se pot schimba de aici
            unset($data['role'], $data['is_active']);
        } elseif (isset($data['role']) && ! array_key_exists((string) $data['role'], UserResource::assignableRoles())) {
            throw ValidationException::withMessages(['data.role' => 'Nu poți acorda acest rol.']);
        }

        $this->before = ['name' => $record->name, 'email' => $record->email, 'role' => $record->role?->value, 'is_active' => $record->is_active];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $allowed = array_intersect_key($data, array_flip(['name', 'email', 'role', 'is_active', 'locale', 'must_reset_password', 'password']));
        if (isset($allowed['email'])) {
            $allowed['email'] = mb_strtolower($allowed['email']);
        }
        $record->forceFill($allowed)->save();

        return $record;
    }

    protected function afterSave(): void
    {
        /** @var User $record */
        $record = $this->record;
        $after = ['name' => $record->name, 'email' => $record->email, 'role' => $record->role?->value, 'is_active' => $record->is_active];
        $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $this->before)));
        if ($record->wasChanged('password')) {
            $changed[] = 'password';
        }
        if ($changed) {
            Audit::log(in_array('role', $changed, true) ? 'user.role_changed' : 'user.updated', $record, $this->before, $after + ['changed' => $changed]);
        }
    }
}
