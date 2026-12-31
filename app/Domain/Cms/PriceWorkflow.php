<?php

namespace App\Domain\Cms;

use App\Models\ItemOption;
use App\Models\Price;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Versioned prices: draft → approved → retired.
 * - Only users with `pricing.approve` can approve; approval writes approved_by/at + audit log.
 * - An approved price is never edited in place: a change creates a NEW draft version; when that version
 *   is approved the previous approved version becomes `retired` (no window without a valid price).
 * - A price with `ambiguity` (e.g. "44,875 EUR") cannot be approved until the amount is confirmed manually.
 */
final class PriceWorkflow
{
    public const EDITABLE = ['amount', 'currency', 'basis', 'vat_mode', 'vat_rate_percent', 'vat_rate_bp', 'is_from', 'is_public',
        'delivery_terms', 'conditions', 'valid_from', 'valid_until', 'source', 'raw_source_value', 'kind'];

    public const BASES = ['fixed' => 'Preț fix', 'per_sqm' => 'Pe m²', 'per_unit' => 'Pe bucată'];

    public const VAT_MODES = ['excluded' => 'Fără TVA (TVA se adaugă)', 'included' => 'Cu TVA inclus', 'unknown' => 'Necunoscut (de confirmat)'];

    public const STATUSES = ['draft' => 'Ciornă', 'approved' => 'Aprobat', 'retired' => 'Retras'];

    public const CURRENCIES = ['EUR' => 'EUR', 'RON' => 'RON (lei)'];

    /** Create a new draft version for a priceable (CatalogItem, ItemOption…). */
    public function draft(Model $priceable, array $input, User $author): Price
    {
        $this->authorize($author, 'cms.edit');
        $attrs = $this->attributes($input);
        $kind = $attrs['kind'] ?? ($priceable instanceof ItemOption ? 'option' : 'base');
        $version = ((int) $priceable->prices()->where('kind', $kind)->max('version')) + 1;
        $price = new Price($attrs);
        $price->kind = $kind;
        $price->version = $version;
        $price->approval_status = 'draft';
        $price->author_id = $author->id;
        $priceable->prices()->save($price);
        Audit::log('price.drafted', $price, null, $this->auditable($price), $author->id);

        return $price;
    }

    /**
     * Change a price. Draft: updated in place. Approved/retired: a new draft version is created from it
     * (the approved one stays in force until the new version is approved).
     */
    public function revise(Price $price, array $input, User $author): Price
    {
        $this->authorize($author, 'cms.edit');
        $attrs = $this->attributes($input);
        unset($attrs['raw_source_value']); // the string taken from the site is evidence: it is never rewritten
        if ($price->approval_status === 'draft') {
            $before = $this->auditable($price);
            if (array_key_exists('amount_minor', $attrs) && $price->ambiguity && $attrs['amount_minor'] !== $price->amount_minor) {
                // typing an amount is not a confirmation: the ambiguity flag stays until confirmAmount()
                unset($attrs['amount_minor']);
            }
            $price->fill($attrs)->save();
            Audit::log('price.updated', $price, $before, $this->auditable($price), $author->id);

            return $price;
        }

        return DB::transaction(function () use ($price, $attrs, $author) {
            $new = $price->replicate(['approved_by', 'approved_at']);
            $new->fill($attrs);
            $new->version = ((int) Price::where('priceable_type', $price->priceable_type)->where('priceable_id', $price->priceable_id)->where('kind', $price->kind)->max('version')) + 1;
            $new->approval_status = 'draft';
            $new->author_id = $author->id;
            $new->save();
            Audit::log('price.version_created', $new, $this->auditable($price), $this->auditable($new), $author->id);

            return $new;
        });
    }

    /** Manual confirmation of an ambiguous amount (keeps the raw source value for traceability). */
    public function confirmAmount(Price $price, string $decimalAmount, User $user, ?string $currency = null): Price
    {
        $this->authorize($user, 'pricing.approve');
        if ($price->approval_status !== 'draft') {
            throw new \DomainException('Doar o ciornă poate fi confirmată.');
        }
        $before = $this->auditable($price);
        $money = Money::fromDecimal($this->decimal($decimalAmount), $currency ?: $price->currency);
        if ($money->minor <= 0) {
            throw new \DomainException('Suma confirmată trebuie să fie mai mare decât zero.');
        }
        $price->amount_minor = $money->minor;
        $price->currency = $money->currency;
        $price->ambiguity = null;
        $price->source = mb_substr(trim(($price->source ? $price->source.' | ' : '').'Sumă confirmată manual de '.$user->name.' la '.now()->timezone(config('podreg.display_timezone'))->format('d.m.Y')), 0, 500);
        $price->save();
        Audit::log('price.ambiguity_confirmed', $price, $before, $this->auditable($price), $user->id);

        return $price;
    }

    /** Why can't this price be approved? null = it can. */
    public function approvalBlocker(Price $price): ?string
    {
        return match (true) {
            $price->approval_status !== 'draft' => 'Doar o ciornă poate fi aprobată.',
            filled($price->ambiguity) => 'Valoarea este ambiguă („'.$price->raw_source_value.'”). Confirmă manual suma înainte de aprobare.',
            $price->amount_minor === null => 'Lipsește suma.',
            $price->amount_minor <= 0 => 'Suma trebuie să fie mai mare decât zero.',
            $price->vat_mode !== 'unknown' && $price->is_public && $price->vat_rate_bp === null => null, // rate may come from settings
            default => null,
        };
    }

    public function approve(Price $price, User $approver): Price
    {
        $this->authorize($approver, 'pricing.approve');
        if ($reason = $this->approvalBlocker($price)) {
            throw new \DomainException($reason);
        }

        return DB::transaction(function () use ($price, $approver) {
            $previous = Price::where('priceable_type', $price->priceable_type)->where('priceable_id', $price->priceable_id)
                ->where('kind', $price->kind)->where('approval_status', 'approved')->where('id', '!=', $price->id)->get();
            foreach ($previous as $old) {
                $old->approval_status = 'retired';
                $old->is_public = false;
                $old->save();
                Audit::log('price.retired', $old, ['approval_status' => 'approved'], ['approval_status' => 'retired', 'replaced_by' => $price->id], $approver->id);
            }
            $before = $this->auditable($price);
            $price->approval_status = 'approved';
            $price->approved_by = $approver->id;
            $price->approved_at = now();
            $price->save();
            Audit::log('price.approved', $price, $before, $this->auditable($price), $approver->id);

            return $price;
        });
    }

    public function retire(Price $price, User $user): Price
    {
        $this->authorize($user, 'cms.edit');
        $before = $this->auditable($price);
        $price->approval_status = 'retired';
        $price->is_public = false;
        $price->save();
        Audit::log('price.retired', $price, $before, $this->auditable($price), $user->id);

        return $price;
    }

    /** Form-friendly array for an existing price. */
    public function toForm(Price $price): array
    {
        return [
            'amount' => $price->money()?->decimal(),
            'currency' => $price->currency, 'basis' => $price->basis, 'vat_mode' => $price->vat_mode,
            'vat_rate_percent' => $price->vat_rate_bp === null ? null : rtrim(rtrim(number_format($price->vat_rate_bp / 100, 2, '.', ''), '0'), '.'),
            'is_from' => $price->is_from, 'is_public' => $price->is_public, 'delivery_terms' => $price->delivery_terms,
            'conditions' => $price->conditions, 'valid_from' => $price->valid_from?->toDateString(), 'valid_until' => $price->valid_until?->toDateString(),
            'source' => $price->source, 'raw_source_value' => $price->raw_source_value,
        ];
    }

    /** Map form input (amount as decimal string, VAT as percent) to columns. Unknown stays NULL — never 0. */
    private function attributes(array $input): array
    {
        $out = [];
        foreach (['currency', 'basis', 'vat_mode', 'delivery_terms', 'conditions', 'valid_from', 'valid_until', 'source', 'raw_source_value', 'kind'] as $k) {
            if (array_key_exists($k, $input)) {
                $out[$k] = $input[$k] === '' ? null : $input[$k];
            }
        }
        foreach (['is_from', 'is_public'] as $k) {
            if (array_key_exists($k, $input)) {
                $out[$k] = (bool) $input[$k];
            }
        }
        if (isset($out['currency'])) {
            $out['currency'] = strtoupper((string) $out['currency']);
        }
        if (array_key_exists('amount', $input)) {
            $out['amount_minor'] = blank($input['amount']) ? null : Money::fromDecimal($this->decimal((string) $input['amount']), $out['currency'] ?? ($input['currency'] ?? 'EUR'))->minor;
        } elseif (array_key_exists('amount_minor', $input)) {
            $out['amount_minor'] = $input['amount_minor'] === null ? null : (int) $input['amount_minor'];
        }
        if (array_key_exists('vat_rate_percent', $input)) {
            $out['vat_rate_bp'] = blank($input['vat_rate_percent']) ? null : (int) round(((float) str_replace(',', '.', (string) $input['vat_rate_percent'])) * 100);
        } elseif (array_key_exists('vat_rate_bp', $input)) {
            $out['vat_rate_bp'] = $input['vat_rate_bp'] === null ? null : (int) $input['vat_rate_bp'];
        }

        return $out;
    }

    /** "56960", "56960.5", "56960,50" → exact decimal string. Grouping separators are NOT guessed. */
    private function decimal(string $value): string
    {
        $v = str_replace(["\u{00A0}", ' '], '', trim($value));
        if (preg_match('/^\d+$/', $v)) {
            return $v;
        }
        if (preg_match('/^(\d+)[.,](\d{1,2})$/', $v, $m)) {
            return $m[1].'.'.$m[2];
        }
        throw new \DomainException("Sumă neclară: „{$value}”. Scrie suma fără separator de mii, cu cel mult două zecimale (ex. 56960 sau 56960,50).");
    }

    private function auditable(Price $p): array
    {
        return $p->only(['id', 'kind', 'amount_minor', 'currency', 'basis', 'vat_mode', 'vat_rate_bp', 'is_from', 'is_public', 'delivery_terms',
            'version', 'approval_status', 'approved_by', 'raw_source_value', 'ambiguity', 'source']);
    }

    private function authorize(User $user, string $ability): void
    {
        if (! $user->allows($ability)) {
            throw new AuthorizationException($ability === 'pricing.approve'
                ? 'Nu ai dreptul să aprobi prețuri. Cere unui administrator.'
                : 'Nu ai dreptul să modifici prețuri.');
        }
    }
}
