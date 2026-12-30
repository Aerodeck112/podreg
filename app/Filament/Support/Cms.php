<?php

namespace App\Filament\Support;

use App\Models\User;

/** CMS permission shortcuts (abilities live in App\Enums\Role). */
final class Cms
{
    public const GROUP = 'Conținut';

    public static function user(): ?User
    {
        $u = auth()->user();

        return $u instanceof User ? $u : null;
    }

    public static function can(string $ability): bool
    {
        return (bool) self::user()?->allows($ability);
    }

    public static function canView(): bool
    {
        return self::can('cms.view');
    }

    /** full editing (editor, admin) */
    public static function canEdit(): bool
    {
        return self::can('cms.edit');
    }

    /** translator or editor: may edit non-default locales */
    public static function canTranslate(): bool
    {
        return self::can('cms.translate');
    }

    public static function canPublish(): bool
    {
        return self::can('cms.publish');
    }

    public static function canDelete(): bool
    {
        return self::can('cms.delete');
    }

    public static function canApprovePrices(): bool
    {
        return self::can('pricing.approve');
    }

    /** may the current user edit a field in this locale? */
    public static function canEditLocale(string $locale): bool
    {
        return self::canEdit() || ($locale !== config('podreg.default_locale') && self::canTranslate());
    }

    /** @return array<string, string> code => native name */
    public static function locales(): array
    {
        return array_map(fn ($l) => $l['name'], config('podreg.locales'));
    }

    public static function defaultLocale(): string
    {
        return (string) config('podreg.default_locale', 'ro');
    }
}
