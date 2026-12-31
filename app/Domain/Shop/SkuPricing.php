<?php

namespace App\Domain\Shop;

use App\Domain\Pricing\PricingService;
use App\Models\Price;
use App\Models\Shop\DeliveryCheck;
use App\Models\Shop\Sku;
use App\Support\Money;
use App\Support\Settings;

/**
 * Preț propriu SKU (prices.priceable = Sku), complet separat de estimarea pe m² și de orice alt model.
 * Regulile de aprobare/valabilitate sunt cele din Price::blockReason; TVA se calculează o singură dată,
 * pe sumă, prin PricingService::vat (același serviciu ca restul platformei).
 * Un preț „fără TVA” fără cotă proprie folosește cota implicită din setări (`pricing.default_vat_rate_bp`).
 * Dacă SKU-ul are ofertă de lansare limitată și locurile s-au terminat, NU există preț utilizabil („Necesită ofertă”).
 */
class SkuPricing
{
    public function __construct(private PricingService $pricing, private LaunchOffer $launch) {}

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

        return $p && $this->skuBlockReason($sku, $p) === null ? $p : null;
    }

    /** Motivul pentru care prețul nu poate fi folosit acum pentru acest SKU (include epuizarea ofertei de lansare). */
    public function skuBlockReason(Sku $sku, ?Price $p, int $qty = 1): ?string
    {
        return $this->blockReason($p) ?? ($this->launch->available($sku, $qty) ? null : 'launch_exhausted');
    }

    /** Cota TVA aplicabilă: cea a prețului sau, pentru „fără TVA” fără cotă proprie, cota implicită din setări. */
    public function vatRateBp(Price $p): ?int
    {
        if ($p->vat_rate_bp !== null || $p->vat_mode !== 'excluded') {
            return $p->vat_rate_bp;
        }
        $default = Settings::get('pricing.default_vat_rate_bp') ?? config('podreg.pricing.default_vat_rate_bp');

        return $default === null || $default === '' ? null : (int) $default;
    }

    /** @return array{0:?Money,1:?Money,2:?Money} [net, TVA, brut] pentru o sumă în regimul prețului */
    public function vat(Price $p, Money $amount): array
    {
        return $this->pricing->vat($amount, $p->vat_mode, $this->vatRateBp($p));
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
        $blocked = $this->skuBlockReason($sku, $price, $qty);
        if ($blocked !== null) {
            return new ShopTotals(null, null, null, null, null, 'unknown', null, null, null, null, false, ['price'], $blocked, false,
                hash('sha256', 'sku|'.$sku->id.'|none'), $qty);
        }

        $cur = $price->currency;
        $product = $price->money()->times($qty);
        $missing = [];
        $transport = $crane = $assembly = null;
        $separate = $sku->deliverySeparate();
        if ($separate) {
            // transportul și descărcarea se calculează separat: totalul de aici este al produsului, complet fără ele
        } elseif (! $check || $check->result !== 'known' || ! $check->isUsable() || $check->currency !== $cur) {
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
        $rateBp = $this->vatRateBp($price);
        [$net, $vat, $gross] = $this->pricing->vat($known, $price->vat_mode, $rateBp);
        $supply = $sku->supplyFor($qty);
        $launch = $this->launch->applies($sku);
        if ($gross === null) {
            $complete = false; // fără tratament TVA determinabil nu există sumă de plată
            $missing[] = 'vat';
        }

        $hash = hash('sha256', json_encode([
            $sku->id, $qty, $price->id, $price->version, $price->amount_minor, $cur, $price->vat_mode, $rateBp,
            $price->valid_until?->toDateString(), $check?->id, $transport?->minor, $crane?->minor, $assembly?->minor,
            $sku->deposit_type, $sku->deposit_fixed_minor, $sku->deposit_percent_bp, $sku->payment_currency,
            // clientul reconfirmă dacă între timp s-a schimbat disponibilitatea (stoc ↔ la comandă) sau regimul livrării
            ...($separate || $sku->backorder_enabled || $launch ? [$separate, $supply, $supply === 'made_to_order' ? $sku->lead_time_days : null, $launch] : []),
        ]));

        return new ShopTotals($product, null, $transport, $crane, $assembly, $price->vat_mode, $rateBp,
            $net, $vat, $gross, $complete, $missing, null, (bool) $price->is_public, $hash, $qty,
            $price->id, $price->version, $price->valid_until?->toDateString(), $separate, $supply, $launch);
    }
}
