<?php

namespace App\Domain\Pricing;

use App\Support\Money;

/**
 * Result of the single server-side calculation service. `toPublicArray()` is the ONLY
 * representation allowed to reach HTML/JS/public API/metadata/chat. It never contains
 * unit rates of the generic configurator, and contains no totals when visibility is email_only.
 */
final class QuoteResult
{
    /** @param QuoteLine[] $lines */
    public function __construct(
        public readonly string $kind,            // model|generic|sku
        public readonly array $lines,
        public readonly ?Money $known,           // sum of known amounts in the price's own VAT mode (null => nothing computable)
        public readonly string $vatMode,         // included|excluded|unknown
        public readonly ?int $vatRateBp,
        public readonly ?Money $net,
        public readonly ?Money $vat,
        public readonly ?Money $gross,
        public readonly bool $isFrom,
        public readonly bool $requiresOffer,     // "Necesită ofertă"
        public readonly bool $isComplete,        // false => known part only, must not be shown as final total
        public readonly string $visibility,      // public|email_only|none
        public readonly ?string $blockedReason,  // why automatic calculation is blocked for the base price
        public readonly ?string $deliveryTerms,
        public readonly array $conditions,
        public readonly ?string $validUntil,
        public readonly string $priceHash,
        public readonly array $input,
        public readonly array $internal = [],    // private data (e.g. generic rate) — stored in quotes.snapshot only
    ) {}

    public function toPublicArray(string $locale = 'ro'): array
    {
        $showAmounts = $this->visibility === 'public';

        return [
            'kind' => $this->kind,
            'visibility' => $this->visibility,
            'requires_offer' => $this->requiresOffer,
            'is_complete' => $this->isComplete,
            'is_from' => $this->isFrom,
            'blocked_reason' => $this->blockedReason,
            'vat_mode' => $this->vatMode,
            'vat_rate_bp' => $showAmounts ? $this->vatRateBp : null,
            'currency' => $showAmounts ? $this->known?->currency : null,
            'lines' => array_map(function (QuoteLine $l) use ($locale, $showAmounts) {
                $a = $l->toArray($locale);
                if (! $showAmounts) {
                    $a['amount_minor'] = null;
                    $a['amount'] = null;
                }

                return $a;
            }, $this->lines),
            'known' => $showAmounts ? $this->known?->format($locale) : null,
            'known_minor' => $showAmounts ? $this->known?->minor : null,
            'net' => $showAmounts ? $this->net?->format($locale) : null,
            'vat' => $showAmounts ? $this->vat?->format($locale) : null,
            'gross' => $showAmounts ? $this->gross?->format($locale) : null,
            'delivery_terms' => $this->deliveryTerms,
            'conditions' => $this->conditions,
            'valid_until' => $this->validUntil,
            'price_hash' => $this->priceHash,
            'input' => $this->input,
        ];
    }

    /** Full internal snapshot for quotes/offers/orders (never sent to the browser). */
    public function toSnapshot(string $locale = 'ro'): array
    {
        $public = $this->toPublicArray($locale);
        $all = $public;
        $all['lines'] = array_map(fn (QuoteLine $l) => $l->toArray($locale), $this->lines);
        foreach (['known', 'net', 'vat', 'gross'] as $k) {
            $all[$k] = $this->{$k}?->format($locale);
            $all[$k.'_minor'] = $this->{$k}?->minor;
        }
        $all['currency'] = $this->known?->currency;
        $all['vat_rate_bp'] = $this->vatRateBp;
        $all['internal'] = $this->internal;
        $all['calculated_at'] = now()->toIso8601String();

        return $all;
    }
}
