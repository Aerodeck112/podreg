<?php

namespace App\View;

use App\Domain\Pricing\PricingService;
use App\Models\CatalogItem;

/** Read-only presentation helpers for catalog items (public pages). Prices always come from PricingService::toPublicArray(). */
final class ItemPresenter
{
    private static array $quotes = [];

    /** Standard configuration (no options) as the public array. */
    public static function quote(CatalogItem $item): array
    {
        $key = $item->id.'|'.app()->getLocale();

        return self::$quotes[$key] ??= app(PricingService::class)->quoteForItem($item)->toPublicArray(app()->getLocale());
    }

    public static function flush(): void
    {
        self::$quotes = [];
    }

    /**
     * @return array{state:string,amount:?string,from:bool,vat:?string,terms:?string,label:string}
     *                                                                                             state: public (sum shown) | email (sum only by e-mail) | quote (needs an offer)
     */
    public static function price(CatalogItem $item, ?array $quote = null): array
    {
        $q = $quote ?? self::quote($item);
        $vat = self::vatLabel($q['vat_mode'] ?? 'unknown');
        if ($q['visibility'] === 'public' && $q['blocked_reason'] === null && $q['known'] !== null) {
            return ['state' => 'public', 'amount' => $q['known'], 'from' => (bool) $q['is_from'], 'vat' => $vat, 'terms' => $q['delivery_terms'],
                'label' => ($q['is_from'] ? __('de la').' ' : '').$q['known']];
        }
        if ($q['visibility'] === 'email_only' && $q['blocked_reason'] === null) {
            return ['state' => 'email', 'amount' => null, 'from' => false, 'vat' => null, 'terms' => $q['delivery_terms'], 'label' => __('Deviz pe e-mail')];
        }

        return ['state' => 'quote', 'amount' => null, 'from' => false, 'vat' => null, 'terms' => $q['delivery_terms'], 'label' => __('Necesită ofertă')];
    }

    public static function vatLabel(string $mode): string
    {
        return match ($mode) {
            'excluded' => __('fără TVA'),
            'included' => __('TVA inclus'),
            default => __('regim TVA de confirmat'),
        };
    }

    public static function m2(mixed $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').' m²';
    }

    public static function country(?string $code): ?string
    {
        if (! $code) {
            return null;
        }
        $names = ['RO' => 'România', 'FR' => 'Franța', 'BG' => 'Bulgaria', 'AT' => 'Austria', 'RS' => 'Serbia', 'DE' => 'Germania', 'IT' => 'Italia',
            'CH' => 'Elveția', 'BE' => 'Belgia', 'HU' => 'Ungaria', 'MD' => 'Republica Moldova', 'GB' => 'Regatul Unit', 'ES' => 'Spania', 'NL' => 'Țările de Jos'];

        return isset($names[$code]) ? __($names[$code]) : $code;
    }

    /**
     * Technical sheet with KNOWN fields only (unknown stays out, never guessed).
     *
     * @return array<int,array{key:string,label:string,value:string,source:?string}>
     */
    public static function specs(CatalogItem $item): array
    {
        $rows = [];
        $src = $item->spec_sources ?? [];
        $add = function (string $key, string $label, ?string $value) use (&$rows, $src) {
            if ($value !== null && trim($value) !== '') {
                $rows[] = ['key' => $key, 'label' => $label, 'value' => $value, 'source' => $src[$key]['source'] ?? null];
            }
        };
        $text = function (mixed $v): ?string {
            if (is_array($v)) {
                $v = implode(', ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $v)));
            }

            return $v === null || $v === '' ? null : (string) $v;
        };

        $add('area_useful_m2', __('Suprafață utilă'), $item->area_useful_m2 !== null ? self::m2($item->area_useful_m2) : null);
        $add('area_built_m2', __('Suprafață construită'), $item->area_built_m2 !== null ? self::m2($item->area_built_m2) : null);
        $add('area_gross_m2', __('Suprafață desfășurată'), $item->area_gross_m2 !== null ? self::m2($item->area_gross_m2) : null);
        $add('area_terrace_m2', $item->terrace_is_optional ? __('Terasă (opțională)') : __('Terasă'), $item->area_terrace_m2 !== null ? self::m2($item->area_terrace_m2) : null);
        $add('levels', __('Niveluri'), $item->levels !== null ? (string) $item->levels : null);
        $add('rooms', __('Camere'), $item->rooms !== null ? (string) $item->rooms : null);
        $add('dimensions', __('Dimensiuni'), $item->dimensions);
        $add('wood_species', __('Esență'), $item->wood_species);
        $add('wood_sections', __('Secțiuni'), $item->wood_sections);
        $add('walls', __('Pereți'), $text($item->t('walls')));
        $add('insulation', __('Izolație'), $text($item->t('insulation')));
        $add('joinery', __('Tâmplărie'), $text($item->t('joinery')));
        $add('finishes', __('Finisaje'), $text($item->t('finishes')));
        $add('destination', __('Destinație'), $text($item->t('destination')));
        $add('project_year', __('Anul lucrării'), $item->project_year ? (string) $item->project_year : null);
        $add('project_country', __('Țara lucrării'), self::country($item->project_country));
        $add('project_location', __('Localitate'), $item->project_location);

        return $rows;
    }

    /** Headline area for cards: built first, then useful, then gross (label says which one it is). */
    public static function headlineArea(CatalogItem $item): ?array
    {
        foreach (['area_built_m2' => __('construiți'), 'area_useful_m2' => __('utili'), 'area_gross_m2' => __('desfășurați')] as $f => $suffix) {
            if ($item->{$f} !== null) {
                return ['value' => self::m2($item->{$f}), 'suffix' => $suffix];
            }
        }

        return null;
    }

    /** @return array<int,string> */
    public static function list(mixed $v): array
    {
        return array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? trim((string) $x) : '', (array) $v)));
    }
}
