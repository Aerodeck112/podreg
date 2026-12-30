<?php

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Role rules for every CMS resource:
 *  - cms.view      → list / open
 *  - cms.edit      → create, edit everything (editor, admin)
 *  - cms.translate → open the edit form, non-RO fields only (enforced again on save by CmsFormData)
 *  - cms.delete / cms.publish → editor, admin. Translators can do neither.
 */
trait CmsResourceAccess
{
    public static function canAccess(): bool
    {
        return Cms::canView();
    }

    public static function canViewAny(): bool
    {
        return Cms::canView();
    }

    public static function canView(Model $record): bool
    {
        return Cms::canView();
    }

    public static function canCreate(): bool
    {
        return Cms::canEdit();
    }

    public static function canEdit(Model $record): bool
    {
        return Cms::canEdit() || (static::isTranslatableResource() && Cms::canTranslate());
    }

    public static function canDelete(Model $record): bool
    {
        return Cms::canEdit() && Cms::canDelete();
    }

    public static function canDeleteAny(): bool
    {
        return Cms::canEdit() && Cms::canDelete();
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
        return Cms::canEdit();
    }

    public static function canRestoreAny(): bool
    {
        return Cms::canEdit();
    }

    public static function canReorder(): bool
    {
        return Cms::canEdit();
    }

    public static function canReplicate(Model $record): bool
    {
        return Cms::canEdit();
    }

    protected static function isTranslatableResource(): bool
    {
        return true;
    }
}
