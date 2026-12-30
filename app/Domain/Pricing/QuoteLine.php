<?php

namespace App\Domain\Pricing;

use App\Support\Money;

final class QuoteLine
{
    public const PACKAGE = 'package';          // the model/package price (single line when no real breakdown exists)

    public const INCLUDED = 'included';        // included in package — never added again

    public const OPTIONAL = 'optional';        // ticked optional with a known approved price

    public const QUOTE_REQUIRED = 'quote_required'; // structural change / missing or unusable price

    public function __construct(
        public readonly string $kind,
        public readonly string $code,
        public readonly string $label,
        public readonly ?Money $amount = null,
        public readonly ?string $note = null,
        public readonly ?string $reason = null, // machine reason for quote_required
    ) {}

    public function toArray(string $locale): array
    {
        return [
            'kind' => $this->kind,
            'code' => $this->code,
            'label' => $this->label,
            'amount_minor' => $this->amount?->minor,
            'amount' => $this->amount?->format($locale),
            'note' => $this->note,
            'reason' => $this->reason,
        ];
    }
}
