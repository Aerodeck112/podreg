<?php

namespace App\Domain\Offers;

use App\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Saves the offer editor form (header, lines, sections, commercial terms) in one transaction and recalculates.
 * Internal cost is written only when the acting user may see it; otherwise the stored cost of existing lines is kept.
 */
class OfferEditor
{
    public const CURRENCIES = ['EUR' => 'EUR', 'RON' => 'RON (lei)', 'BGN' => 'BGN'];

    public const VAT_MODES = ['excluded' => 'Prețuri fără TVA', 'included' => 'Prețuri cu TVA inclus', 'unknown' => 'Necunoscut / de confirmat'];

    public const STATUSES = ['draft' => 'Ciornă', 'sent' => 'Trimisă', 'accepted' => 'Acceptată', 'rejected' => 'Respinsă', 'expired' => 'Expirată', 'superseded' => 'Înlocuită'];

    public function __construct(private OfferTotals $totals, private OfferBuilder $builder) {}

    /** Form state for the editor. Cost fields are included only when $withCost. */
    public function formData(Offer $offer, bool $withCost): array
    {
        $meta = $offer->meta ?? [];

        return [
            'title' => $offer->title,
            'locale' => $offer->locale,
            'currency' => $offer->currency,
            'vat_mode' => $offer->vat_mode,
            'vat_rate' => MoneyInput::bpToPercent($offer->vat_rate_bp),
            'valid_until' => $offer->valid_until?->toDateString(),
            'notes' => $offer->notes,
            'discount_type' => $meta['discount_type'] ?? 'none',
            'discount_percent' => MoneyInput::bpToPercent($meta['discount_bp'] ?? null),
            'discount_amount' => MoneyInput::fromMinor($meta['discount_value_minor'] ?? null),
            'transport_amount' => MoneyInput::fromMinor($meta['transport_minor'] ?? null),
            'assembly_amount' => MoneyInput::fromMinor($meta['assembly_minor'] ?? null),
            'delivery_terms' => $meta['delivery_terms'] ?? null,
            'payment_terms' => $meta['payment_terms'] ?? null,
            'transport_note' => $meta['transport_note'] ?? null,
            'assembly_note' => $meta['assembly_note'] ?? null,
            'annexes' => array_values((array) ($meta['annexes'] ?? [])),
            'financial_after' => (int) ($meta['financial_after'] ?? 3),
            'lines' => $offer->items()->get()->map(fn ($i) => [
                'id' => $i->id, 'chapter' => $i->chapter, 'code' => $i->code, 'description' => $i->description, 'unit' => $i->unit,
                'qty' => OfferDocumentData::qtyDisplay(OfferTotals::qty($i->qty), 'ro'), 'unit_price' => MoneyInput::fromMinor($i->unit_price_minor),
                'is_optional' => $i->is_optional, 'is_selected' => $i->is_selected,
            ] + ($withCost ? ['cost' => MoneyInput::fromMinor($i->cost_minor)] : []))->all(),
            'sections' => $offer->sections()->get()->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'body' => $s->body])->all(),
        ];
    }

    public function save(Offer $offer, array $data, bool $canEditCost = false): Offer
    {
        OfferImmutability::assertEditable($offer);

        return DB::transaction(function () use ($offer, $data, $canEditCost) {
            $meta = $offer->meta ?? [];
            unset($meta['discount_type'], $meta['discount_bp'], $meta['discount_value_minor']);
            $type = $data['discount_type'] ?? 'none';
            if ($type === 'percent' && ($bp = MoneyInput::percentToBp($data['discount_percent'] ?? '', 'discount_percent')) !== null) {
                $meta += ['discount_type' => 'percent', 'discount_bp' => $bp];
            } elseif ($type === 'amount' && ($amt = MoneyInput::toMinor($data['discount_amount'] ?? '', 'discount_amount')) !== null) {
                $meta += ['discount_type' => 'amount', 'discount_value_minor' => $amt];
            }
            foreach (['transport' => 'transport_minor', 'assembly' => 'assembly_minor'] as $f => $k) {
                $v = MoneyInput::toMinor($data[$f.'_amount'] ?? '', $f.'_amount');
                if ($v === null) {
                    unset($meta[$k]);
                } else {
                    $meta[$k] = $v;
                }
            }
            foreach (['delivery_terms', 'payment_terms', 'transport_note', 'assembly_note'] as $k) {
                $v = trim((string) ($data[$k] ?? ''));
                if ($v === '') {
                    unset($meta[$k]);
                } else {
                    $meta[$k] = $v;
                }
            }
            $meta['annexes'] = array_values(array_filter(array_map('trim', (array) ($data['annexes'] ?? []))));
            $sections = array_values((array) ($data['sections'] ?? []));
            $meta['financial_after'] = max(0, min(count($sections), (int) ($data['financial_after'] ?? 3)));

            $offer->forceFill([
                'title' => mb_substr(trim((string) $data['title']), 0, 255),
                'locale' => array_key_exists($data['locale'] ?? '', config('podreg.locales')) ? $data['locale'] : $offer->locale,
                'currency' => isset(self::CURRENCIES[$data['currency'] ?? '']) ? $data['currency'] : $offer->currency,
                'vat_mode' => isset(self::VAT_MODES[$data['vat_mode'] ?? '']) ? $data['vat_mode'] : 'unknown',
                'vat_rate_bp' => MoneyInput::percentToBp($data['vat_rate'] ?? '', 'vat_rate'),
                'valid_until' => $data['valid_until'] ?? null,
                'notes' => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
                'meta' => $meta,
            ])->save();

            // lines
            $existing = $offer->items()->get()->keyBy('id');
            $keep = [];
            foreach (array_values((array) ($data['lines'] ?? [])) as $i => $l) {
                $current = isset($l['id']) ? $existing->get((int) $l['id']) : null;
                $attrs = $this->builder->lineAttributes([
                    'chapter' => $l['chapter'] ?? null, 'code' => $l['code'] ?? null, 'description' => trim((string) ($l['description'] ?? '')), 'unit' => $l['unit'] ?? null,
                    'qty' => ($l['qty'] ?? '') === '' ? '1' : $l['qty'],
                    'unit_price_minor' => MoneyInput::toMinor($l['unit_price'] ?? '', "lines.{$i}.unit_price") ?? 0,
                    'is_optional' => $l['is_optional'] ?? false,
                    'is_selected' => ($l['is_optional'] ?? false) ? ($l['is_selected'] ?? false) : true,
                    'cost_minor' => $canEditCost ? MoneyInput::toMinor($l['cost'] ?? '', "lines.{$i}.cost") : $current?->cost_minor,
                ], $i + 1);
                if ($current) {
                    $current->fill($attrs)->save();
                    $keep[] = $current->id;
                } else {
                    $keep[] = $offer->items()->create($attrs)->id;
                }
            }
            $existing->except($keep)->each->delete();

            // sections
            $existingSections = $offer->sections()->get()->keyBy('id');
            $keepSections = [];
            foreach ($sections as $i => $s) {
                $attrs = ['position' => $i + 1, 'title' => mb_substr(trim((string) ($s['title'] ?? '')), 0, 255), 'body' => $s['body'] ?? null];
                $current = isset($s['id']) ? $existingSections->get((int) $s['id']) : null;
                if ($current) {
                    $current->fill($attrs)->save();
                    $keepSections[] = $current->id;
                } else {
                    $keepSections[] = $offer->sections()->create($attrs)->id;
                }
            }
            $existingSections->except($keepSections)->each->delete();

            return $this->totals->recalculate($offer)->fresh();
        });
    }
}
