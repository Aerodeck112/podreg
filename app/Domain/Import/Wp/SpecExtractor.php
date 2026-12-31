<?php

namespace App\Domain\Import\Wp;

/**
 * Fișa tehnică structurată, DOAR din rânduri etichetate explicit în pagină („Suprafață construită: 57,75 m²”).
 * Nu deduce nimic: etichetă cu calificative, valoare aproximativă, format numeric ambiguu sau valori contradictorii → câmpul rămâne NULL.
 * Pentru fiecare câmp completat întoarce și textul exact din pagină (spec_sources).
 */
final class SpecExtractor
{
    private const AREA_LABELS = [
        'area_built_m2' => ['suprafata construita', 'suprafata construita la sol'],
        'area_useful_m2' => ['suprafata utila'],
        'area_terrace_m2' => ['terasa acoperita', 'terasa'],
        'area_terrace_m2:optional' => ['terasa acoperita optionala', 'terasa acoperita (optional)', 'terasa optionala'],
    ];

    private const LEVELS = [
        1 => ['parter', 'un singur nivel', 'pe un nivel', 'parter, un singur nivel'],
        2 => ['parter + etaj', 'parter si etaj', 'parter + mansarda', 'parter si mansarda'],
    ];

    /** @return array{values: array<string,mixed>, sources: array<string,string>} */
    public static function fromText(string $text): array
    {
        $found = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $line));
            if (! preg_match('/^([^:]{3,45}):\s*(.{1,120})$/u', $line, $m)) {
                continue;
            }
            $label = self::fold($m[1]);
            $value = trim($m[2]);
            foreach (self::AREA_LABELS as $field => $labels) {
                if (in_array($label, $labels, true) && ($area = self::area($value)) !== null) {
                    $found[$field][] = [$area, $line];
                }
            }
            if (in_array($label, ['dimensiuni exterioare', 'dimensiuni'], true) && preg_match('/^\d+(?:[.,]\d{1,2})?\s*[×x]\s*\d+(?:[.,]\d{1,2})?(?:\s*[×x]\s*\d+(?:[.,]\d{1,2})?)?\s*m\b/u', $value, $d)) {
                $found['dimensions'][] = [$d[0], $line];
            }
            if (in_array($label, ['etaje', 'regim de inaltime', 'niveluri'], true)) {
                $v = rtrim(self::fold($value), '.');
                foreach (self::LEVELS as $n => $phrases) {
                    if (in_array($v, $phrases, true)) {
                        $found['levels'][] = [$n, $line];
                    }
                }
                $found['levels:seen'][] = [$v, $line];
            }
            if (in_array($label, ['camere', 'numar camere', 'numar de camere', 'dormitoare'], true) && $label !== 'dormitoare' && preg_match('/^(\d{1,2})\.?$/', $value, $r)) {
                $found['rooms'][] = [(int) $r[1], $line];
            }
        }

        $values = $sources = [];
        $take = function (string $key, string $field) use (&$values, &$sources, $found): bool {
            $hits = $found[$key] ?? [];
            if (! $hits || count(array_unique(array_map(fn ($h) => (string) $h[0], $hits))) !== 1) {
                return false; // lipsă sau valori contradictorii în aceeași pagină
            }
            $values[$field] = $hits[0][0];
            $sources[$field] = $hits[0][1];

            return true;
        };
        $take('area_built_m2', 'area_built_m2');
        $take('area_useful_m2', 'area_useful_m2');
        $take('dimensions', 'dimensions');
        $take('rooms', 'rooms');
        // nivelurile: doar dacă TOATE rândurile etichetate sunt formulări recunoscute și concordante
        if (count($found['levels'] ?? []) === count($found['levels:seen'] ?? [])) {
            $take('levels', 'levels');
        }
        // terasa: fie inclusă, fie opțională — niciodată ambele
        $plain = isset($found['area_terrace_m2']);
        $optional = isset($found['area_terrace_m2:optional']);
        if ($plain xor $optional) {
            if ($take($optional ? 'area_terrace_m2:optional' : 'area_terrace_m2', 'area_terrace_m2')) {
                $values['terrace_is_optional'] = $optional;
                $sources['terrace_is_optional'] = $sources['area_terrace_m2'];
            }
        }

        return ['values' => $values, 'sources' => $sources];
    }

    /** „57,75 m²” → "57.75"; „aproximativ 40 m²”, „1.250 m²” (ambiguu) sau text fără unitate → null. */
    private static function area(string $value): ?string
    {
        if (! preg_match('/^(\d{1,4})(?:[.,](\d{1,2}))?\s*m\s*(?:²|2|p)(?![\p{L}\d])/u', $value, $m)) {
            return null;
        }

        return number_format((float) ($m[1].'.'.($m[2] ?? '0')), 2, '.', '');
    }

    private static function fold(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return strtr($s, ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);
    }
}
