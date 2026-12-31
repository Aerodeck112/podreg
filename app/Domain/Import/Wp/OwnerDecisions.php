<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Support\UrlTool;

/**
 * Deciziile proprietarului din 2026-12-31 care schimbă comportamentul importului (docs/DECISIONS.md, docs/MIGRATION.md):
 *  - prețurile de pe site se păstrează ca atare, cu separatorul interpretat ca separator de mii, și se aprobă;
 *  - paginile demo ale temei se elimină (adresele lor răspund 410 Gone);
 *  - /termeni-si-conditii/ nu se preia: pagina este rescrisă.
 */
final class OwnerDecisions
{
    public const PRICE_CONFIRMATION = 'confirmare proprietar 2026-12-31: valorile de pe site, separator de mii';

    public const REMOVED_REASON = 'Eliminat la cererea proprietarului (pagină demo a temei) — adresa răspunde 410 Gone.';

    public const REPLACED_REASON = 'Înlocuită cu text nou la cererea proprietarului — conținutul vechi nu se preia; adresa se păstrează.';

    public const REDIRECT_NOTE_410 = 'Pagină demo a temei, eliminată la cererea proprietarului (import).';

    /** Pagini demo ale temei (inclusiv șabloanele builder-ului și linkurile demo rămase în meniu). */
    private const REMOVED = [
        '#^/(our-clients|service-plus|privacy-policy|404-page|contact-us|get-a-quote|our-process)/?$#',
        '#^/(cpt_layouts|layouts)(/|$)#',
    ];

    private const REPLACED = ['#^/termeni-si-conditii/?$#'];

    public static function isRemoved(string $url): bool
    {
        return self::matches(self::REMOVED, $url);
    }

    public static function isReplaced(string $url): bool
    {
        return self::matches(self::REPLACED, $url);
    }

    /** @return array{kind:string, reason:string}|null */
    public static function exclusion(string $url): ?array
    {
        return match (true) {
            self::isRemoved($url) => ['kind' => 'removed', 'reason' => self::REMOVED_REASON],
            self::isReplaced($url) => ['kind' => 'replaced', 'reason' => self::REPLACED_REASON],
            default => null,
        };
    }

    private static function matches(array $patterns, string $url): bool
    {
        $path = UrlTool::pathWithoutLocale($url);
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }
}
