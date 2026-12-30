<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;

/**
 * Immutable money in minor units (bani / eurocenți). No floats, no implicit FX.
 * Rounding rule for the whole platform: HALF_UP to 2 decimals, applied once per computed line.
 */
final class Money implements JsonSerializable
{
    public function __construct(public readonly int $minor, public readonly string $currency)
    {
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException("Monedă invalidă: {$currency}");
        }
    }

    public static function of(int $minor, string $currency): self
    {
        return new self($minor, strtoupper($currency));
    }

    /** @param string $decimal exact decimal string, e.g. "56960.00" */
    public static function fromDecimal(string $decimal, string $currency): self
    {
        $minor = BigDecimal::of($decimal)->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();

        return new self($minor, strtoupper($currency));
    }

    public function plus(Money $o): self
    {
        $this->assertSame($o);

        return new self($this->minor + $o->minor, $this->currency);
    }

    public function minus(Money $o): self
    {
        $this->assertSame($o);

        return new self($this->minor - $o->minor, $this->currency);
    }

    /** Multiply by an exact decimal quantity (string), rounding HALF_UP to minor unit. */
    public function times(string|int $qty): self
    {
        $minor = BigDecimal::of($this->minor)->multipliedBy(BigDecimal::of((string) $qty))->toScale(0, RoundingMode::HalfUp)->toInt();

        return new self($minor, $this->currency);
    }

    /** Percentage in basis points (2100 = 21%). */
    public function percentBp(int $bp): self
    {
        $minor = BigDecimal::of($this->minor)->multipliedBy($bp)->dividedBy(10000, 0, RoundingMode::HalfUp)->toInt();

        return new self($minor, $this->currency);
    }

    /** Net part of a gross (VAT-included) amount. */
    public function netFromGrossBp(int $bp): self
    {
        $minor = BigDecimal::of($this->minor)->multipliedBy(10000)->dividedBy(10000 + $bp, 0, RoundingMode::HalfUp)->toInt();

        return new self($minor, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function greaterThan(Money $o): bool
    {
        $this->assertSame($o);

        return $this->minor > $o->minor;
    }

    public function decimal(): string
    {
        return (string) BigDecimal::ofUnscaledValue($this->minor, 2);
    }

    /** Localized display, e.g. "56.960 EUR" (ro) — decimals hidden when zero unless forced. */
    public function format(string $locale = 'ro', bool $forceDecimals = false): string
    {
        [$dec, $thou] = match ($locale) {
            'en' => ['.', ','],
            'fr' => [',', "\u{202F}"],
            'bg' => [',', "\u{00A0}"],
            default => [',', '.'],
        };
        $neg = $this->minor < 0 ? '-' : '';
        $abs = abs($this->minor);
        $int = intdiv($abs, 100);
        $frac = $abs % 100;
        $s = $neg.number_format($int, 0, '', $thou);
        if ($forceDecimals || $frac !== 0) {
            $s .= $dec.str_pad((string) $frac, 2, '0', STR_PAD_LEFT);
        }
        $cur = $this->currency === 'RON' && $locale === 'ro' ? 'lei' : $this->currency;

        return $s.' '.$cur;
    }

    private function assertSame(Money $o): void
    {
        if ($o->currency !== $this->currency) {
            throw new InvalidArgumentException("Monede diferite ({$this->currency} vs {$o->currency}): conversia implicită este interzisă.");
        }
    }

    public function jsonSerialize(): array
    {
        return ['minor' => $this->minor, 'currency' => $this->currency];
    }
}
