<?php

namespace App\Domain\Chat\Knowledge;

/**
 * Tokenizare portabilă pentru indexul local: litere mici, fără diacritice (latine), chirilice păstrate,
 * cuvinte de legătură eliminate, stemming ușor RO/EN/FR/BG. Aceeași funcție la indexare și la căutare.
 */
final class Tokenizer
{
    private const MAP = [
        'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss',
        'm²' => 'm2', '’' => "'",
    ];

    private const STOP = [
        'ro' => ['si', 'sau', 'de', 'la', 'in', 'pe', 'cu', 'din', 'un', 'o', 'a', 'al', 'ale', 'ai', 'este', 'e', 'sunt', 'care', 'ce', 'cat', 'cum', 'ca', 'sa', 'se', 'nu', 'da', 'am', 'are', 'au', 'fi', 'mai', 'pentru', 'prin', 'fara', 'dar', 'daca', 'imi', 'mi', 'ma', 'ne', 'va', 'vreau', 'pot', 'poate', 'as', 'ati', 'fata', 'aceasta', 'acest', 'lui', 'ei', 'lor', 'cel', 'cea', 'unei', 'unui', 'il', 'le', 'li', 'eu', 'tu', 'voi', 'noi', 'despre', 'fie', 'tot', 'doar', 'trebuie', 'exista', 'aveti', 'avem', 'ati', 'buna', 'ziua', 'salut', 'multumesc', 'rog', 'te', 'ti', 'mp'],
        'en' => ['the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'on', 'at', 'for', 'with', 'is', 'are', 'be', 'it', 'this', 'that', 'what', 'how', 'do', 'does', 'can', 'i', 'you', 'we', 'my', 'your', 'me', 'have', 'has', 'not', 'from', 'by', 'as', 'if', 'there', 'about', 'would', 'like', 'want', 'hello', 'hi', 'please', 'thanks'],
        'fr' => ['le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'et', 'ou', 'a', 'au', 'aux', 'en', 'dans', 'sur', 'pour', 'par', 'avec', 'est', 'sont', 'ce', 'cette', 'que', 'qui', 'quoi', 'quel', 'quelle', 'comment', 'je', 'tu', 'il', 'nous', 'vous', 'ne', 'pas', 'mon', 'ma', 'mes', 'votre', 'vos', 'se', 'si', 'y', 'd', 'l', 'j', 'qu', 'n', 's', 'c', 'bonjour', 'merci', 'peux', 'puis', 'veux'],
        'bg' => ['и', 'или', 'на', 'в', 'във', 'с', 'със', 'за', 'от', 'до', 'по', 'е', 'са', 'се', 'да', 'не', 'ли', 'как', 'какво', 'кой', 'коя', 'което', 'това', 'този', 'тази', 'аз', 'ти', 'ние', 'вие', 'ми', 'ми', 'има', 'имам', 'имате', 'мога', 'може', 'искам', 'здравейте', 'благодаря', 'моля', 'към', 'при', 'че'],
    ];

    private const SUFFIX = [
        'ro' => ['urilor', 'ului', 'urile', 'ilor', 'elor', 'ile', 'ele', 'lor', 'uri', 'ul', 'le', 'ii', 'ei', 'ea', 'ua', 'a', 'e', 'i', 'u'],
        'en' => ['ations', 'ation', 'ings', 'ing', 'ies', 'ed', 'es', 's'],
        'fr' => ['ements', 'ement', 'ations', 'ation', 'euses', 'euse', 'aux', 'es', 'ee', 'er', 'ez', 's', 'e'],
        'bg' => ['ията', 'ите', 'ата', 'ото', 'ият', 'ят', 'ът', 'та', 'то', 'те', 'и', 'а', 'я', 'о', 'е'],
    ];

    /** Forme care trebuie să se întâlnească după stemming (întrebare ↔ conținut). */
    private const ALIAS = [
        'ro' => ['livrat' => 'livrar', 'livr' => 'livrar', 'livrez' => 'livrar', 'costa' => 'cost', 'costur' => 'cost', 'montez' => 'montaj', 'montat' => 'montaj', 'montar' => 'montaj',
            'inclusa' => 'inclus', 'includ' => 'inclus', 'intra' => 'inclus', 'pregatesc' => 'pregatit', 'pregatir' => 'pregatit', 'pregat' => 'pregatit', 'strainatat' => 'strainatat', 'm2' => 'm2', 'metr' => 'm2'],
        'en' => ['deliver' => 'delivery', 'deliveri' => 'delivery', 'ship' => 'delivery', 'shipp' => 'delivery', 'assembl' => 'assembly', 'includ' => 'include', 'pric' => 'price'],
        'fr' => ['livr' => 'livraison', 'livrais' => 'livraison', 'mont' => 'montage', 'inclu' => 'inclus', 'compri' => 'inclus'],
        'bg' => [],
    ];

    public static function normalize(string $text): string
    {
        return strtr(mb_strtolower($text, 'UTF-8'), self::MAP);
    }

    /** @return string[] termeni (cu repetiții) */
    public static function tokens(string $text, string $locale): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', self::normalize($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
            if (($t = self::term($w, $locale)) !== null) {
                $out[] = $t;
            }
        }

        return $out;
    }

    public static function term(string $w, string $locale): ?string
    {
        if (ctype_digit($w)) {
            return mb_strlen($w) <= 8 ? $w : null;
        }
        if (mb_strlen($w) < 2 || in_array($w, self::STOP[$locale] ?? self::STOP['ro'], true)) {
            return null;
        }
        $w = self::stem($w, $locale);

        return mb_substr(self::ALIAS[$locale][$w] ?? $w, 0, 48);
    }

    public static function stem(string $w, string $locale): string
    {
        if (preg_match('/\d/', $w)) {
            return $w;
        }
        foreach (self::SUFFIX[$locale] ?? [] as $s) {
            $len = mb_strlen($s);
            if (mb_strlen($w) - $len >= 3 && mb_substr($w, -$len) === $s) {
                return mb_substr($w, 0, -$len);
            }
        }

        return $w;
    }

    /** @return array<string,int> termen => frecvență */
    public static function frequencies(string $text, string $locale): array
    {
        return array_count_values(self::tokens($text, $locale));
    }

    /** @return string[] propoziții */
    public static function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?…])\s+(?=[\p{Lu}\p{N}«„"])|\n+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== ''));
    }
}
