<?php

namespace App\Domain\Chat;

use App\Domain\Chat\Knowledge\Tokenizer;
use App\Domain\Chat\Safety\PiiMasker;

/** Reține ce a spus deja vizitatorul (nume, telefon, e-mail, localitate, țară, canal), ca asistentul să nu mai întrebe o dată. */
final class ContactExtractor
{
    public const CHANNELS = ['phone', 'email', 'whatsapp'];

    private const NAME = '/(?i:m[ăa] numesc|numele meu (?:este|e)|m[ăa] cheam[ăa]|sunt|my name is|i am|i\'m|this is|je m\'appelle|je suis|казвам се|аз съм)\s+((?:\p{Lu}[\p{L}\'-]+)(?:\s+\p{Lu}[\p{L}\'-]+){0,2})/u';

    private const PLACE = '/(?i:l[âa]ng[ăa]|aproape de|din|localitatea|comuna|ora[șs]ul|jude[țt]ul|teren (?:[îi]n|la)|(?:locuiesc|stau) (?:[îi]n|la)|near|close to|based in|live in|près de|proche de|j\'habite [àa]|близо до|живея в)\s+((?:\p{Lu}[\p{L}-]+)(?:[ -]\p{Lu}[\p{L}-]+){0,2})/u';

    private const COUNTRIES = [
        'RO' => ['romania', 'roumanie', 'румъния'], 'FR' => ['franta', 'france', 'франция'], 'DE' => ['germania', 'germany', 'allemagne', 'германия'],
        'BG' => ['bulgaria', 'bulgarie', 'българия'], 'AT' => ['austria', 'autriche', 'австрия'], 'IT' => ['italia', 'italy', 'italie', 'италия'],
        'BE' => ['belgia', 'belgium', 'belgique'], 'CH' => ['elvetia', 'switzerland', 'suisse'], 'HU' => ['ungaria', 'hungary', 'hongrie'],
        'RS' => ['serbia', 'serbie', 'сърбия'], 'MD' => ['moldova'], 'ES' => ['spania', 'spain', 'espagne'], 'NL' => ['olanda', 'netherlands', 'pays-bas'],
        'GB' => ['anglia', 'marea britanie', 'united kingdom', 'england', 'royaume-uni'], 'GR' => ['grecia', 'greece', 'grece', 'гърция'],
    ];

    /** @return array<string,string> doar câmpurile găsite în acest mesaj */
    public static function extract(string $text): array
    {
        $out = [];
        if (preg_match(PiiMasker::EMAIL, $text, $m)) {
            $out['email'] = mb_strtolower(rtrim($m[0], '.'));
        }
        if (preg_match(PiiMasker::PHONE, $text, $m)) {
            $out['phone'] = trim($m[0]);
        }
        if (preg_match(self::NAME, $text, $m) && preg_match('/^\p{Lu}/u', $m[1])) {
            $out['name'] = self::tidyName($m[1]);
        }
        if (preg_match(self::PLACE, $text, $m)) {
            $out['location'] = trim($m[1]);
        }
        if ($c = self::country($text)) {
            $out['country'] = $c;
        }
        $n = Tokenizer::normalize($text);
        if (preg_match('/whats ?app/u', $n)) {
            $out['channel'] = 'whatsapp';
        } elseif (preg_match('/(pe|prin|by|par|via) (e-?mail|mail)|pe mail/u', $n)) {
            $out['channel'] = 'email';
        } elseif (preg_match('/(pe|prin|la|by|par) telefon|suna|call me|appel|обад/u', $n)) {
            $out['channel'] = 'phone';
        }

        return $out;
    }

    /** Întrebarea fără datele de contact (nume, telefon, e-mail, „lângă X”): acestea nu se caută în conținut. */
    public static function strip(string $text): string
    {
        $text = PiiMasker::mask($text);
        // și eticheta de lângă dată („telefon 07…”, „my email is …”): nu este un subiect de căutat
        $text = preg_replace('/(?:\b|(?<=\s))(?:nr\.?|num[aă]rul|telefon(?:ul)?|tel\.?|mobil(?:ul)?|e-?mail(?:ul)?|adresa|phone|number|t[ée]l[ée]phone|courriel|телефон(?:ът)?|имейл(?:ът)?)(?:\s+(?:meu|mea|de\s+telefon|de\s+e-?mail|my|mon|ми)){0,3}\s*(?:e|este|is|est|е)?\s*[:\-–]?\s*(?=\[(?:e-mail|telefon)\])/iu', ' ', $text) ?? $text;
        $text = preg_replace([self::NAME, self::PLACE, '/\[(e-mail|telefon)\]/u'], ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public static function country(string $text): ?string
    {
        $n = ' '.Tokenizer::normalize($text).' ';
        foreach (self::COUNTRIES as $code => $names) {
            foreach ($names as $name) {
                if (preg_match('/(?<![\p{L}])'.preg_quote($name, '/').'(?![\p{L}])/u', $n)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** @return string[] numele de țări ca termeni de căutare (nu sunt „subiecte necunoscute”) */
    public static function countryTerms(string $locale): array
    {
        return Tokenizer::tokens(implode(' ', array_merge(...array_values(self::COUNTRIES))), $locale);
    }

    /** Un mesaj scurt, doar din litere, trimis când asistentul a cerut numele. */
    public static function bareName(string $text): ?string
    {
        $t = trim($text, " \t\n.,!");
        if (preg_match('/^\p{L}[\p{L}\'-]+(?:\s+\p{L}[\p{L}\'-]+){0,3}$/u', $t) && mb_strlen($t) <= 60 && ! Safety\Intent::detect($t)['yes'] && ! Safety\Intent::detect($t)['no']) {
            return self::tidyName($t);
        }

        return null;
    }

    private static function tidyName(string $n): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $n) ?? $n), 0, 120);
    }
}
