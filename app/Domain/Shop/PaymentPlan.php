<?php

namespace App\Domain\Shop;

use App\Models\Shop\BankAccount;
use App\Models\Shop\FxRule;
use App\Models\Shop\Sku;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Moneda de plată, conversia (numai cu regulă de curs aprobată și valabilă) și suma de virat acum.
 * Nu se scad și nu se compară niciodată monede diferite.
 */
final class PaymentPlan
{
    private function __construct(
        public readonly Money $totalPrice,     // brut, în moneda prețului
        public readonly Money $total,          // brut, în moneda de plată
        public readonly ?array $fx,            // snapshot regulă de curs (dacă s-a convertit)
        public readonly ?Money $deposit,       // NULL dacă regula de avans nu permite avans
        public readonly bool $allowFull,
        public readonly BankAccount $bank,
    ) {}

    public static function payCurrency(Sku $sku, string $priceCurrency): string
    {
        return strtoupper($sku->payment_currency ?: $priceCurrency);
    }

    /** @throws ShopException */
    public static function for(Sku $sku, Money $gross): self
    {
        $pay = self::payCurrency($sku, $gross->currency);
        $fx = null;
        $total = $gross;
        if ($pay !== $gross->currency) {
            $rule = FxRule::activeFor($gross->currency, $pay);
            if (! $rule) {
                throw new ShopException('fx_rule_missing', __('Plata în :pay pentru un preț în :price necesită o regulă de curs aprobată și valabilă.', ['pay' => $pay, 'price' => $gross->currency]));
            }
            $minor = BigDecimal::of($gross->minor)->multipliedBy(BigDecimal::of($rule->rate))->toScale(0, RoundingMode::HalfUp)->toInt();
            $total = Money::of($minor, $pay);
            $fx = $rule->snapshot();
        }

        $bank = BankAccount::activeFor($pay);
        if (! $bank) {
            throw new ShopException('bank_account_missing', __('Nu există un cont bancar activ și aprobat în :cur.', ['cur' => $pay]));
        }

        $deposit = match ($sku->deposit_type) {
            'fixed' => $sku->deposit_fixed_minor !== null ? Money::of($sku->deposit_fixed_minor, $pay) : null,
            'percent' => $sku->deposit_percent_bp ? $total->percentBp($sku->deposit_percent_bp) : null,
            default => null,
        };
        if ($sku->deposit_type === null || ($sku->deposit_type !== 'none' && $deposit === null)) {
            throw new ShopException('deposit_rule_missing', __('Regula de avans nu este definită.'));
        }
        // avansul trebuie să fie strict între 0 și total
        if ($deposit !== null && ($deposit->minor <= 0 || $deposit->minor >= $total->minor)) {
            throw new ShopException('deposit_invalid', __('Avansul configurat nu este valid față de total.'));
        }
        $allowFull = $sku->allow_full_payment || $deposit === null;

        return new self($gross, $total, $fx, $deposit, $allowFull, $bank);
    }

    /** @return string[] deposit|full */
    public function choices(): array
    {
        return array_values(array_filter([$this->deposit ? 'deposit' : null, $this->allowFull ? 'full' : null]));
    }

    /** @throws ShopException */
    public function dueNow(string $choice): Money
    {
        if (! in_array($choice, $this->choices(), true)) {
            throw new ShopException('payment_choice_invalid', __('Modul de plată ales nu este disponibil.'));
        }

        return $choice === 'deposit' ? $this->deposit : $this->total;
    }
}
