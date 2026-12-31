<?php

namespace App\Filament\Resources\Shop\Support;

use App\Domain\Shop\ShopException;
use App\Support\Money;
use Filament\Notifications\Notification;

/** Elemente comune pentru zona „Magazin” din admin. */
final class Shop
{
    public const GROUP = 'Magazin';

    public const TZ = 'Europe/Bucharest';

    public const CURRENCIES = ['RON' => 'RON', 'EUR' => 'EUR'];

    public const VAT_MODES = ['included' => 'TVA inclus', 'excluded' => 'fără TVA (se adaugă)', 'unknown' => 'necunoscut — blochează totalul'];

    public static function money(?int $minor, ?string $currency): string
    {
        return $minor === null || ! $currency ? '—' : Money::of($minor, $currency)->format('ro', true);
    }

    public static function dt($value): string
    {
        return $value ? $value->timezone(self::TZ)->format('d.m.Y H:i') : '—';
    }

    /** Rulează o operațiune de domeniu și arată rezultatul ca notificare (erorile de domeniu sunt mesaje, nu excepții 500). */
    public static function run(\Closure $fn, string $ok): bool
    {
        try {
            $fn();
        } catch (ShopException $e) {
            Notification::make()->danger()->title('Operațiune refuzată')->body($e->getMessage())->persistent()->send();

            return false;
        }
        Notification::make()->success()->title($ok)->send();

        return true;
    }
}
