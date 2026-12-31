<?php

namespace App\Domain\Import\Reports;

use App\Domain\Import\Support\UrlTool;
use App\Support\LegacyPriceParser;

/**
 * Anomalii editoriale cerute de mandat §3.4, calculate din extragerile arhivate (fără rețea):
 * link de cookies greșit, „Poiana Sărată” în Tiny House 23, engleză în interfața RO, prețuri inconsecvente,
 * lei vs EUR, note cu asterisc, titluri/H1 lipsă sau duplicate, shortcode-uri rămase, conturi sociale demo.
 */
final class AnomalyScanner
{
    private const ENGLISH_UI = ['hello', 'get in touch', 'all rights reserved', 'type words and hit enter', 'scroll down', 'read more', 'learn more', 'view more', 'search', 'home', 'homepage', 'shop', 'add to cart', 'our clients', 'contact us', 'get a quote', 'our process', 'leave a comment', 'previous', 'next', 'subscribe', 'follow us', 'grab this deal', 'privacy policy', 'services', 'about us', 'powered by', 'load more', 'view all', 'our works', 'back to home', 'page not found', 'oops'];

    private const EN_WORDS = ['the', 'and', 'with', 'for', 'your', 'our', 'you', 'that', 'this', 'are', 'from', 'will', 'have', 'which', 'their', 'can'];

    private const RO_WORDS = ['și', 'si', 'din', 'cu', 'pentru', 'la', 'este', 'care', 'sau', 'pe', 'în', 'in', 'de', 'un', 'o', 'se', 'sunt', 'prin', 'mai'];

    /**
     * @param  array<string,mixed>  $x  extragerea paginii
     * @return array<int,array{code:string,severity:string,message:string,evidence?:string}>
     */
    public static function page(array $x, ?string $csvSignal = null, bool $isCatalogItem = false): array
    {
        $out = [];
        $add = function (string $code, string $severity, string $message, ?string $evidence = null) use (&$out) {
            $out[] = array_filter(['code' => $code, 'severity' => $severity, 'message' => $message, 'evidence' => $evidence !== null ? mb_substr($evidence, 0, 300) : null]);
        };
        $text = (string) ($x['text'] ?? '');
        $locale = $x['locale'] ?? 'ro';
        $path = UrlTool::pathWithoutLocale($x['url']);

        // H1
        if (count($x['h1'] ?? []) === 0) {
            $add('h1_missing', 'medium', 'Pagina nu are niciun H1.');
        } elseif (count($x['h1']) > 1) {
            $add('h1_multiple', 'medium', 'Pagina are '.count($x['h1']).' elemente H1.', implode(' | ', array_slice($x['h1'], 0, 6)));
        }
        // meta description generată automat cu URL-uri
        if (preg_match('#https?://#', (string) ($x['seo']['description'] ?? ''))) {
            $add('meta_description_url', 'low', 'Meta description conține un URL (generată automat din conținut).', $x['seo']['description']);
        }
        if (empty($x['seo']['description'])) {
            $add('meta_description_missing', 'low', 'Lipsește meta description.');
        }
        // imagini fără alt
        $noAlt = count(array_filter($x['images'] ?? [], fn ($i) => ($i['alt'] ?? '') === '' && in_array($i['role'], ['content', 'plan'], true)));
        if ($noAlt > 0) {
            $add('alt_missing', 'low', "$noAlt imagini fără text alternativ.");
        }
        // Poiana Sărată
        $names = implode("\n", array_map(fn ($i) => str_replace(['-', '_'], ' ', basename((string) parse_url($i['url'], PHP_URL_PATH))).' '.($i['alt'] ?? ''), $x['images'] ?? []));
        if (preg_match_all('/[^.\n]{0,90}Poiana\s+S[ăa]rat[ăa][^.\n]{0,90}/u', $text."\n".$names, $m)) {
            $severity = str_contains($path, 'tiny-house-23') ? 'high' : 'medium';
            $add('poiana_sarata', $severity, count($m[0]).' referințe la „Poiana Sărată”'.(str_contains($path, 'tiny-house-23') ? ' în pagina Tiny House 23 — de verificat dacă descriu același produs (NU se presupune).' : '.'), implode(' ‖ ', array_slice(array_map('trim', $m[0]), 0, 3)));
        }
        // engleză în interfața RO
        if ($locale === 'ro') {
            $hits = [];
            foreach (array_merge($x['ui_texts'] ?? [], array_column(array_filter($x['blocks'] ?? [], fn ($b) => $b['type'] === 'cta'), 'label')) as $t) {
                $lt = mb_strtolower(trim((string) $t));
                foreach (self::ENGLISH_UI as $needle) {
                    if ($lt === $needle || (mb_strlen($needle) > 8 && str_contains($lt, $needle))) {
                        $hits[$t] = true;
                    }
                }
            }
            if (preg_match('/\bScroll Down\b/i', (string) ($x['raw_scroll'] ?? ''))) {
                $hits['Scroll Down'] = true;
            }
            if ($hits) {
                $add('english_in_ro_ui', 'medium', 'Texte în engleză în interfața română (antet/subsol/butoane).', implode(' | ', array_keys($hits)));
            }
            $lang = self::languageGuess($text);
            if ($lang === 'en') {
                $add('english_content_in_ro', 'high', 'Conținutul paginii românești este predominant în engleză (probabil pagină demo a temei).', mb_substr($text, 0, 160));
            }
        }
        // prețuri
        $prices = $x['prices'] ?? [];
        $currencies = array_values(array_unique(array_filter(array_column($prices, 'currency'))));
        if (count($currencies) > 1) {
            $add('price_mixed_currency', 'high', 'Pagina amestecă monede: '.implode(', ', $currencies).'.', implode(' | ', array_column($prices, 'raw')));
        }
        if (in_array('RON', $currencies, true) && $isCatalogItem) {
            $add('price_in_lei', 'medium', 'Preț exprimat în lei, în timp ce majoritatea modelelor sunt în EUR — de confirmat moneda.', implode(' | ', array_column(array_filter($prices, fn ($p) => $p['currency'] === 'RON'), 'raw')));
        }
        foreach ($prices as $p) {
            // separatorul de mii a fost confirmat de proprietar (2026-12-31): rămân semnalate doar valorile care nici așa nu se pot citi
            if (($p['ambiguity'] ?? null) && LegacyPriceParser::parse((string) $p['raw'], true)['amount_minor'] === null) {
                $add('price_ambiguous', 'high', 'Preț cu format ambiguu sau neconfirmat: „'.$p['raw'].'”.', $p['ambiguity']);
            }
            if ($p['has_asterisk'] ?? false) {
                $notes = $x['asterisk_notes'] ?? [];
                $add($notes ? 'price_asterisk_note' : 'price_asterisk_without_note', $notes ? 'medium' : 'high',
                    $notes ? 'Preț cu asterisc; nota asociată trebuie păstrată lângă preț.' : 'Preț cu asterisc, dar pagina nu conține nicio notă care începe cu „*”.', $p['raw'].($notes ? ' — '.$notes[0] : ''));
            }
            if (($p['vat_mode'] ?? 'unknown') === 'unknown' && $isCatalogItem) {
                $add('price_vat_unknown', 'medium', 'Lângă preț nu este precizat regimul de TVA.', $p['raw'].' — '.($p['context'] ?? ''));
            }
        }
        if ($isCatalogItem && count($prices) > 1) {
            $add('price_multiple', 'medium', 'Mai multe sume în aceeași pagină de model.', implode(' | ', array_column($prices, 'raw')));
        }
        if ($csvSignal !== null && $csvSignal !== '') {
            $pageValues = array_map(fn ($p) => self::normalizePrice($p['raw']), $prices);
            if (! $prices) {
                $add('price_csv_not_on_page', 'high', "Inventarul CSV semnalează „{$csvSignal}”, dar în pagină nu s-a găsit niciun preț.");
            } elseif (! in_array(self::normalizePrice($csvSignal), $pageValues, true)) {
                $add('price_differs_from_csv', 'high', "Prețul din pagină diferă de semnalul din CSV („{$csvSignal}”).", implode(' | ', array_column($prices, 'raw')));
            }
        } elseif ($isCatalogItem && $prices && $csvSignal !== null) {
            $add('price_not_in_csv', 'medium', 'Pagina afișează un preț care lipsește din inventarul CSV.', implode(' | ', array_column($prices, 'raw')));
        }
        // un tarif generic pe m² nu trebuie să fie public (valoarea nu se reproduce în rapoarte)
        if (! $isCatalogItem && preg_match('/[^.\n]{0,100}\b\d{2,4}(?:[.,]\d{1,2})?\s*(?:EUR|euro|€)\s*\/\s*m(?:²|2|p)\b[^.\n]{0,100}/iu', $text, $m)) {
            $add('generic_rate_public', 'high', 'Un tarif generic pe m² apare într-o pagină publică — conform mandatului nu trebuie expus; de eliminat înainte de publicarea ciornei.',
                trim((string) preg_replace('/\d{2,4}(?:[.,]\d{1,2})?(\s*(?:EUR|euro|€)\s*\/\s*m)/iu', '[valoare omisă]$1', $m[0])));
        }
        foreach ($x['shortcodes'] ?? [] as $sc) {
            $add('shortcode_leftover', 'medium', 'Shortcode / marcaj neinterpretat rămas în text.', $sc);
        }
        foreach ($x['forms'] ?? [] as $f) {
            if ($f['kind'] !== 'search') {
                $add('form_found', 'info', 'Formular „'.$f['kind'].'” ('.strtoupper($f['method']).') — se înlocuiește cu fluxul nou LeadIntake; nu a fost trimis.', 'câmpuri: '.implode(', ', $f['fields']));
            }
        }
        foreach ($x['embeds'] ?? [] as $e) {
            $add('embed_external', 'info', 'Embed extern ('.$e['provider'].') — reținut ca date, scriptul nu se execută în noua redare.', $e['src']);
        }
        if (($x['raw_text_length'] ?? 0) > 400 && mb_strlen($text) / max(1, $x['raw_text_length']) < 0.8) {
            $add('text_coverage_low', 'medium', 'Textul extras acoperă '.round(100 * mb_strlen($text) / $x['raw_text_length']).'% din textul vizibil al zonei de conținut (formulare/widgeturi neextrase) — de comparat vizual.');
        }

        return $out;
    }

    /** Anomalii la nivel de site (subsol, meniu), din extragerea paginii principale. */
    public static function site(array $home): array
    {
        $out = [];
        $links = $home['footer']['links'] ?? [];
        $byPath = [];
        foreach ($links as $l) {
            $byPath[rtrim((string) parse_url($l['url'], PHP_URL_PATH), '/')][] = $l['label'];
            if (preg_match('/cookie/iu', $l['label']) && ! preg_match('/cookie/i', $l['url'])) {
                $out[] = ['code' => 'footer_cookie_link_wrong', 'severity' => 'high',
                    'message' => 'Linkul „'.$l['label'].'” din subsol NU duce la politica de cookie, ci la '.$l['url'].' (aceeași destinație ca secțiunea de căsuțe).',
                    'evidence' => 'Pagina corectă există: /politica-de-cookie/ (de verificat în raportul de URL-uri).'];
            }
            if (preg_match('/themerex|envato|themeforest/i', $l['url'])) {
                $out[] = ['code' => 'footer_demo_social', 'severity' => 'high', 'message' => 'Link social din subsol către contul demo al temei, nu către PODREG.', 'evidence' => $l['label'].' → '.$l['url']];
            }
            if (UrlTool::isInternal($l['url']) && ! str_ends_with((string) parse_url($l['url'], PHP_URL_PATH), '/')) {
                $out[] = ['code' => 'footer_link_no_trailing_slash', 'severity' => 'low', 'message' => 'Link intern fără bara finală (provoacă un redirect 301 suplimentar).', 'evidence' => $l['label'].' → '.$l['url']];
            }
        }
        foreach ($home['footer']['texts'] ?? [] as $t) {
            if (preg_match('/^(hello|get in touch)$/i', $t) || preg_match('/all rights reserved/i', $t)) {
                $out[] = ['code' => 'english_in_ro_ui', 'severity' => 'medium', 'message' => 'Text în engleză în subsolul românesc.', 'evidence' => $t];
            }
        }
        // etichetă de meniu vs. conținutul categoriei
        foreach ($home['menu'] ?? [] as $item) {
            foreach ($links as $l) {
                if ($item['url'] && rtrim($item['url'], '/') === rtrim($l['url'], '/') && $l['label'] !== '' && mb_strtolower($l['label']) !== mb_strtolower($item['label'])
                    && ! preg_match('/cookie/i', $l['label']) && similar_text(mb_strtolower($l['label']), mb_strtolower($item['label'])) < 6) {
                    $out[] = ['code' => 'label_mismatch', 'severity' => 'medium', 'message' => 'Aceeași destinație are etichete diferite în meniu și subsol.', 'evidence' => '„'.$item['label'].'” (meniu) vs „'.$l['label'].'” (subsol) → '.$l['url']];
                }
            }
        }

        return $out;
    }

    public static function normalizePrice(string $raw): string
    {
        return preg_replace('/\D/', '', $raw).(preg_match('/lei|ron/i', $raw) ? 'RON' : (preg_match('/eur|€/iu', $raw) ? 'EUR' : ''));
    }

    public static function languageGuess(string $text): ?string
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower(mb_substr($text, 0, 6000)), -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) < 40) {
            return null;
        }
        $counts = array_count_values($words);
        $en = array_sum(array_intersect_key($counts, array_flip(self::EN_WORDS)));
        $ro = array_sum(array_intersect_key($counts, array_flip(self::RO_WORDS)));
        if ($en + $ro < 10) {
            return null;
        }

        return $en > $ro * 1.5 ? 'en' : ($ro > $en * 1.5 ? 'ro' : 'mixed');
    }

    /** Textul conține un tarif generic pe m² (care nu are voie să ajungă public)? */
    public static function containsGenericRate(string $text): bool
    {
        return (bool) preg_match('/\b\d{2,4}(?:[.,]\d{1,2})?\s*(?:EUR|euro|€)\s*\/\s*m(?:²|2|p)\b/iu', $text);
    }
}
