<?php

namespace App\Domain\Shop;

use App\Models\Shop\Sku;
use App\Models\Shop\TermsVersion;
use App\Models\User;

/**
 * Decide ce are voie să facă pagina: nimic (draft), campanie informativă (fără încasare) sau vânzare cu transfer.
 * Regula de fier: fără preț aprobat, TVA explicit, cont bancar aprobat, termeni aprobați și stoc NU se acceptă transfer.
 */
class SkuReadiness
{
    public const MESSAGES = [
        'sku_not_active' => 'SKU-ul nu este activat.',
        'checklist_incomplete' => 'Checklistul de publicare are puncte obligatorii nevalidate.',
        'price_not_confirmed' => 'Nu există preț aprobat și valabil.',
        'vat_unknown' => 'Tratamentul TVA nu este confirmat.',
        'vat_rate_missing' => 'Prețul este fără TVA, dar cota TVA nu este setată.',
        'deposit_rule_missing' => 'Regula de avans nu este definită.',
        'deposit_invalid' => 'Avansul configurat nu este valid față de total.',
        'reservation_hours_missing' => 'Termenul de rezervare nu este definit.',
        'fx_rule_missing' => 'Moneda de plată diferă de moneda prețului și nu există regulă de curs aprobată.',
        'bank_account_missing' => 'Nu există cont bancar activ și aprobat în moneda de plată.',
        'terms_missing' => 'Nu există termeni aprobați pentru această limbă.',
        'out_of_stock' => 'Stoc neconfirmat sau epuizat.',
        'launch_exhausted' => 'Contractele la preț de lansare s-au epuizat; produsul necesită ofertă până la aprobarea unui preț nou.',
    ];

    public function __construct(private SkuPricing $pricing, private SkuChecklist $checklist, private LaunchOffer $launch) {}

    public function presentationReady(Sku $sku): bool
    {
        return $this->checklist->pending($sku, 'presentation') === [];
    }

    /** Pagina publică există (în limba dată)? */
    public function pageVisible(Sku $sku, ?string $locale = null): bool
    {
        if (! $sku->isPublishedIn($locale)) {
            return false;
        }

        return $this->presentationReady($sku) && ($sku->info_campaign_enabled || in_array($sku->status, ['active', 'paused'], true));
    }

    /** off | info | sales */
    public function mode(Sku $sku, ?string $locale = null): string
    {
        if (! $this->pageVisible($sku, $locale)) {
            return 'off';
        }

        return $this->transferBlockers($sku, $locale) === [] ? 'sales' : 'info';
    }

    public function canAcceptTransfer(Sku $sku, ?string $locale = null): bool
    {
        return $this->transferBlockers($sku, $locale) === [];
    }

    /** @return array<string,string> cod => mesaj (gol = se pot accepta comenzi cu transfer) */
    public function transferBlockers(Sku $sku, ?string $locale = null, bool $ignoreStatus = false): array
    {
        $b = [];
        $detail = [];
        if (! $ignoreStatus && $sku->status !== 'active') {
            $b[] = 'sku_not_active';
        }
        if ($this->checklist->pending($sku) !== []) {
            $b[] = 'checklist_incomplete';
        }
        $price = $this->pricing->confirmedPrice($sku);
        if (! $price) {
            $b[] = $this->pricing->blockReason($this->pricing->basePrice($sku)) === null && ! $this->launch->available($sku) ? 'launch_exhausted' : 'price_not_confirmed';
        } else {
            if ($price->vat_mode === 'unknown') {
                $b[] = 'vat_unknown';
            } elseif ($price->vat_mode === 'excluded' && $this->pricing->vatRateBp($price) === null) {
                $b[] = 'vat_rate_missing';
            } else {
                // regula de avans, cursul și contul se verifică pe prețul produsului (fără livrare)
                [, , $gross] = $this->pricing->vat($price, $price->money());
                try {
                    PaymentPlan::for($sku, $gross);
                } catch (ShopException $e) {
                    $b[] = $e->reason;
                    $detail[$e->reason] = $e->getMessage(); // spune și moneda contului care lipsește
                }
            }
        }
        // „fără termen” este valid numai dacă e ales explicit; ore necompletate = neconfigurat
        if (! $sku->reservation_hours && ! $sku->reservation_no_expiry) {
            $b[] = 'reservation_hours_missing';
        }
        if (! TermsVersion::current('shop_terms', $locale)) {
            $b[] = 'terms_missing';
        }
        // fără stoc se poate comanda numai dacă produsul e „la comandă”, cu termen de execuție definit
        if ($sku->supplyFor(1) === null) {
            $b[] = 'out_of_stock';
        }
        $out = [];
        foreach (array_unique($b) as $code) {
            $out[$code] = $detail[$code] ?? __(self::MESSAGES[$code] ?? $code);
        }

        return $out;
    }

    /** @throws ShopException */
    public function activate(Sku $sku, User $user): void
    {
        if (! $user->allows('shop.manage')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să activezi produsul.'));
        }
        $blockers = $this->transferBlockers($sku, 'ro', ignoreStatus: true);
        unset($blockers['out_of_stock']); // stocul zero nu blochează activarea, doar comanda
        if ($sku->stock_qty === null && ! $sku->madeToOrderAvailable()) {
            $blockers['out_of_stock'] = __(self::MESSAGES['out_of_stock']);
        }
        if ($blockers !== []) {
            throw new ShopException('not_ready', __('Activarea este blocată: :why', ['why' => implode(' ', $blockers)]), ['blockers' => array_keys($blockers)]);
        }
        $before = $sku->only(['status']);
        $sku->forceFill(['status' => 'active', 'activated_by' => $user->id, 'activated_at' => now()])->save();
        Audit::log('shop.sku.activated', $sku, $before, ['status' => 'active'], $user->id);
    }

    public function pause(Sku $sku, User $user): void
    {
        $before = $sku->only(['status']);
        $sku->forceFill(['status' => 'paused'])->save();
        Audit::log('shop.sku.paused', $sku, $before, ['status' => 'paused'], $user->id);
    }

    /** @throws ShopException */
    public function setInfoCampaign(Sku $sku, User $user, bool $on): void
    {
        if ($on && ! $this->presentationReady($sku)) {
            throw new ShopException('presentation_incomplete', __('Campania informativă cere validarea tuturor datelor de prezentare.'));
        }
        $sku->forceFill(['info_campaign_enabled' => $on])->save();
        Audit::log('shop.sku.info_campaign', $sku, null, ['enabled' => $on], $user->id);
    }

    /** După invalidarea unui punct: un SKU activ care nu mai îndeplinește condițiile trece în pauză. */
    public function enforce(Sku $sku): void
    {
        $sku->refresh();
        if ($sku->status === 'active' && $this->checklist->pending($sku) !== []) {
            $sku->forceFill(['status' => 'paused'])->save();
            Audit::log('shop.sku.auto_paused', $sku, ['status' => 'active'], ['status' => 'paused', 'why' => 'checklist']);
        }
        if ($sku->info_campaign_enabled && ! $this->presentationReady($sku)) {
            $sku->forceFill(['info_campaign_enabled' => false])->save();
        }
    }
}
