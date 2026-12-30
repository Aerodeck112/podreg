<?php

namespace App\Filament\Resources\Crm\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Access rules for CRM resources. Each resource declares VIEW and EDIT abilities
 * (e.g. crm.view / crm.edit, offers.view / offers.edit). Deleting needs the EDIT ability.
 */
trait CrmResourceAccess
{
    public static function viewAbility(): string
    {
        return defined(static::class.'::VIEW') ? static::VIEW : 'crm.view';
    }

    public static function editAbility(): string
    {
        return defined(static::class.'::EDIT') ? static::EDIT : 'crm.edit';
    }

    public static function canAccess(): bool
    {
        return Gate::allows(static::viewAbility());
    }

    public static function canViewAny(): bool
    {
        return Gate::allows(static::viewAbility());
    }

    public static function canView(Model $record): bool
    {
        return Gate::allows(static::viewAbility());
    }

    public static function canCreate(): bool
    {
        return Gate::allows(static::editAbility());
    }

    public static function canEdit(Model $record): bool
    {
        return Gate::allows(static::editAbility());
    }

    public static function canDelete(Model $record): bool
    {
        return Gate::allows(static::editAbility());
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }

    public static function canForceDeleteAny(): bool
    {
        return false;
    }

    public static function canRestore(Model $record): bool
    {
        return Gate::allows(static::editAbility());
    }
}
