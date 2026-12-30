<?php

namespace App\Domain\Offers;

use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

/** Supplier identity printed on documents. Comes from settings (page „Setări CRM”); nothing is invented. */
final class CompanyProfile
{
    public const KEYS = ['name', 'legal_name', 'tax_id', 'reg_no', 'address', 'email', 'phone', 'website', 'logo_text', 'logo_path'];

    /** Keys shared with the site's „Date firmă și subsol" page (one source of truth); the legacy key is read as a fallback. */
    public const SHARED = ['tax_id' => 'company.cui', 'reg_no' => 'company.reg_com'];

    /** @return array<string,?string> */
    public static function get(): array
    {
        $str = fn (string $key) => is_scalar($v = Settings::get($key)) && trim((string) $v) !== '' ? trim((string) $v) : null;
        $out = [];
        foreach (self::KEYS as $k) {
            $out[$k] = (isset(self::SHARED[$k]) ? $str(self::SHARED[$k]) : null) ?? $str('company.'.$k);
        }
        $out['name'] ??= 'PODREG';
        $out['logo_text'] ??= $out['name'];
        $out['phone'] ??= config('podreg.company.phone_display');
        // document address: explicit override, else composed from the site's address fields, else the configured locality
        $out['address'] ??= implode(', ', array_filter([$str('company.street'), trim(($str('company.postal_code') ?? '').' '.($str('company.locality') ?? '')), $str('company.county')])) ?: null;
        $out['address'] ??= trim(config('podreg.company.locality').', '.config('podreg.company.county'), ', ') ?: null;

        return $out;
    }

    /** Logo as a data URI (PNG/JPG on the public disk), so dompdf needs no filesystem/remote access. */
    public static function logoDataUri(?string $path): ?string
    {
        if (! $path || ! preg_match('/\.(png|jpe?g)$/i', $path) || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
    }
}
