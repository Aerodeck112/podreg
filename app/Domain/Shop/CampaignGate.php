<?php

namespace App\Domain\Shop;

use App\Models\Shop\Campaign;
use App\Models\Shop\Sku;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Decide server-side dacă suprafețele campaniei (pop-up / card / CTA mobil) se randează pe pagina curentă.
 * Nu se randează NICIODATĂ pe rutele magazinului (produs, coș, checkout, comandă) și nici în admin.
 * Restul condițiilor (interacțiune, 30% scroll, 7 zile, formular activ, chat, dispozitiv) sunt în JS.
 */
class CampaignGate
{
    /** Paginile altor case mici: campania nu apare acolo, ca produsele să nu fie confundate (SKU separat). */
    public const EXCLUDED_PATHS = ['tiny-house-23', 'tiny-house-23/*', 'tiny-house-caransebes', 'tiny-house-caransebes/*'];

    public function __construct(private SkuReadiness $readiness, private SkuPricing $pricing, private LaunchOffer $launch) {}

    public function campaign(): ?Campaign
    {
        return Campaign::where('code', Campaign::TINY22)->with('sku.item', 'media')->first();
    }

    /** Campania e activă acum (interval + SKU prezentabil) în limba dată? */
    public function isLive(?string $locale = null): bool
    {
        $c = $this->campaign();
        if (! $c || ! $c->inWindow() || ! $c->sku) {
            return false;
        }
        $locale ??= app()->getLocale();
        if (($c->locales ?? []) !== [] && ! in_array($locale, $c->locales, true)) {
            return false;
        }

        // campania unei oferte de lansare se oprește singură când locurile s-au terminat (textul ei n-ar mai fi adevărat)
        if (! $this->launch->available($c->sku)) {
            return false;
        }

        return $this->readiness->mode($c->sku, $locale) !== 'off';
    }

    /** Menține setarea citită de homepage (`tiny22.campaign_active`). Se apelează la salvare și din scheduler. */
    public function sync(): bool
    {
        $live = $this->isLive(config('podreg.default_locale', 'ro'));
        if ((bool) Settings::get('tiny22.campaign_active', false) !== $live) {
            Settings::set('tiny22.campaign_active', $live, 'shop');
        }
        foreach (['tiny22.campaign_url', 'tiny22.url'] as $key) { // `tiny22.url` este citit de prima pagină
            if (Settings::get($key) !== '/tiny-house-22/') {
                Settings::set($key, '/tiny-house-22/', 'shop');
            }
        }

        return $live;
    }

    /** Datele pentru `shop.partials.campaign`, sau NULL dacă nu trebuie randat nimic. */
    public function surface(Request $request): ?array
    {
        $route = (string) $request->route()?->getName();
        if (Str::contains($route, '.shop.') || Str::startsWith($route, ['shop.', 'filament.']) || $request->is('admin', 'admin/*', 'livewire/*')) {
            return null;
        }
        $locale = app()->getLocale();
        if (! $this->isLive($locale)) {
            return null;
        }
        $c = $this->campaign();
        if (! $c->show_popup && ! $c->show_mobile_cta && ! $c->ab_test_enabled) {
            return null;
        }
        $path = trim($request->path(), '/');
        $prefix = config("podreg.locales.{$locale}.prefix", '');
        if ($prefix !== '' && Str::startsWith($path, $prefix)) {
            $path = trim(Str::after($path, $prefix), '/');
        }
        if (Str::is(self::EXCLUDED_PATHS, $path)) {
            return null;
        }
        $pages = array_values(array_filter($c->pages ?? []));
        if ($pages !== []) {
            $match = false;
            foreach ($pages as $p) {
                $p = trim($p, '/');
                if (($p === '' && $path === '') || ($p !== '' && Str::is($p, $path))) {
                    $match = true;
                }
            }
            if (! $match) {
                return null;
            }
        }

        return $this->card($c, $locale) + [
            'show_popup' => $c->show_popup, 'show_mobile_cta' => $c->show_mobile_cta, 'ab' => $c->ab_test_enabled,
            'sources' => array_values(array_filter($c->sources ?? [])), 'device' => $c->device ?: 'all',
        ];
    }

    /** Conținutul cardului (și pentru homepage): doar date aprobate; prețul numai dacă e publicabil. */
    public function card(?Campaign $c = null, ?string $locale = null): array
    {
        $c ??= $this->campaign();
        $locale ??= app()->getLocale();
        $sku = $c->sku;
        $media = $c->media ?: $sku->item?->mediaIn('hero')->first();

        return [
            'title' => $c->text('title', $locale) ?: __('Ai terenul? Vezi cum ajunge casa de 22 m² la tine.'),
            'delivery_separate' => $sku->deliverySeparate(),
            'launch' => $this->launch->publicState($sku),
            'benefit' => $c->text('benefit', $locale), // beneficiu verificat, introdus de admin; fără text implicit
            'cta' => __('Vezi casa de 22 m²'),
            'url' => lpath('tiny-house-22/', $locale),
            'image' => $media?->url(480), 'image_alt' => $media?->t('alt', $locale),
            'image_w' => $media?->width, 'image_h' => $media?->height,
            'image_pos' => $media?->focal_y !== null ? round(($media->focal_x ?? 0.5) * 100).'% '.round($media->focal_y * 100).'%' : null,
            'price' => $this->publicPrice($sku),
        ];
    }

    /** Suma pentru afișare publică: „14.000 €” în loc de „14.000 EUR”. */
    public static function display(Money $m, ?string $locale = null): string
    {
        $s = $m->format($locale ?? app()->getLocale());

        return $m->currency === 'EUR' ? preg_replace('/\\s?EUR$/u', "\u{00A0}€", $s) : $s;
    }

    /** Prețul afișabil public: aprobat, valabil, marcat public, cu TVA explicit. Altfel NULL. @return array{amount:string,vat:string,from:bool}|null */
    public function publicPrice(Sku $sku): ?array
    {
        $p = $this->pricing->confirmedPrice($sku);
        if (! $p || ! $p->is_public || $p->vat_mode === 'unknown') {
            return null;
        }

        return ['amount' => self::display($p->money()), 'vat' => $p->vat_mode === 'included' ? __('TVA inclus') : __('+ TVA'), 'from' => (bool) $p->is_from,
            'vat_mode' => $p->vat_mode,
            'minor' => $p->amount_minor, 'currency' => $p->currency, 'valid_until' => $p->valid_until?->toDateString()];
    }
}
