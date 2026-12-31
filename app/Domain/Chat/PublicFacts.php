<?php

namespace App\Domain\Chat;

use App\Domain\Pricing\PricingService;
use App\Domain\Seo\Urls;
use App\Models\CatalogItem;
use Illuminate\Support\Facades\Schema;

/**
 * Prețuri, disponibilitate și livrare — EXCLUSIV din funcții de server, cu aceleași drepturi ca vizitatorul:
 *   preț: PricingService::quoteForItem(...)->toPublicArray() (nimic pentru email_only/none; ambiguu ⇒ „Necesită ofertă”);
 *   disponibilitate: starea publică a SKU-ului (SkuReadiness::mode);
 *   livrare: condiția afișată + zona aprobată din modulul Shop (fără costuri; fără scriere în baza de date).
 * Nu citește: tariful generic pe m², costuri, conturi bancare, lead-uri, comenzi.
 */
class PublicFacts
{
    public function __construct(private PricingService $pricing) {}

    /**
     * @param  string[]  $topics  price|availability|delivery
     * @return array{lines:string[], needs:string[], title:?string, url:?string}
     */
    public function for(?CatalogItem $item, array $topics, ?string $country, string $locale): array
    {
        $out = ['lines' => [], 'needs' => [], 'title' => null, 'url' => null];
        $t = fn (string $k, array $r = []) => trans('chat.'.$k, $r, $locale);
        if (! $item || ! $item->isPublishedIn($locale)) {
            if (in_array('delivery', $topics, true) && $country && $country !== 'RO') {
                $out['needs'][] = $t('needs.delivery_abroad');
            }

            return $out; // nimic despre ce nu este publicat
        }
        $title = (string) $item->t('title', $locale);
        $out['title'] = $title;
        $out['url'] = Urls::url($item, $locale);
        $q = null;
        try {
            $q = $this->pricing->quoteForItem($item, [], null, $locale)->toPublicArray($locale);
        } catch (\Throwable) {
            // fără sumă
        }

        if (in_array('price', $topics, true)) {
            if ($q && $q['visibility'] === 'public' && $q['blocked_reason'] === null && $q['known'] !== null) {
                $out['lines'][] = $t('facts.price_public', [
                    'title' => $title, 'amount' => ($q['is_from'] ? $t('facts.from').' ' : '').$q['known'],
                    'vat' => $t('facts.vat_'.(in_array($q['vat_mode'], ['included', 'excluded'], true) ? $q['vat_mode'] : 'unknown')),
                    'terms' => $q['delivery_terms'] ? ', '.$q['delivery_terms'] : '',
                ]);
                if (! $q['is_complete'] || $q['is_from']) {
                    $out['lines'][] = $t('facts.price_from_note');
                }
            } elseif ($q && $q['visibility'] === 'email_only' && $q['blocked_reason'] === null) {
                $out['lines'][] = $t('facts.price_email', ['title' => $title]);
            } else {
                $raw = $this->rawSiteValue($item, $q);
                $out['lines'][] = $raw !== null
                    ? $t('facts.price_raw', ['title' => $title, 'value' => $raw])
                    : $t('facts.price_quote', ['title' => $title]);
                $out['needs'][] = $t('needs.price');
            }
        }

        $sku = $this->sku($item);
        if (in_array('availability', $topics, true)) {
            $mode = $sku ? $this->skuMode($sku, $locale) : null;
            if ($mode === 'sales') {
                $out['lines'][] = $t('facts.avail_sales', ['title' => $title]);
            } elseif ($mode === 'info') {
                $out['lines'][] = $t('facts.avail_info', ['title' => $title]);
                $out['needs'][] = $t('needs.availability');
            } else {
                $out['lines'][] = $t('facts.avail_unknown', ['title' => $title]);
                $out['needs'][] = $t('needs.availability');
            }
        }

        if (in_array('delivery', $topics, true)) {
            if ($q && $q['delivery_terms']) {
                $out['lines'][] = $t('facts.delivery_terms', ['title' => $title, 'terms' => $q['delivery_terms']]);
            }
            $zone = $sku && $country ? $this->zone($sku, $country) : null;
            if ($zone === 'served') {
                $out['lines'][] = $t('facts.delivery_served');
                $out['needs'][] = $t('needs.delivery_access');
            } elseif ($zone === 'not_served') {
                $out['lines'][] = $t('facts.delivery_not_served');
            } elseif ($country && $country !== 'RO') {
                $out['needs'][] = $t('needs.delivery_abroad');
            } else {
                $out['needs'][] = $t('needs.delivery');
            }
        }

        return $out;
    }

    /** Pagina publică a produsului finit Tiny House 22 m² există în limba dată? */
    public function tiny22Visible(string $locale): bool
    {
        $class = 'App\Models\Shop\Sku';
        try {
            if (! class_exists($class) || ! Schema::hasTable('skus') || ! ($sku = $class::tiny22())) {
                return false;
            }

            return $this->skuMode($sku, $locale) !== 'off';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * „Pe site apare: …” — exact șirul pe care pagina publică a modelului îl afișează deja pentru un preț neaprobat
     * (aceeași regulă ca pagina: App\View\ItemPresenter::rawPrice). Se citează literal, ca valoare neconfirmată,
     * fără interpretare și fără calcule. Se poate opri din setări (chat.cite_raw_price).
     */
    private function rawSiteValue(CatalogItem $item, ?array $q): ?string
    {
        if (! ChatSettings::get('cite_raw_price', true)) {
            return null;
        }
        $presenter = 'App\View\ItemPresenter';
        try {
            if (is_callable([$presenter, 'rawPrice'])) {
                $raw = $presenter::rawPrice($item);
            } else {
                $raw = $item->price_display === 'public' ? $this->pricing->basePrice($item)?->raw_source_value : null;
            }
        } catch (\Throwable) {
            return null;
        }

        return filled($raw) ? trim((string) $raw) : null;
    }

    private function sku(CatalogItem $item): ?object
    {
        $class = 'App\Models\Shop\Sku';
        try {
            return class_exists($class) && Schema::hasTable('skus') ? $class::where('catalog_item_id', $item->id)->first() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function skuMode(object $sku, string $locale): string
    {
        $class = 'App\Domain\Shop\SkuReadiness';
        try {
            return class_exists($class) ? (string) app($class)->mode($sku, $locale) : 'off';
        } catch (\Throwable) {
            return 'off';
        }
    }

    /** served | not_served | null (necunoscut) — doar zone active și aprobate; costurile nu se citesc. */
    private function zone(object $sku, string $country): ?string
    {
        $class = 'App\Domain\Shop\DeliveryResolver';
        try {
            if (! class_exists($class)) {
                return null;
            }
            $zone = app($class)->zoneFor($sku, $country, null);

            return $zone ? ($zone->is_served ? 'served' : 'not_served') : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
