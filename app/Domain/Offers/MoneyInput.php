<?php

namespace App\Domain\Offers;

use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Strict money input for admin forms: "1234", "1234,56" or "1234.56" — no thousands separators,
 * so a value such as "44,875" is rejected instead of being guessed.
 */
final class MoneyInput
{
    public const PATTERN = '/^\d{1,12}([.,]\d{1,2})?$/';

    public const HELP = 'Fără separator de mii; zecimale cu virgulă sau punct (ex. 1234,56).';

    public static function toMinor(mixed $value, string $field = 'amount', bool $nullable = true): ?int
    {
        $s = trim((string) $value);
        if ($s === '') {
            if ($nullable) {
                return null;
            }
            throw ValidationException::withMessages([$field => 'Suma este obligatorie.']);
        }
        if (! preg_match(self::PATTERN, $s)) {
            throw ValidationException::withMessages([$field => "Sumă invalidă: „{$s}”. ".self::HELP]);
        }

        return Money::fromDecimal(str_replace(',', '.', $s), 'EUR')->minor;
    }

    public static function fromMinor(?int $minor): ?string
    {
        return $minor === null ? null : number_format($minor / 100, 2, ',', '');
    }

    /** "21" / "21,5" percent → basis points. */
    public static function percentToBp(mixed $value, string $field = 'percent'): ?int
    {
        $s = trim((string) $value);
        if ($s === '') {
            return null;
        }
        if (! preg_match('/^\d{1,3}([.,]\d{1,2})?$/', $s)) {
            throw ValidationException::withMessages([$field => "Procent invalid: „{$s}”."]);
        }
        $bp = Money::fromDecimal(str_replace(',', '.', $s), 'EUR')->minor;
        if ($bp > 10000) {
            throw ValidationException::withMessages([$field => 'Procentul nu poate depăși 100.']);
        }

        return $bp;
    }

    public static function bpToPercent(?int $bp): ?string
    {
        return $bp === null ? null : rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',');
    }
}
