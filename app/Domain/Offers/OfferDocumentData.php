<?php

namespace App\Domain\Offers;

use App\Models\Offer;
use App\Support\Money;

/**
 * The single, client-safe description of an offer used by PDF, DOCX, XLSX, the private page and e-mail.
 * It never contains internal cost or margin. A locked version always renders from its frozen snapshot.
 */
class OfferDocumentData
{
    public function __construct(private OfferTotals $totals) {}

    /** @return array<string,mixed> */
    public function for(Offer $offer): array
    {
        if ($offer->isLocked() && isset($offer->snapshot['document'])) {
            return $offer->snapshot['document'];
        }

        return $this->build($offer);
    }

    /** @return array<string,mixed> */
    public function build(Offer $offer): array
    {
        $offer->loadMissing(['lead.contact', 'item']);
        $locale = $offer->locale ?: 'ro';
        $lead = $offer->lead;
        $contact = $lead?->contact;
        $meta = $offer->meta ?? [];
        $t = $this->totals->compute($offer);

        $chapters = [];
        $optional = [];
        $pos = 0;
        foreach ($offer->items()->get() as $item) {
            $counted = OfferTotals::counts($item);
            $line = [
                'pos' => ++$pos,
                'code' => $item->code,
                'description' => $item->description,
                'unit' => $item->unit,
                'qty' => OfferTotals::qty($item->qty),
                'unit_price_minor' => (int) $item->unit_price_minor,
                'line_total_minor' => $t['lines'][$item->id],
                'is_optional' => (bool) $item->is_optional,
                'counted' => $counted,
            ];
            $key = $item->chapter ?: '';
            $chapters[$key] ??= ['title' => $item->chapter, 'lines' => [], 'total_minor' => 0];
            $chapters[$key]['lines'][] = $line;
            if ($counted) {
                $chapters[$key]['total_minor'] += $line['line_total_minor'];
            } else {
                $optional[] = $line;
            }
        }
        unset($t['lines']);

        $after = (int) ($meta['financial_after'] ?? 3);
        $sections = $offer->sections()->get()->map(fn ($s) => ['title' => $s->title, 'body' => (string) $s->body])->values()->all();

        return [
            'type' => $offer->type,
            'number' => $offer->number,
            'version_no' => (int) $offer->version_no,
            'title' => $offer->title,
            'locale' => $locale,
            'currency' => $offer->currency,
            'date' => ($offer->sent_at ?? now())->timezone(config('podreg.display_timezone'))->toDateString(),
            'valid_until' => $offer->valid_until?->toDateString(),
            'company' => CompanyProfile::get(),
            'client' => [
                'name' => $lead?->name,
                'company_name' => $contact?->company_name,
                'tax_id' => $contact?->company_tax_id,
                'email' => $lead?->email,
                'phone' => $lead?->phone,
                'location' => $lead?->location,
                'country' => $lead?->country,
            ],
            'model' => $offer->item ? (string) $offer->item->t('title', $locale) : null,
            'lead_reference' => $lead?->reference,
            'sections_before' => array_slice($sections, 0, $after),
            'sections_after' => array_slice($sections, $after),
            'chapters' => array_values($chapters),
            'optional_unselected' => $optional,
            'totals' => $t,
            'discount_bp' => ($meta['discount_type'] ?? null) === 'percent' ? (int) ($meta['discount_bp'] ?? 0) : null,
            'terms' => [
                'delivery_terms' => $meta['delivery_terms'] ?? null,
                'payment_terms' => $meta['payment_terms'] ?? null,
                'transport_note' => $meta['transport_note'] ?? null,
                'assembly_note' => $meta['assembly_note'] ?? null,
            ],
            'annexes' => array_values(array_filter((array) ($meta['annexes'] ?? []))),
            'notes' => $offer->notes,
        ];
    }

    /** Localized quantity: "12,5" / "12.5", trailing zeros removed. */
    public static function qtyDisplay(string $qty, string $locale): string
    {
        $s = str_contains($qty, '.') ? rtrim(rtrim($qty, '0'), '.') : $qty;

        return $locale === 'en' ? $s : str_replace('.', ',', $s);
    }

    public static function money(?int $minor, string $currency, string $locale): string
    {
        return $minor === null ? '—' : Money::of($minor, $currency)->format($locale, true);
    }

    public static function date(?string $ymd, string $locale): string
    {
        if (! $ymd) {
            return '—';
        }
        [$y, $m, $d] = explode('-', $ymd);

        return $locale === 'en' ? "{$d}/{$m}/{$y}" : ($locale === 'fr' ? "{$d}/{$m}/{$y}" : "{$d}.{$m}.{$y}");
    }

    public static function vatPercent(?int $bp, string $locale): string
    {
        if ($bp === null) {
            return '';
        }
        $s = rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.');

        return ($locale === 'en' ? $s : str_replace('.', ',', $s)).'%';
    }

    /**
     * Summary rows shared by every renderer, in display order.
     *
     * @return array<int,array{key:string,label:string,minor:int,strong:bool}>
     */
    public static function summaryRows(array $doc): array
    {
        $l = $doc['locale'];
        $t = $doc['totals'];
        $tr = fn (string $k) => trans('offers.doc.'.$k, [], $l);
        $rows = [['key' => 'subtotal', 'label' => $tr('subtotal'), 'minor' => $t['subtotal_minor'], 'strong' => false]];
        if ($t['discount_minor'] > 0) {
            $pct = $doc['discount_bp'] ? ' '.self::vatPercent($doc['discount_bp'], $l) : '';
            $rows[] = ['key' => 'discount', 'label' => $tr('discount').$pct, 'minor' => -$t['discount_minor'], 'strong' => false];
        }
        if ($t['transport_minor'] > 0) {
            $rows[] = ['key' => 'transport', 'label' => $tr('transport'), 'minor' => $t['transport_minor'], 'strong' => false];
        }
        if ($t['assembly_minor'] > 0) {
            $rows[] = ['key' => 'assembly', 'label' => $tr('assembly'), 'minor' => $t['assembly_minor'], 'strong' => false];
        }
        if ($t['vat_mode'] === 'excluded' && $t['vat_minor'] !== null) {
            $rows[] = ['key' => 'net', 'label' => $tr('net'), 'minor' => $t['net_minor'], 'strong' => true];
            $rows[] = ['key' => 'vat', 'label' => $tr('vat').' '.self::vatPercent($t['vat_rate_bp'], $l), 'minor' => $t['vat_minor'], 'strong' => false];
            $rows[] = ['key' => 'total', 'label' => $tr('gross'), 'minor' => $t['total_minor'], 'strong' => true];
        } elseif ($t['vat_mode'] === 'excluded') {
            $rows[] = ['key' => 'total', 'label' => $tr('net'), 'minor' => $t['total_minor'], 'strong' => true];
        } elseif ($t['vat_mode'] === 'included') {
            $rows[] = ['key' => 'total', 'label' => $tr('gross'), 'minor' => $t['total_minor'], 'strong' => true];
            if ($t['vat_minor'] !== null) {
                $rows[] = ['key' => 'vat', 'label' => $tr('of_which_vat').' '.self::vatPercent($t['vat_rate_bp'], $l), 'minor' => $t['vat_minor'], 'strong' => false];
            }
        } else {
            $rows[] = ['key' => 'total', 'label' => $tr('total'), 'minor' => $t['total_minor'], 'strong' => true];
        }

        return $rows;
    }

    public static function vatNote(array $doc): string
    {
        return trans('offers.doc.vat_'.$doc['totals']['vat_mode'].'_note', [], $doc['locale']);
    }
}
