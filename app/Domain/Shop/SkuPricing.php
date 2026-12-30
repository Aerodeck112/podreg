<?php

namespace App\Domain\Shop;

use App\Domain\Pricing\PricingService;
use App\Models\Price;
use App\Models\Shop\DeliveryCheck;
use App\Models\Shop\Sku;
use App\Support\Money;

/**
 * Preț propriu SKU (prices.priceable = Sku), complet separat de estimarea pe m² și de orice alt model.
 * Regulile de aprobare/valabilitate sunt cele din Price::blockReason; TVA se calculează o singură dată,
 * pe sumă, prin PricingService::vat (același serviciu ca restul platformei).
 */
class SkuPricing
{
    public function __construct(private PricingService $pricing) {}

    public function basePrice(Sku $sku): ?Price
    {
        $prices = $sku->prices()->where('kind', 'base')->get();

        return $prices->where('approval_status', 'approved')->sortByDesc('version')->first()
            ?? $prices->where('approval_status', '!=', 'retired')->sortByDesc('version')->first();
    }

    /** Prețul utilizabil acum (aprobat, valid, neambiguu, sumă fixă) sau NULL. */
    public function confirmedPrice(Sku $sku): ?Price
    {
        $p = $this->basePrice($sku);

        return $p && $this->blockReason($p) === null ? $p : null;
    }

    public function blockReason(?Price $p): ?string
    {
        if (! $p) {
            return 'missing';
        }
        if ($r = $p->blockReason()) {
            return $r;
        }

        return $p->basis !== 'fixed' ? 'not_fixed' : null;
    }

    public function totals(Sku $sku, int $qty = 1, ?DeliveryCheck $check = null): ShopTotals
    {
        $qty = max(1, $qty);
        $price = $this->basePrice($sku);
        $blocked = $this->blockReason($price);
        if ($blocked !== null) {
            return new ShopTotals(null, null, null, null, null, 'unknown', null, null, null, null, false, ['price'], $blocked, false,
                hash('sha256', 'sku|'.$sku->id.'|none'), $qty);
        }

        $cur = $price->currency;
        $product = $price->money()->times($qty);
        $missing = [];
        $transport = $crane = $assembly = null;
        if (! $check || $check->result !== 'known' || ! $check->isUsable() || $check->currency !== $cur) {
            $missing[] = 'delivery';
        } else {
            $transport = $check->transport_minor !== null ? Money::of($check->transport_minor, $cur) : null;
            $crane = $check->crane_minor !== null ? Money::of($check->crane_minor, $cur) : null;
            $assembly = $check->assembly_minor !== null ? Money::of($check->assembly_minor, $cur) : null;
            if ($transport === null) {
                $missing[] = 'transport';
            }
        }

        $known = $product;
        foreach ([$transport, $crane, $assembly] as $part) {
            if ($part) {
                $known = $known->plus($part);
            }
        }
        $complete = $missing === [];
        [$net, $vat, $gross] = $this->pricing->vat($known, $price->vat_mode, $price->vat_rate_bp);
        if ($gross === null) {
            $complete = false; // fără tratament TVA determinabil nu există sumă de plată
            $missing[] = 'vat';
        }

        $hash = hash('sha256', json_encode([
            $sku->id, $qty, $price->id, $price->version, $price->amount_minor, $cur, $price->vat_mode, $price->vat_rate_bp,
            $price->valid_until?->toDateString(), $check?->id, $transport?->minor, $crane?->minor, $assembly?->minor,
            $sku->deposit_type, $sku->deposit_fixed_minor, $sku->deposit_percent_bp, $sku->payment_currency,
        ]));

        return new ShopTotals($product, null, $transport, $crane, $assembly, $price->vat_mode, $price->vat_rate_bp,
            $net, $vat, $gross, $complete, $missing, null, (bool) $price->is_public, $hash, $qty,
            $price->id, $price->version, $price->valid_until?->toDateString());
    }
}
