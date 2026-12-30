<?php

namespace App\Domain\Import\Wp;

/** Recunoaște ecranele de verificare / captcha / blocare, ca să nu fie importate ca pagini. */
final class ChallengeDetector
{
    public static function detect(string $html, ?int $status = null): ?string
    {
        $head = mb_strtolower(mb_substr($html, 0, 60000));
        $title = preg_match('#<title[^>]*>(.*?)</title>#is', $head, $m) ? trim(html_entity_decode($m[1])) : '';
        if (preg_match('/just a moment|attention required|checking your browser|verifying you are human|are you (a )?human|access denied|security check|one more step|robot check|captcha|verificare de securitate|bot verification|please wait while/i', $title)) {
            return 'Ecran de verificare (titlu: „'.mb_substr($title, 0, 80).'”)';
        }
        foreach (['cf-challenge' => 'Cloudflare challenge', 'cf_chl_opt' => 'Cloudflare challenge', 'challenge-platform' => 'Cloudflare challenge', 'sgcaptcha' => 'SiteGround captcha', '/.well-known/captcha/' => 'captcha', 'wordfence' => 'Wordfence block', 'imunify360' => 'Imunify360 challenge', 'ddos-guard' => 'DDoS-Guard', 'px-captcha' => 'PerimeterX captcha'] as $needle => $label) {
            if (str_contains($head, $needle) && ! str_contains($head, 'wp-content/themes')) {
                return 'Ecran de verificare ('.$label.')';
            }
        }
        $text = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style|noscript)[^>]*>.*?</\1>#is', '', $html))));
        if (in_array($status, [403, 429, 503], true) && mb_strlen($text) < 1500) {
            return "Răspuns HTTP $status fără conținut editorial";
        }
        if (mb_strlen($text) < 200 && (str_contains($head, 'http-equiv="refresh"') || str_contains($head, 'recaptcha') || str_contains($head, 'hcaptcha') || str_contains($head, 'turnstile'))) {
            return 'Pagină intermediară (refresh/captcha) fără conținut';
        }

        return null;
    }
}
