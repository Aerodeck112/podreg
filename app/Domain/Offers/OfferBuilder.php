<?php

namespace App\Domain\Offers;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OfferCatalogEntry;
use App\Models\OfferItem;
use App\Models\OfferTemplate;
use App\Support\Reference;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Creates and reshapes offers. One click "Creează deviz" from a lead: client data, model,
 * quote snapshot → lines, per-model template, default sections. All writes go through here
 * (or OfferTotals), so numbering, versions and lead-status sync stay consistent.
 */
class OfferBuilder
{
    public const TYPES = ['offer' => 'Ofertă', 'technical_study' => 'Studiu tehnico-financiar', 'quick_quote' => 'Deviz rapid orientativ'];

    public function __construct(private OfferTotals $totals) {}

    public function createFromLead(Lead $lead, ?OfferTemplate $template = null, string $type = 'offer', ?int $userId = null, bool $syncLead = true): Offer
    {
        return DB::transaction(function () use ($lead, $template, $type, $userId, $syncLead) {
            $locale = in_array($lead->locale, array_keys(config('podreg.locales')), true) ? $lead->locale : 'ro';
            $template ??= $this->templateFor($lead, $type, $locale);
            $quote = $lead->quote;
            $snap = $quote?->snapshot ?? [];
            $item = $lead->item;
            $subject = $item ? (string) $item->t('title', $locale) : $lead->name;
            $tmeta = $template?->meta ?? [];

            $currency = $tmeta['currency'] ?? ($snap['currency'] ?? null) ?? $lead->estimate_currency ?? Settings::get('offers.default_currency', 'EUR');
            $vatMode = $tmeta['vat_mode'] ?? (in_array($snap['vat_mode'] ?? null, ['included', 'excluded'], true) ? $snap['vat_mode'] : Settings::get('offers.default_vat_mode', 'unknown'));
            $vatRate = $tmeta['vat_rate_bp'] ?? ($snap['vat_rate_bp'] ?? null) ?? Settings::get('offers.default_vat_rate_bp');
            $validDays = (int) ($tmeta['valid_days'] ?? Settings::get('crm.offer_valid_days', 30));

            $offer = Offer::create([
                'lead_id' => $lead->id,
                'number' => Reference::next('offer', 'OF'),
                'version_no' => 1,
                'type' => $type,
                'status' => 'draft',
                'title' => trans($type === 'quick_quote' ? 'offers.quick_title' : 'offers.default_title', ['subject' => $subject], $locale),
                'catalog_item_id' => $lead->catalog_item_id,
                'currency' => strtoupper((string) $currency),
                'vat_mode' => $vatMode,
                'vat_rate_bp' => $vatRate !== null ? (int) $vatRate : null,
                'locale' => $locale,
                'valid_until' => now()->addDays($validDays)->toDateString(),
                'meta' => array_filter([
                    'delivery_terms' => $tmeta['delivery_terms'] ?? ($snap['delivery_terms'] ?? null),
                    'payment_terms' => $tmeta['payment_terms'] ?? null,
                    'transport_note' => $tmeta['transport_note'] ?? null,
                    'assembly_note' => $tmeta['assembly_note'] ?? null,
                    'annexes' => $tmeta['annexes'] ?? null,
                    'financial_after' => $tmeta['financial_after'] ?? 3,
                    'template_id' => $template?->id,
                    'quote_id' => $quote?->id,
                ], fn ($v) => $v !== null),
                'created_by' => $userId ?? auth()->id(),
            ]);

            $sections = $template?->sections ?: trans('offers.default_sections', [], $locale);
            foreach (array_values((array) $sections) as $i => $s) {
                $offer->sections()->create(['position' => $i + 1, 'title' => (string) ($s['title'] ?? ''), 'body' => $s['body'] ?? null]);
            }

            $lines = $template?->items ?: $this->linesFromQuote($lead, $locale);
            foreach (array_values($lines) as $i => $l) {
                $offer->items()->create($this->lineAttributes($l, $i + 1));
            }

            $this->totals->recalculate($offer);
            if ($syncLead) {
                $this->syncLeadDraft($lead, $offer, $userId);
            }

            return $offer->fresh(['items', 'sections']);
        });
    }

    /** Active template for the lead's model (same type and language first), if any. */
    public function templateFor(Lead $lead, string $type = 'offer', ?string $locale = null): ?OfferTemplate
    {
        if (! $lead->catalog_item_id) {
            return null;
        }
        $q = OfferTemplate::where('is_active', true)->where('type', $type)->where('catalog_item_id', $lead->catalog_item_id);

        return (clone $q)->where('locale', $locale ?? $lead->locale)->latest('id')->first() ?? $q->latest('id')->first();
    }

    /**
     * Lines taken from the server-side quote snapshot. A generic (per-m²) estimate becomes ONE package line
     * with its total — the private rate never becomes a unit price on a document.
     *
     * @return array<int,array<string,mixed>>
     */
    public function linesFromQuote(Lead $lead, string $locale = 'ro'): array
    {
        $snap = $lead->quote?->snapshot ?? [];
        $out = [];
        foreach ((array) ($snap['lines'] ?? []) as $l) {
            $kind = $l['kind'] ?? null;
            $label = (string) ($l['label'] ?? '');
            if ($lead->quote?->kind === 'generic' && $lead->sqm) {
                $label .= ' – '.rtrim(rtrim(number_format((float) $lead->sqm, 2, ',', ''), '0'), ',').' m²';
            }
            $base = ['code' => ($l['code'] ?? null) === 'generic' ? null : ($l['code'] ?? null), 'description' => $label, 'qty' => '1', 'unit' => trans('offers.units.package', [], $locale)];
            $out[] = match ($kind) {
                'package' => $base + ['chapter' => trans('offers.package_chapter', [], $locale), 'unit_price_minor' => (int) ($l['amount_minor'] ?? 0)],
                'optional' => $base + ['chapter' => trans('offers.options_chapter', [], $locale), 'unit_price_minor' => (int) ($l['amount_minor'] ?? 0), 'is_optional' => true, 'is_selected' => true],
                'included' => $base + ['chapter' => trans('offers.included_chapter', [], $locale), 'unit_price_minor' => 0],
                default => array_merge($base, ['chapter' => trans('offers.to_quote_chapter', [], $locale), 'description' => $label.' ('.trans('offers.needs_quote', [], $locale).')', 'unit_price_minor' => 0, 'is_optional' => true, 'is_selected' => false]),
            };
        }

        return $out;
    }

    public function addCatalogEntry(Offer $offer, OfferCatalogEntry $entry, string|int|float $qty = '1'): OfferItem
    {
        OfferImmutability::assertEditable($offer);
        if ($entry->currency !== $offer->currency) {
            throw new \InvalidArgumentException("Articolul {$entry->code} este în {$entry->currency}, oferta în {$offer->currency}. Conversia valutară implicită este interzisă.");
        }
        $item = $offer->items()->create($this->lineAttributes([
            'chapter' => $entry->chapter, 'code' => $entry->code, 'description' => $entry->description, 'unit' => $entry->unit,
            'qty' => $qty, 'unit_price_minor' => $entry->unit_price_minor, 'cost_minor' => $entry->cost_minor,
        ], (int) $offer->items()->max('position') + 1));
        $this->totals->recalculate($offer);

        return $item->fresh();
    }

    /** New independent offer (new number, v1, draft) with the same content. */
    public function duplicate(Offer $source, ?Lead $forLead = null, ?int $userId = null): Offer
    {
        return DB::transaction(function () use ($source, $forLead, $userId) {
            $copy = $this->copy($source, [
                'lead_id' => $forLead?->id ?? $source->lead_id,
                'number' => Reference::next('offer', 'OF'),
                'version_no' => 1,
                'parent_offer_id' => null,
                'created_by' => $userId ?? auth()->id(),
            ]);
            $copy->lead?->log('offer.duplicated', "Oferta {$copy->number} a fost creată prin duplicarea ofertei {$source->number} v{$source->version_no}.", ['offer_id' => $copy->id, 'source_offer_id' => $source->id], $userId);
            $this->syncLeadDraft($copy->lead, $copy, $userId, false);

            return $copy;
        });
    }

    /**
     * A sent version is immutable: editing means a NEW version (same number, version_no + 1, parent link).
     * The previous version becomes `superseded` and its private link stops showing the old content.
     */
    public function newVersion(Offer $source, ?int $userId = null): Offer
    {
        if (! $source->isLocked()) {
            throw new \LogicException('Oferta nu a fost încă trimisă: poate fi modificată direct, nu este nevoie de o versiune nouă.');
        }

        return DB::transaction(function () use ($source, $userId) {
            $latest = Offer::where('number', $source->number)->lockForUpdate()->orderByDesc('version_no')->first();
            if (! $latest->isLocked()) {
                return $latest; // a draft of the next version already exists — keep working on it
            }
            $copy = $this->copy($latest, [
                'version_no' => $latest->version_no + 1,
                'parent_offer_id' => $latest->id,
                'created_by' => $userId ?? auth()->id(),
            ]);
            Offer::where('number', $source->number)->where('id', '!=', $copy->id)->whereIn('status', ['sent', 'draft'])
                ->get()->each(fn (Offer $o) => $o->forceFill(['status' => 'superseded'])->save());
            $copy->lead?->log('offer.version', "Versiunea {$copy->version_no} a ofertei {$copy->number} a fost creată din v{$latest->version_no}; versiunea trimisă rămâne nemodificată.", ['offer_id' => $copy->id, 'parent_offer_id' => $latest->id], $userId);
            $this->syncLeadDraft($copy->lead, $copy, $userId, false);

            return $copy;
        });
    }

    /** @param int[] $orderedItemIds */
    public function reorderItems(Offer $offer, array $orderedItemIds): void
    {
        OfferImmutability::assertEditable($offer);
        DB::transaction(function () use ($offer, $orderedItemIds) {
            $pos = 1;
            foreach ($orderedItemIds as $id) {
                $offer->items()->whereKey($id)->update(['position' => $pos++]);
            }
            foreach ($offer->items()->whereNotIn('id', $orderedItemIds)->orderBy('position')->pluck('id') as $id) {
                $offer->items()->whereKey($id)->update(['position' => $pos++]);
            }
        });
    }

    public function saveAsTemplate(Offer $offer, string $name, bool $forModel = true): OfferTemplate
    {
        return OfferTemplate::create([
            'name' => $name,
            'catalog_item_id' => $forModel ? $offer->catalog_item_id : null,
            'type' => $offer->type,
            'locale' => $offer->locale,
            'sections' => $offer->sections->map(fn ($s) => ['title' => $s->title, 'body' => $s->body])->all(),
            'items' => $offer->items->map(fn ($i) => [
                'chapter' => $i->chapter, 'code' => $i->code, 'description' => $i->description, 'unit' => $i->unit, 'qty' => OfferTotals::qty($i->qty),
                'unit_price_minor' => $i->unit_price_minor, 'is_optional' => $i->is_optional, 'is_selected' => $i->is_selected, 'cost_minor' => $i->cost_minor,
            ])->all(),
            'meta' => array_intersect_key($offer->meta ?? [], array_flip(['delivery_terms', 'payment_terms', 'transport_note', 'assembly_note', 'annexes', 'financial_after']))
                + ['currency' => $offer->currency, 'vat_mode' => $offer->vat_mode, 'vat_rate_bp' => $offer->vat_rate_bp],
        ]);
    }

    /** @param array<string,mixed> $l */
    public function lineAttributes(array $l, int $position): array
    {
        return [
            'position' => $position,
            'chapter' => isset($l['chapter']) && $l['chapter'] !== '' ? mb_substr((string) $l['chapter'], 0, 120) : null,
            'code' => isset($l['code']) && $l['code'] !== '' ? mb_substr((string) $l['code'], 0, 40) : null,
            'description' => (string) ($l['description'] ?? ''),
            'unit' => isset($l['unit']) && $l['unit'] !== '' ? mb_substr((string) $l['unit'], 0, 30) : null,
            'qty' => OfferTotals::qty($l['qty'] ?? '1'),
            'unit_price_minor' => (int) ($l['unit_price_minor'] ?? 0),
            'is_optional' => (bool) ($l['is_optional'] ?? false),
            'is_selected' => (bool) ($l['is_selected'] ?? true),
            'cost_minor' => isset($l['cost_minor']) && $l['cost_minor'] !== '' ? (int) $l['cost_minor'] : null,
        ];
    }

    private function copy(Offer $source, array $overrides): Offer
    {
        $copy = $source->replicate(['snapshot', 'sent_at', 'locked_at', 'public_token_hash', 'public_token_expires_at', 'public_token_revoked_at',
            'client_response', 'client_response_note', 'client_responded_at', 'legacy_source', 'legacy_id']);
        $copy->fill($overrides + ['status' => 'draft']);
        $copy->save();
        foreach ($source->sections()->get() as $s) {
            $copy->sections()->create($s->only(['position', 'title', 'body']));
        }
        foreach ($source->items()->get() as $i) {
            $copy->items()->create($i->only(['position', 'chapter', 'code', 'description', 'unit', 'qty', 'unit_price_minor', 'line_total_minor', 'is_optional', 'is_selected', 'cost_minor']));
        }
        $this->totals->recalculate($copy);

        return $copy->fresh(['items', 'sections']);
    }

    private function syncLeadDraft(?Lead $lead, Offer $offer, ?int $userId, bool $log = true): void
    {
        if (! $lead) {
            return;
        }
        if ($log) {
            $lead->log('offer.created', "A fost creată oferta {$offer->number} (".(self::TYPES[$offer->type] ?? $offer->type).').', ['offer_id' => $offer->id], $userId);
        }
        $early = [LeadStatus::New, LeadStatus::ToContact, LeadStatus::Contacted, LeadStatus::Qualified];
        if (in_array($lead->status, $early, true)) {
            $from = $lead->status;
            $lead->forceFill(['status' => LeadStatus::OfferDraft])->save();
            $lead->log('status', "Status: {$from->label()} → ".LeadStatus::OfferDraft->label().' (ofertă în lucru).', ['from' => $from->value, 'to' => LeadStatus::OfferDraft->value], $userId);
        }
    }
}
