<?php

namespace App\Support;

/**
 * Parses price strings found on the legacy site. A value like "44,875" or "56.960"
 * (1–3 digits, one separator, exactly 3 digits) is AMBIGUOUS: it can be a thousands
 * separator or a 3-decimal number. Ambiguous values are never auto-converted — they
 * block automatic calculation for that item until a human confirms.
 *
 * $thousandsConfirmed = true is the explicit mode for values a human has already confirmed as
 * "separator = thousands" (owner decision 2026-12-31 for the prices shown on the legacy site; used
 * only by the import). New or unknown data must keep the strict default.
 */
final class LegacyPriceParser
{
    /** @return array{raw:string, currency:?string, amount_minor:?int, ambiguity:?string, has_asterisk:bool, candidates:array<int,int>} */
    public static function parse(string $raw, bool $thousandsConfirmed = false): array
    {
        $rawTrim = trim($raw);
        $hasAsterisk = str_contains($rawTrim, '*');
        $currency = null;
        if (preg_match('/\b(EUR|euro|€)\b|€/iu', $rawTrim)) {
            $currency = 'EUR';
        } elseif (preg_match('/\b(RON|lei)\b/iu', $rawTrim)) {
            $currency = 'RON';
        }
        if (! preg_match('/\d[\d.,\s\x{00A0}]*/u', $rawTrim, $m)) {
            return ['raw' => $rawTrim, 'currency' => $currency, 'amount_minor' => null, 'ambiguity' => 'Nu conține o valoare numerică.', 'has_asterisk' => $hasAsterisk, 'candidates' => []];
        }
        $num = preg_replace('/[\s\x{00A0}]/u', '', rtrim($m[0], '.,'));
        $amount = null;
        $ambiguity = null;
        $candidates = [];

        if (preg_match('/^\d+$/', $num)) {
            $amount = (int) $num * 100;
        } elseif (preg_match('/^(\d{1,3})([.,])(\d{3})$/', $num, $p)) {
            // one separator followed by exactly three digits
            $candidates = [(int) ($p[1].$p[3]) * 100, (int) round(((float) ($p[1].'.'.$p[3])) * 100)];
            if ($thousandsConfirmed) {
                $amount = $candidates[0];
            }
            $ambiguity = $thousandsConfirmed ? null : "Separator ambiguu „{$p[2]}” în „{$num}”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.";
        } elseif (preg_match('/^\d{1,3}([.,]\d{3})+$/', $num) && count(array_unique(str_split(preg_replace('/\d/', '', $num)))) === 1) {
            // 1.234.567 — repeated same separator => thousands
            $amount = (int) preg_replace('/\D/', '', $num) * 100;
        } elseif (preg_match('/^(\d{1,3}(?:[.,]\d{3})*)([.,])(\d{1,2})$/', $num, $p)) {
            $int = preg_replace('/\D/', '', $p[1]);
            $amount = (int) $int * 100 + (int) str_pad($p[3], 2, '0');
        } elseif (preg_match('/^(\d+)[.,](\d{1,2})$/', $num, $p)) {
            $amount = (int) $p[1] * 100 + (int) str_pad($p[2], 2, '0');
        } else {
            $ambiguity = "Format numeric nerecunoscut: „{$num}”.";
        }
        if ($currency === null) {
            $ambiguity = trim(($ambiguity ? $ambiguity.' ' : '').'Moneda lipsește.');
            $amount = null;
        }
        if ($hasAsterisk && $ambiguity === null && ! $thousandsConfirmed) {
            $ambiguity = 'Valoare cu asterisc: verifică nota asociată înainte de aprobare.';
            $candidates = $amount !== null ? [$amount] : $candidates;
            $amount = null;
        }

        return ['raw' => $rawTrim, 'currency' => $currency, 'amount_minor' => $ambiguity ? null : $amount, 'ambiguity' => $ambiguity, 'has_asterisk' => $hasAsterisk, 'candidates' => $candidates];
    }
}
