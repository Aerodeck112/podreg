<?php

namespace App\Domain\Google;

/**
 * ID-urile Google din panou („Google și SEO”): validare, configurația trimisă în pagină și sursele CSP necesare.
 * Scripturile Google pornesc numai în producție și numai după acordul vizitatorului (resources/js/core/google.js).
 * Surse CSP: developers.google.com/tag-platform/security/guides/csp (citit la 2026-12-31).
 */
final class GoogleTags
{
    /** cheie de setare => [model valid, exemplu] */
    public const IDS = [
        'analytics.ga4_id' => ['/^G-[A-Z0-9]{4,20}$/', 'G-XXXXXXXXXX'],
        'google.gtm_id' => ['/^GTM-[A-Z0-9]{4,12}$/', 'GTM-XXXXXXX'],
        'google.ads_id' => ['/^AW-\d{6,15}$/', 'AW-123456789'],
        'google.ads_lead_label' => ['/^[A-Za-z0-9_-]{6,60}$/', 'AbC-D_efG-h12_34-567'],
        'google.ads_phone_label' => ['/^[A-Za-z0-9_-]{6,60}$/', 'AbC-D_efG-h12_34-567'],
    ];

    public static function valid(string $key, mixed $value): bool
    {
        return is_string($value) && preg_match(self::IDS[$key][0], $value) === 1;
    }

    public static function id(string $key): ?string
    {
        $v = setting($key);

        return self::valid($key, $v) ? $v : null;
    }

    /** Codul de verificare, din valoare simplă sau din eticheta <meta> lipită întreagă. NULL dacă nu arată a cod. */
    public static function verificationCode(?string $input): ?string
    {
        $input = trim((string) $input);
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $input, $m)) {
            $input = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_=-]{10,120}$/', $input) ? $input : null;
    }

    /** Publicitatea cere un acord mai larg decât măsurarea. GTM poate porni orice etichetă, deci este tratat la fel. */
    public static function needsMarketing(): bool
    {
        return self::id('google.ads_id') !== null || self::id('google.gtm_id') !== null;
    }

    /** @return array<string,string>|null ce primește browserul; NULL = nimic de pornit */
    public static function client(): ?array
    {
        if (! app()->environment('production')) {
            return null;
        }
        if ($gtm = self::id('google.gtm_id')) {
            return ['gtm' => $gtm]; // cu Tag Manager, Analytics și Ads se pornesc din container; altfel s-ar număra de două ori
        }

        return array_filter([
            'ga4' => self::id('analytics.ga4_id'),
            'ads' => $ads = self::id('google.ads_id'),
            'lead' => $ads ? self::id('google.ads_lead_label') : null,
            'phone' => $ads ? self::id('google.ads_phone_label') : null,
        ]) ?: null;
    }

    /** @return array<string,list<string>> directivă => surse; gol cât timp nu este configurat niciun serviciu */
    public static function csp(): array
    {
        if (! $c = self::client()) {
            return [];
        }
        $tag = 'https://www.googletagmanager.com';
        $img = [$tag, 'https://*.google-analytics.com'];
        $connect = [$tag, 'https://*.google-analytics.com', 'https://*.google.com'];
        $script = [$tag];
        $frame = [$tag];
        if (isset($c['ads']) || isset($c['gtm'])) {
            $script = [...$script, 'https://www.googleadservices.com', 'https://www.google.com'];
            // Google cere fiecare domeniu național separat: România și piețele vizate de PODREG
            $national = array_map(fn ($tld) => 'https://www.google.'.$tld, ['ro', 'fr', 'bg', 'at', 'de', 'it', 'be', 'ch', 'hu', 'co.uk']);
            $ads = ['https://*.google.com', 'https://www.googleadservices.com', 'https://*.g.doubleclick.net', 'https://pagead2.googlesyndication.com', ...$national];
            $img = [...$img, ...$ads];
            $connect = [...$connect, ...$ads, 'https://ad.doubleclick.net'];
        }

        return ['script-src' => $script, 'img-src' => $img, 'connect-src' => $connect, 'frame-src' => $frame];
    }
}
