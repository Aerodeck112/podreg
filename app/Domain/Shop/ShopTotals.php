<?php

namespace App\Domain\Shop;

use App\Support\Money;

/**
 * Rezultatul calculului pentru un SKU + livrare. Componentele NULL sunt necunoscute.
 * `isComplete` = toate costurile obligatorii sunt cunoscute; altfel NU există total final.
 */
final class ShopTotals
{
    /** @param string[] $missing componente obligatorii fără cost (transport|crane|assembly|delivery|price) */
    public function __construct(
        public readonly ?Money $product,
        public readonly ?Money $options,
        public readonly ?Money $transport,
        public readonly ?Money $crane,
        public readonly ?Money $assembly,
        public readonly string $vatMode,
        public readonly ?int $vatRateBp,
        public readonly ?Money $net,
        public readonly ?Money $vat,
        public readonly ?Money $gross,
        public readonly bool $isComplete,
        public readonly array $missing,
        public readonly ?string $blockedReason,
        public readonly bool $isPublic,
        public readonly string $priceHash,
        public readonly int $qty,
        public readonly ?int $priceId = null,
        public readonly ?int $priceVersion = null,
        public readonly ?string $validUntil = null,
        public readonly bool $deliverySeparate = false, // transportul se calculează separat și NU intră în acest total
        public readonly ?string $supply = null,         // stock | made_to_order
        public readonly bool $launchPrice = false,
    ) {}

    /** Totalul de plată (brut). NULL dacă nu e complet sau TVA nu e determinabil. */
    public function payable(): ?Money
    {
        return $this->isComplete ? $this->gross : null;
    }

    public function vatLabel(): string
    {
        return match ($this->vatMode) {
            'included' => __('TVA inclus'),
            'excluded' => __('fără TVA'),
            default => __('regim TVA neconfirmat'),
        };
    }

    public function toSnapshot(string $locale = 'ro'): array
    {
        $m = fn (?Money $x) => $x?->minor;

        return [
            'qty' => $this->qty,
            'currency' => $this->product?->currency,
            'product_minor' => $m($this->product), 'options_minor' => $m($this->options),
            'transport_minor' => $m($this->transport), 'crane_minor' => $m($this->crane), 'assembly_minor' => $m($this->assembly),
            'vat_mode' => $this->vatMode, 'vat_rate_bp' => $this->vatRateBp,
            'net_minor' => $m($this->net), 'vat_minor' => $m($this->vat), 'gross_minor' => $m($this->gross),
            'is_complete' => $this->isComplete, 'missing' => $this->missing,
            'delivery_separate' => $this->deliverySeparate, 'supply' => $this->supply, 'launch_price' => $this->launchPrice,
            'price_id' => $this->priceId, 'price_version' => $this->priceVersion, 'valid_until' => $this->validUntil,
            'price_hash' => $this->priceHash, 'calculated_at' => now()->toIso8601String(),
        ];
    }
}
