<?php

namespace App\Domain\Pricing;

use App\Models\CatalogItem;
use App\Models\ItemOption;
use App\Models\Price;
use App\Support\Money;
use App\Support\Settings;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * THE single calculation service for pages, configurator, CRM, PDF, chat and shop.
 *
 * Order of operations (documented in docs/DECISIONS.md):
 *   1. package/base price (approved, valid, unambiguous) — otherwise "Necesită ofertă";
 *   2. + selected optional items with an approved price in the same currency and VAT mode;
 *      included items are listed but never added; structural / unpriced items => quote_required;
 *   3. VAT computed once on the sum: excluded => vat = round_half_up(net × rate);
 *      included => net = round_half_up(gross / (1+rate)), vat = gross − net (no double taxation);
 *      unknown => no VAT figures at all.
 * The client sends only ids/quantities; nothing price-like is ever trusted from the request.
 */
class PricingService
{
    /** Active base price row for an item: latest approved version, falling back to latest of any status (for block reasons). */
    public function basePrice(CatalogItem $item): ?Price
    {
        $prices = $item->prices->where('kind', 'base');

        return $prices->where('approval_status', 'approved')->sortByDesc('version')->first()
            ?? $prices->where('approval_status', '!=', 'retired')->sortByDesc('version')->first();
    }

    /** @param array<int,int|string> $selectedOptionIds */
    public function quoteForItem(CatalogItem $item, array $selectedOptionIds = [], ?CarbonInterface $at = null, ?string $locale = null): QuoteResult
    {
        $at ??= now();
        $locale ??= app()->getLocale();
        $item->loadMissing(['prices', 'options.prices', 'package']);
        $selected = array_values(array_unique(array_map('intval', $selectedOptionIds)));
        $visibility = in_array($item->price_display, ['public', 'email_only'], true) ? $item->price_display : 'none';

        $base = $this->basePrice($item);
        $blocked = $base ? $base->blockReason($at) : 'missing';
        if ($base && $blocked === null && ! $base->is_public && $visibility === 'public') {
            $visibility = 'email_only';
        }

        $lines = [];
        $known = null;
        $requiresOffer = false;
        $packageLabel = $item->package?->t('title', $locale) ?: (string) $item->t('title', $locale);

        if ($blocked === null) {
            $known = $base->money();
            $lines[] = new QuoteLine(QuoteLine::PACKAGE, 'package', $packageLabel, $known, $base->is_from ? 'from' : null);
        } else {
            $requiresOffer = true;
            $lines[] = new QuoteLine(QuoteLine::QUOTE_REQUIRED, 'package', $packageLabel, null, null, $blocked);
        }

        $chosen = [];
        foreach ($item->options->where('is_active', true) as $opt) {
            /** @var ItemOption $opt */
            $label = (string) $opt->t('title', $locale);
            if ($opt->kind === 'included') {
                $lines[] = new QuoteLine(QuoteLine::INCLUDED, $opt->code, $label);

                continue;
            }
            if (! in_array($opt->id, $selected, true)) {
                continue; // unticked optional: not charged, not listed
            }
            $chosen[] = $opt->id;
            $reason = $this->optionBlockReason($opt, $base, $blocked, $at);
            if ($reason !== null) {
                $requiresOffer = true;
                $lines[] = new QuoteLine(QuoteLine::QUOTE_REQUIRED, $opt->code, $label, null, null, $reason);

                continue;
            }
            $amount = $this->optionPrice($opt)->money();
            $known = $known->plus($amount);
            $lines[] = new QuoteLine(QuoteLine::OPTIONAL, $opt->code, $label, $amount);
        }

        // incompatible selections are rejected, never silently fixed
        foreach ($item->options->whereIn('id', $chosen) as $opt) {
            $codes = $item->options->whereIn('id', $chosen)->pluck('code')->all();
            if (array_intersect($opt->incompatible_with ?? [], $codes)) {
                throw ValidationException::withMessages(['options' => __('Opțiunile selectate nu sunt compatibile între ele.')]);
            }
        }

        $vatMode = $blocked === null ? $base->vat_mode : 'unknown';
        $rate = $blocked === null ? $base->vat_rate_bp : null;
        [$net, $vat, $gross] = $this->vat($known, $vatMode, $rate);

        sort($chosen);

        return new QuoteResult(
            kind: 'model',
            lines: $lines,
            known: $known,
            vatMode: $vatMode,
            vatRateBp: $rate,
            net: $net,
            vat: $vat,
            gross: $gross,
            isFrom: (bool) ($blocked === null && $base->is_from),
            requiresOffer: $requiresOffer,
            isComplete: ! $requiresOffer,
            visibility: $visibility,
            blockedReason: $blocked,
            deliveryTerms: $blocked === null ? ($base->delivery_terms ?: $item->package?->delivery_terms) : $item->package?->delivery_terms,
            conditions: array_values(array_filter((array) ($item->t('conditions', $locale) ?? []))),
            validUntil: $blocked === null ? $base->valid_until?->toDateString() : null,
            priceHash: $this->hash($item, $base, $chosen),
            input: ['item_id' => $item->id, 'option_ids' => $chosen],
        );
    }

    /**
     * Generic per-m² estimate (legacy configurator rule): 10–300 m², total = round(sqm × rate, 2).
     * Always email_only: the rate and the total never reach HTML/JS/public API.
     */
    public function quoteGeneric(string|int|float $sqm, ?string $locale = null): QuoteResult
    {
        $sqmStr = is_string($sqm) ? str_replace(',', '.', trim($sqm)) : (string) $sqm;
        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $sqmStr)) {
            throw ValidationException::withMessages(['sqm' => __('Suprafața trebuie să fie între :min și :max m².', $this->range())]);
        }
        $q = BigDecimal::of($sqmStr);
        if ($q->isLessThan(config('podreg.pricing.generic_min_sqm')) || $q->isGreaterThan(config('podreg.pricing.generic_max_sqm'))) {
            throw ValidationException::withMessages(['sqm' => __('Suprafața trebuie să fie între :min și :max m².', $this->range())]);
        }

        $test = (bool) config('podreg.pricing.generic_test_mode');
        $confirmed = (bool) Settings::get('pricing.generic_confirmed', false);
        $rateMinor = $test ? config('podreg.pricing.generic_test_rate_minor') : Settings::get('pricing.generic_rate_minor');
        $currency = $test ? config('podreg.pricing.generic_test_currency') : Settings::get('pricing.generic_currency');
        $vatMode = $test ? 'excluded' : (string) Settings::get('pricing.generic_vat_mode', 'unknown');
        $rateBp = $test ? null : Settings::get('pricing.generic_vat_rate_bp');

        $usable = $rateMinor !== null && $currency && ($test || $confirmed);
        $label = __('Pachet automontaj — materiale și manoperă de premontaj');
        if (! $usable) {
            return new QuoteResult('generic', [new QuoteLine(QuoteLine::QUOTE_REQUIRED, 'generic', $label, null, null, 'rate_not_confirmed')],
                null, 'unknown', null, null, null, null, false, true, false, 'email_only', 'rate_not_confirmed', 'EXW Răstolița', [], null,
                hash('sha256', 'generic|none'), ['sqm' => $sqmStr]);
        }

        $total = Money::of((int) $rateMinor, $currency)->times($sqmStr);
        [$net, $vat, $gross] = $this->vat($total, $vatMode, $rateBp !== null ? (int) $rateBp : null);

        return new QuoteResult('generic', [new QuoteLine(QuoteLine::PACKAGE, 'generic', $label, $total)],
            $total, $vatMode, $rateBp !== null ? (int) $rateBp : null, $net, $vat, $gross, false, false, true, 'email_only', null, 'EXW Răstolița', [], null,
            hash('sha256', "generic|{$rateMinor}|{$currency}|{$vatMode}|{$rateBp}"), ['sqm' => $sqmStr],
            internal: ['rate_minor' => (int) $rateMinor, 'test_mode' => $test]);
    }

    /** @return array{0:?Money,1:?Money,2:?Money} [net, vat, gross] */
    public function vat(?Money $amount, string $vatMode, ?int $rateBp): array
    {
        if ($amount === null) {
            return [null, null, null];
        }
        if ($vatMode === 'excluded') {
            if ($rateBp === null) {
                return [$amount, null, null];
            }
            $vat = $amount->percentBp($rateBp);

            return [$amount, $vat, $amount->plus($vat)];
        }
        if ($vatMode === 'included') {
            if ($rateBp === null) {
                return [null, null, $amount];
            }
            $net = $amount->netFromGrossBp($rateBp);

            return [$net, $amount->minus($net), $amount];
        }

        return [null, null, null]; // unknown regime: never guess
    }

    public function optionPrice(ItemOption $opt): ?Price
    {
        return $opt->prices->where('approval_status', 'approved')->sortByDesc('version')->first()
            ?? $opt->prices->where('approval_status', '!=', 'retired')->sortByDesc('version')->first();
    }

    private function optionBlockReason(ItemOption $opt, ?Price $base, ?string $baseBlocked, CarbonInterface $at): ?string
    {
        if ($opt->is_structural || $opt->kind === 'quote_required') {
            return 'structural';
        }
        $p = $this->optionPrice($opt);
        if (! $p) {
            return 'missing';
        }
        if ($r = $p->blockReason($at)) {
            return $r;
        }
        if ($baseBlocked !== null || ! $base) {
            return 'base_unavailable';
        }
        if ($p->currency !== $base->currency) {
            return 'currency_mismatch'; // no implicit FX
        }
        if ($p->vat_mode !== $base->vat_mode || $p->vat_rate_bp !== $base->vat_rate_bp) {
            return 'vat_mismatch';
        }
        if ($p->basis !== 'fixed') {
            return 'needs_measurement';
        }

        return null;
    }

    private function hash(CatalogItem $item, ?Price $base, array $chosen): string
    {
        $parts = [$item->id, $base?->id, $base?->version, $base?->amount_minor, $base?->currency, $base?->vat_mode, $base?->vat_rate_bp, $base?->approval_status, $base?->valid_until?->toDateString()];
        foreach ($item->options->whereIn('id', $chosen) as $o) {
            $p = $this->optionPrice($o);
            $parts[] = [$o->id, $o->kind, $o->is_structural, $p?->version, $p?->amount_minor, $p?->approval_status];
        }

        return hash('sha256', json_encode($parts));
    }

    private function range(): array
    {
        return ['min' => config('podreg.pricing.generic_min_sqm'), 'max' => config('podreg.pricing.generic_max_sqm')];
    }
}
