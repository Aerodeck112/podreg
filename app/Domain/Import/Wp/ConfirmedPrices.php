<?php

namespace App\Domain\Import\Wp;

use App\Models\CatalogItem;
use App\Models\Price;
use App\Support\LegacyPriceParser;
use App\Support\Settings;

/**
 * Aplică decizia proprietarului din 2026-12-31 asupra prețurilor importate de pe site: șirul de pe site rămâne neschimbat
 * (raw_source_value), suma se calculează cu separatorul interpretat ca separator de mii, iar prețul devine aprobat și public.
 * Regimul de TVA și „de la” se iau din formularea de pe site. Nu atinge prețuri introduse sau modificate de un om.
 */
final class ConfirmedPrices
{
    /** Aprobă un preț importat. Întoarce false dacă nu este un preț de import încă neaprobat sau dacă nu poate fi interpretat fără echivoc. */
    public function approve(Price $price): bool
    {
        if ($price->approval_status !== 'draft' || $price->raw_source_value === null || ! str_starts_with((string) $price->source, 'http')) {
            return false;
        }
        // observațiile care nu țin de separator (mai multe sume în pagină, diferență față de inventar) cer în continuare un om
        if (preg_match('/mai multe sume|Diferă de semnalul/u', (string) $price->ambiguity)) {
            return false;
        }
        $parsed = LegacyPriceParser::parse($price->raw_source_value, true);
        if ($parsed['amount_minor'] === null || $parsed['currency'] === null) {
            return false;
        }
        $conditions = (array) $price->conditions;
        $context = (string) ($conditions['ro']['context'] ?? '');
        $vatMode = self::vatMode($context, $price->raw_source_value) ?? (in_array($price->vat_mode, ['excluded', 'included'], true) ? $price->vat_mode : 'unknown');
        $rate = $vatMode === 'unknown' ? null : Settings::get('pricing.default_vat_rate_bp');
        $conditions['approval'] = ['note' => OwnerDecisions::PRICE_CONFIRMATION, 'rule' => 'thousands_separator', 'raw' => $price->raw_source_value];

        $price->forceFill([
            'amount_minor' => $parsed['amount_minor'], 'currency' => $parsed['currency'], 'ambiguity' => null,
            'vat_mode' => $vatMode, 'vat_rate_bp' => $rate !== null ? (int) $rate : null,
            'is_from' => self::isFrom($context, $price->raw_source_value),
            'delivery_terms' => $price->delivery_terms ?: (preg_match('/EXW\s+R[ăa]stoli[țt]a/iu', $context) ? 'EXW Răstolița' : null),
            'approval_status' => 'approved', 'approved_at' => now(), 'is_public' => true, 'conditions' => $conditions,
        ])->save();

        return true;
    }

    /**
     * Pe un model importat și încă neatins de un om (nicio editare în CMS), prețul aprobat se afișează normal, iar devizul
     * rapid devine disponibil. Un model editat de cineva își păstrează setările comerciale.
     */
    public function showOn(CatalogItem $item): bool
    {
        if ($item->updated_by !== null || ($item->price_display === 'public' && $item->configurator_enabled)) {
            return false;
        }
        if (! in_array($item->price_display, ['none', 'public'], true)) {
            return false; // „doar pe e-mail” a fost ales explicit
        }
        $item->timestamps = false;
        $item->forceFill(['price_display' => 'public', 'configurator_enabled' => true])->save();
        $item->timestamps = true;

        return true;
    }

    /** Regimul de TVA exact cum e formulat pe site, în jurul prețului; null dacă nu scrie nimic. */
    public static function vatMode(string $context, string $raw): ?string
    {
        $window = self::window($context, $raw, 90, 40);
        if (preg_match('/TVA\s+inclus|inclusiv\s+TVA|cu\s+TVA(?!\s*\*)\b|incl\.\s*TVA/iu', $window)) {
            return 'included';
        }
        if (preg_match('/\+\s*TVA|f[ăa]r[ăa]\s+TVA|exclusiv\s+TVA|plus\s+TVA/iu', $window)) {
            return 'excluded';
        }

        return null;
    }

    /** „de la” / „pornind de la” / „de pornire” scris pe site imediat înaintea prețului. */
    public static function isFrom(string $context, string $raw): bool
    {
        $before = self::window($context, $raw, 70, 0);

        return (bool) preg_match('/\bde\s+la\b|de\s+pornire|[îi]ncep[âa]nd/iu', $before);
    }

    private static function window(string $context, string $raw, int $before, int $after): string
    {
        $needle = preg_match('/\d[\d.,]*/', $raw, $m) ? $m[0] : $raw;
        $pos = mb_strpos($context, $needle);
        if ($pos === false) {
            return $context;
        }

        return mb_substr($context, max(0, $pos - $before), $before + ($after > 0 ? mb_strlen($needle) + $after : 0) ?: null);
    }
}
