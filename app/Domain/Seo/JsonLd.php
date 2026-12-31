<?php

namespace App\Domain\Seo;

use App\Models\CatalogItem;
use App\Models\Media;
use App\Support\Money;

/** Structured data kept in sync with what the visitor sees. No invented address, ratings or prices. */
final class JsonLd
{
    public static function organization(): array
    {
        $c = config('podreg.company');
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => setting('company.street'),
            'postalCode' => setting('company.postal_code'),
            'addressLocality' => $c['locality'] ?? null,
            'addressRegion' => $c['county'] ?? null,
            'addressCountry' => $c['country'] ?? null,
        ]);
        $node = array_filter([
            '@context' => 'https://schema.org',
            '@type' => ['Organization', 'LocalBusiness'],
            '@id' => Urls::base().'/#organization',
            'name' => setting('company.name', 'PODREG'),
            'legalName' => setting('company.legal_name'),
            'url' => Urls::base().'/',
            'logo' => Urls::base().'/img/site/logo-192.png',
            'image' => Urls::base().'/img/site/logo-192.png',
            'telephone' => $c['phone'] ?? null,
            'email' => setting('company.email'),
            'foundingDate' => setting('company.founding_year'),
            'address' => count($address) > 1 ? $address : null,
            'hasMap' => setting('company.map_url'),
            'sameAs' => array_values(array_filter((array) setting('company.social_urls', []))) ?: null,
        ]);

        return $node;
    }

    /** @param array<int,array{0:string,1:?string}> $crumbs */
    public static function breadcrumbs(array $crumbs, ?string $currentUrl = null): array
    {
        $items = [];
        foreach (array_values($crumbs) as $i => [$label, $url]) {
            $url = $url ?: $currentUrl;
            $items[] = array_filter([
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $label,
                'item' => $url ? (str_starts_with($url, 'http') ? $url : Urls::base().$url) : null,
            ]);
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * Product + Offer ONLY for an approved, valid, public base price (standard configuration, nothing "to be quoted").
     *
     * @param  array<string,mixed>  $quote  QuoteResult::toPublicArray() of the standard configuration
     */
    public static function product(CatalogItem $item, array $quote, string $url, ?string $image, ?string $locale = null): ?array
    {
        if (($quote['visibility'] ?? null) !== 'public' || ($quote['blocked_reason'] ?? null) !== null
            || empty($quote['known_minor']) || empty($quote['currency']) || ($quote['requires_offer'] ?? false)) {
            return null;
        }
        $price = Money::of((int) $quote['known_minor'], $quote['currency'])->decimal();
        $vatIncluded = match ($quote['vat_mode'] ?? 'unknown') {
            'included' => true, 'excluded' => false, default => null
        };
        $spec = array_filter([
            '@type' => 'UnitPriceSpecification',
            'priceCurrency' => $quote['currency'],
            ($quote['is_from'] ?? false) ? 'minPrice' : 'price' => $price,
            'valueAddedTaxIncluded' => $vatIncluded,
        ], fn ($v) => $v !== null);
        $offer = array_filter([
            '@type' => ($quote['is_from'] ?? false) ? 'AggregateOffer' : 'Offer',
            'url' => $url,
            'priceCurrency' => $quote['currency'],
            ($quote['is_from'] ?? false) ? 'lowPrice' : 'price' => $price,
            'priceValidUntil' => $quote['valid_until'] ?? null,
            'priceSpecification' => $spec,
            'seller' => ['@id' => Urls::base().'/#organization'],
        ]);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $item->t('title', $locale),
            'description' => Meta::clip($item->t('summary', $locale), 300),
            'image' => $image,
            'sku' => $item->sku,
            'category' => $item->construction_type?->label(),
            'brand' => ['@type' => 'Brand', 'name' => 'PODREG'],
            'offers' => $offer,
        ]);
    }

    public static function video(Media $m, string $name, ?string $description = null): ?array
    {
        if ($m->kind !== 'video' || ! $m->poster) {
            return null; // thumbnail is mandatory for an eligible VideoObject
        }

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => $name,
            'description' => $description ?: $name,
            'thumbnailUrl' => $m->poster->url(),
            'contentUrl' => $m->url(),
            'uploadDate' => $m->created_at?->toIso8601String(),
        ]);
    }
}
