<?php

namespace App\Filament\Resources\Shop\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Acces la resursele magazinului: VIEW pentru listare, EDIT pentru modificări. Nimic nu se șterge din admin. */
trait ShopAccess
{
    public static function viewAbility(): string
    {
        return defined(static::class.'::VIEW') ? static::VIEW : 'shop.view';
    }

    public static function editAbility(): string
    {
        return defined(static::class.'::EDIT') ? static::EDIT : 'shop.manage';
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
        return false;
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
}
