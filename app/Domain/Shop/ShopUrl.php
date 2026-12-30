<?php

namespace App\Domain\Shop;

/** URL-uri publice ale magazinului, cu bara finală canonică (url() din Laravel o taie). */
final class ShopUrl
{
    public static function abs(string $path, ?string $locale = null): string
    {
        return rtrim((string) config('app.url'), '/').lpath($path, $locale);
    }

    public static function product(?string $locale = null): string
    {
        return self::abs('tiny-house-22/', $locale);
    }
}
