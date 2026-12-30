<?php

namespace App\Domain\Offers;

use App\Domain\Pricing\PricingService;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Offer arithmetic — exact, no floats. Order of operations:
 *   1. line_total = round_half_up(qty × unit_price) per line (qty: exact decimal, 3 places);
 *   2. subtotal   = Σ line_total of counted lines (mandatory lines + optional lines that are ticked);
 *      unticked optional lines are listed but never added;
 *   3. discount   = fixed amount or percentage of the subtotal (never more than the subtotal), BEFORE VAT;
 *   4. base       = subtotal − discount + transport + assembly (when given as amounts in the same currency);
 *   5. VAT        = PricingService::vat(base, vat_mode, vat_rate_bp) — the single VAT implementation:
 *        excluded → vat = base × rate, total = base + vat (without a rate: total = base, "fără TVA");
 *        included → base already contains VAT: total = base, vat = base − base/(1+rate) (informative, no double taxation);
 *        unknown  → no VAT figure, total = base ("regim TVA de confirmat").
 */
class OfferTotals
{
    public function __construct(private PricingService $pricing) {}

    /** Normalise any DB/form quantity to an exact decimal string with 3 places (HALF_UP). */
    public static function qty(mixed $qty): string
    {
        if ($qty === null || $qty === '') {
            return '0.000';
        }
        if (is_float($qty)) {
            $qty = sprintf('%.6F', $qty);
        }
        $s = str_replace([' ', ','], ['', '.'], trim((string) $qty));
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            throw new \InvalidArgumentException("Cantitate invalidă: {$qty}");
        }

        return (string) BigDecimal::of($s)->toScale(3, RoundingMode::HalfUp);
    }

    public static function lineTotalMinor(mixed $qty, int $unitPriceMinor, string $currency): int
    {
        return Money::of($unitPriceMinor, $currency)->times(self::qty($qty))->minor;
    }

    public static function counts(OfferItem $item): bool
    {
        return ! $item->is_optional || $item->is_selected;
    }

    /**
     * Pure calculation (nothing is saved).
     *
     * @return array{currency:string,vat_mode:string,vat_rate_bp:?int,lines:array<int,int>,subtotal_minor:int,optional_unselected_minor:int,
     *   discount_minor:int,transport_minor:int,assembly_minor:int,base_minor:int,net_minor:?int,vat_minor:?int,gross_minor:?int,total_minor:int}
     */
    public function compute(Offer $offer): array
    {
        $currency = $offer->currency ?: 'EUR';
        $meta = $offer->meta ?? [];
        $lines = [];
        $subtotal = 0;
        $unselected = 0;
        foreach ($offer->items()->get() as $item) {
            $lt = self::lineTotalMinor($item->qty, (int) $item->unit_price_minor, $currency);
            $lines[$item->id] = $lt;
            self::counts($item) ? $subtotal += $lt : $unselected += $lt;
        }

        $discount = 0;
        if (($meta['discount_type'] ?? null) === 'percent' && isset($meta['discount_bp'])) {
            $discount = Money::of($subtotal, $currency)->percentBp((int) $meta['discount_bp'])->minor;
        } elseif (($meta['discount_type'] ?? null) === 'amount' && isset($meta['discount_value_minor'])) {
            $discount = (int) $meta['discount_value_minor'];
        }
        $discount = max(0, min($discount, max(0, $subtotal)));

        $transport = max(0, (int) ($meta['transport_minor'] ?? 0));
        $assembly = max(0, (int) ($meta['assembly_minor'] ?? 0));
        $base = $subtotal - $discount + $transport + $assembly;

        $vatMode = in_array($offer->vat_mode, ['included', 'excluded', 'unknown'], true) ? $offer->vat_mode : 'unknown';
        [$net, $vat, $gross] = $this->pricing->vat(Money::of($base, $currency), $vatMode, $offer->vat_rate_bp);

        return [
            'currency' => $currency,
            'vat_mode' => $vatMode,
            'vat_rate_bp' => $offer->vat_rate_bp,
            'lines' => $lines,
            'subtotal_minor' => $subtotal,
            'optional_unselected_minor' => $unselected,
            'discount_minor' => $discount,
            'transport_minor' => $transport,
            'assembly_minor' => $assembly,
            'base_minor' => $base,
            'net_minor' => $net?->minor,
            'vat_minor' => $vat?->minor,
            'gross_minor' => $gross?->minor,
            'total_minor' => $gross?->minor ?? $base,
        ];
    }

    /** Recalculate and persist line totals and offer totals. Refuses locked versions. */
    public function recalculate(Offer $offer): Offer
    {
        OfferImmutability::assertEditable($offer);
        $r = $this->compute($offer);
        foreach ($offer->items()->get() as $item) {
            if ((int) $item->line_total_minor !== $r['lines'][$item->id]) {
                $item->forceFill(['line_total_minor' => $r['lines'][$item->id]])->save();
            }
        }
        $offer->forceFill([
            'subtotal_minor' => $r['subtotal_minor'],
            'discount_minor' => $r['discount_minor'],
            'vat_minor' => $r['vat_minor'] ?? 0,
            'total_minor' => $r['total_minor'],
        ])->save();

        return $offer->unsetRelation('items');
    }

    /**
     * Internal cost and margin — ONLY for users with `offers.view_cost`. Callers must gate this.
     * cost_minor is the internal unit cost of a line; lines without a cost are reported as "uncosted".
     *
     * @return array{cost_minor:int,revenue_minor:int,margin_minor:int,margin_bp:?int,uncosted_lines:int}
     */
    public function costSummary(Offer $offer): array
    {
        $currency = $offer->currency ?: 'EUR';
        $cost = $revenue = $uncosted = 0;
        foreach ($offer->items()->get() as $item) {
            if (! self::counts($item)) {
                continue;
            }
            if ($item->cost_minor === null) {
                $uncosted++;

                continue;
            }
            $cost += self::lineTotalMinor($item->qty, (int) $item->cost_minor, $currency);
            $revenue += self::lineTotalMinor($item->qty, (int) $item->unit_price_minor, $currency);
        }
        $margin = $revenue - $cost;

        return [
            'cost_minor' => $cost,
            'revenue_minor' => $revenue,
            'margin_minor' => $margin,
            'margin_bp' => $revenue > 0 ? BigDecimal::of($margin)->multipliedBy(10000)->dividedBy($revenue, 0, RoundingMode::HalfUp)->toInt() : null,
            'uncosted_lines' => $uncosted,
        ];
    }
}
