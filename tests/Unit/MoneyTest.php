<?php

namespace Tests\Unit;

use App\Support\LegacyPriceParser;
use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_exact_arithmetic_and_rounding_half_up(): void
    {
        $this->assertSame(2250000, Money::of(37500, 'EUR')->times('60')->minor);
        $this->assertSame(1, Money::of(1, 'EUR')->times('0.5')->minor); // 0.5 → 1 (half up)
        $this->assertSame(375, Money::of(37500, 'EUR')->times('0.01')->minor);
    }

    public function test_vat_helpers_do_not_double_tax(): void
    {
        $gross = Money::of(12100, 'RON');
        $net = $gross->netFromGrossBp(2100);
        $this->assertSame(10000, $net->minor);
        $this->assertSame(2100, $gross->minus($net)->minor);
        $this->assertSame(2100, Money::of(10000, 'RON')->percentBp(2100)->minor);
    }

    public function test_never_mixes_currencies(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of(100, 'EUR')->minus(Money::of(100, 'RON'));
    }

    public function test_format(): void
    {
        $this->assertSame('56.960 EUR', Money::of(5696000, 'EUR')->format('ro'));
        $this->assertSame('56,960 EUR', Money::of(5696000, 'EUR')->format('en'));
        $this->assertSame('5.000 lei', Money::of(500000, 'RON')->format('ro'));
        $this->assertSame('22.500,50 EUR', Money::of(2250050, 'EUR')->format('ro'));
    }

    public function test_legacy_separators_are_flagged_as_ambiguous(): void
    {
        foreach (['44,875 EUR', '56.960 EUR', '11,737 RON', '5,339 EUR'] as $raw) {
            $p = LegacyPriceParser::parse($raw);
            $this->assertNull($p['amount_minor'], $raw);
            $this->assertNotNull($p['ambiguity'], $raw);
            $this->assertCount(2, $p['candidates'], $raw);
        }
        $this->assertSame('RON', LegacyPriceParser::parse('7,468 lei')['currency']);
        $ok = LegacyPriceParser::parse('1.234.567 EUR');
        $this->assertSame(123456700, $ok['amount_minor']);
        $this->assertSame(410050, LegacyPriceParser::parse('4.100,50 EUR')['amount_minor']);
        $this->assertNull(LegacyPriceParser::parse('4100')['amount_minor']); // currency missing
        $this->assertNotNull(LegacyPriceParser::parse('4100 EUR*')['ambiguity']); // asterisk note
    }
}
