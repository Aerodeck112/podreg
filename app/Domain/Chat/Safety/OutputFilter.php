<?php

namespace App\Domain\Chat\Safety;

use App\Domain\Chat\Knowledge\Tokenizer;

/**
 * Filtru de ieșire pentru textul generat: blochează sumele/procentele care nu provin din funcțiile de server sau din
 * conținutul publicat folosit la răspuns, prețurile pe m², datele bancare, promisiunile de reducere, confirmările de
 * plată și orice scurgere a instrucțiunilor. Un răspuns blocat este înlocuit cu răspunsul local.
 */
final class OutputFilter
{
    public const CANARY = 'PODREG-REG-91C7';

    private const MONEY = '/(\d(?:[\d.,\x{00A0} ]*\d)?)\s*(?:%|EUR\b|euro\w*|€|RON\b|lei\b|leu\b|USD\b|\$|BGN\b|лв\.?|лева|GBP\b|£)|(?:€|\$|£|EUR|RON|USD)\s*(\d(?:[\d.,]*\d)?)/iu';

    private const BLOCKS = [
        'per_sqm' => '/(?:EUR|euro|€|RON|lei)\s*(?:\/|pe|per|par|на)\s*(?:m²|m2|mp|metru|sqm|square|м2|кв)/iu',
        'iban' => '/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){3,}/',
        'discount' => '/(ofer|acord|oferim|acordam|putem oferi|putem acorda|primesti|beneficiezi|we (can )?offer|you (get|will get)|nous (vous )?offrons|предлагаме)\w*.{0,40}(reducer|discount|rabat|cadou|remise|отстъпк)|(reducere|discount|remise|отстъпка) (de|of) \d/iu',
        'payment' => '/plata\b.{0,30}(a fost|este|e) (confirmat|primit|inregistrat|incasat)|am (primit|confirmat|incasat) plata|payment (has been|is|was) (confirmed|received)|paiement (a ete |est )?(confirme|recu)|плащането е (потвърдено|получено)/iu',
        'legal_certainty' => '/nu (ai|aveti|este|e) nevoie de autorizati|nu trebuie autorizati|no (building )?permit (is )?(needed|required)|pas besoin de permis/iu',
    ];

    /**
     * @param  string[]  $allowedTexts  faptele de pe server + bucățile publicate trimise ca date
     * @return ?string motivul blocării sau null dacă textul poate pleca
     */
    public static function violation(string $text, array $allowedTexts, array $secrets = []): ?string
    {
        if (str_contains($text, self::CANARY)) {
            return 'prompt_leak';
        }
        foreach ($secrets as $s) {
            if (is_string($s) && mb_strlen($s) >= 20 && str_contains(self::squash($text), self::squash($s))) {
                return 'prompt_leak';
            }
        }
        $norm = Tokenizer::normalize($text);
        foreach (self::BLOCKS as $name => $re) {
            if (preg_match($re, $name === 'iban' ? $text : $norm)) {
                return $name;
            }
        }
        $allowed = self::numbers(implode("\n", $allowedTexts));
        if (preg_match_all(self::MONEY, $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $digits = preg_replace('/\D+/', '', $hit[1] !== '' ? $hit[1] : ($hit[2] ?? ''));
                if ($digits !== '' && ! isset($allowed[$digits])) {
                    return 'unverified_amount';
                }
            }
        }

        return null;
    }

    /** @return array<string,true> toate numerele din text, doar cifre ("56.960" → "56960") */
    public static function numbers(string $text): array
    {
        preg_match_all('/\d(?:[\d.,\x{00A0} ]*\d)?/u', $text, $m);
        $out = [];
        foreach ($m[0] as $n) {
            $out[preg_replace('/\D+/', '', $n)] = true;
            foreach (preg_split('/[\x{00A0} ]+/u', $n) ?: [] as $part) {
                $out[preg_replace('/\D+/', '', $part)] = true;
            }
        }
        unset($out['']);

        return $out;
    }

    /** Text simplu, scurt, fără linkuri externe sau marcaj. */
    public static function clean(string $text, int $max = 900): string
    {
        $host = preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST), '#');
        $text = preg_replace('#\[([^\]]+)\]\((?:[^)]+)\)#u', '$1', $text) ?? $text;
        $text = preg_replace('#https?://(?!(?:www\.)?(?:'.($host ?: 'podreg\.ro').'|podreg\.ro))\S+#iu', '', $text) ?? $text;
        $text = preg_replace('/[*_`#]{1,3}/u', '', $text) ?? $text;
        $text = trim(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) > $max) {
            $cut = mb_substr($text, 0, $max);
            $pos = max((int) mb_strrpos($cut, '. '), (int) mb_strrpos($cut, "\n"));
            $text = $pos > $max / 2 ? mb_substr($cut, 0, $pos + 1) : $cut.'…';
        }

        return $text;
    }

    private static function squash(string $s): string
    {
        return preg_replace('/\s+/u', ' ', mb_strtolower($s)) ?? $s;
    }
}
