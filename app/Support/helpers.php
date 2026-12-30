<?php

use App\Support\Money;
use App\Support\Settings;

if (! function_exists('lroute')) {
    /** Localized route URL: lroute('catalog.show', [...]) → route("{locale}.catalog.show"). */
    function lroute(string $name, array $params = [], ?string $locale = null, bool $absolute = true): string
    {
        $locale ??= app()->getLocale();

        return route($locale.'.'.$name, $params, $absolute);
    }
}

if (! function_exists('lpath')) {
    /** Prefix a public path with the locale segment: lpath('contact/') → "/en/contact/" (ro has no prefix). */
    function lpath(string $path = '', ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $prefix = config("podreg.locales.{$locale}.prefix", '');

        return '/'.ltrim(($prefix ? $prefix.'/' : '').ltrim($path, '/'), '/');
    }
}

if (! function_exists('money')) {
    function money(?int $minor, ?string $currency, ?string $locale = null): string
    {
        return $minor === null || ! $currency ? '—' : Money::of($minor, $currency)->format($locale ?? app()->getLocale());
    }
}

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}
