<?php

namespace App\Domain\Pricing;

use App\Models\Quote;
use Illuminate\Support\Str;

/** Persists an immutable snapshot of a calculation (estimate → offer → order all keep theirs). */
class QuoteRecorder
{
    public function record(QuoteResult $r, ?int $catalogItemId = null, ?string $locale = null): Quote
    {
        $locale ??= app()->getLocale();

        return Quote::create([
            'uuid' => (string) Str::uuid(),
            'kind' => $r->kind,
            'catalog_item_id' => $catalogItemId,
            'input' => $r->input,
            'snapshot' => $r->toSnapshot($locale),
            'public_snapshot' => $r->toPublicArray($locale),
            'total_minor' => $r->isComplete ? $r->known?->minor : null,
            'currency' => $r->known?->currency,
            'vat_mode' => $r->vatMode,
            'visibility' => $r->visibility,
            'requires_offer' => $r->requiresOffer,
            'price_hash' => $r->priceHash,
            'locale' => $locale,
        ]);
    }
}
