<?php

namespace App\Models\Shop;

use App\Models\CatalogItem;
use App\Models\Price;
use Illuminate\Database\Eloquent\Model;

/**
 * Produs finit cu stoc. Tiny House 22 m² este SKU nou: nu moștenește nimic de la „Tiny House 23”.
 * Prețul stă în `prices` (priceable = Sku), cu aprobare, valabilitate și TVA explicit.
 */
class Sku extends Model
{
    public const TINY22 = 'tiny-house-22';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_locales' => 'array',
            'content' => 'array',
            'info_campaign_enabled' => 'boolean',
            'allow_full_payment' => 'boolean',
            'conditional_reservation_enabled' => 'boolean',
            'proforma_enabled' => 'boolean',
            'stock_qty' => 'integer',
            'deposit_fixed_minor' => 'integer',
            'deposit_percent_bp' => 'integer',
            'reservation_hours' => 'integer',
            'activated_at' => 'datetime',
        ];
    }

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function prices()
    {
        return $this->morphMany(Price::class, 'priceable');
    }

    public function checklist()
    {
        return $this->hasMany(SkuChecklistItem::class)->orderBy('position');
    }

    public function zones()
    {
        return $this->hasMany(DeliveryZone::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /** Text din fișa de prezentare; NULL dacă nu e completat (nu există fallback inventat). */
    public function c(string $key, ?string $locale = null): mixed
    {
        $locale ??= app()->getLocale();
        $v = $this->content[$locale][$key] ?? null;
        if (is_array($v)) {
            $v = array_values(array_filter($v, fn ($x) => $x !== null && $x !== ''));
        }

        return $v === '' || $v === [] ? null : $v;
    }

    public function isPublishedIn(?string $locale = null): bool
    {
        return in_array($locale ?? app()->getLocale(), $this->published_locales ?? [], true);
    }

    public static function tiny22(): ?self
    {
        return static::where('code', self::TINY22)->first();
    }
}
