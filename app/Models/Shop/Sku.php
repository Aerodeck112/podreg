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

    /** Soluții de amplasare pe care clientul le poate indica la comandă (fără preț: se stabilesc împreună). */
    public const PLACEMENTS = [
        'chassis' => 'Șasiu mobil',
        'piles' => 'Piloni',
        'foundation' => 'Fundație',
        'undecided' => 'Nu știu încă — stabilim împreună',
    ];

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
            'launch_limit' => 'integer',
            'launch_offline_contracts' => 'integer',
            'launch_show_remaining' => 'boolean', 'reservation_no_expiry' => 'boolean',
            'backorder_enabled' => 'boolean',
            'lead_time_days' => 'integer',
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

    /** Transportul se calculează separat (nu intră în totalul comenzii)? */
    /** Rezervarea nu expiră automat (ales explicit în fișă); se eliberează numai manual. */
    public function reservationOpenEnded(): bool
    {
        return (bool) $this->reservation_no_expiry;
    }

    public function deliverySeparate(): bool
    {
        return $this->delivery_mode === 'separate';
    }

    /** Se poate comanda „la comandă” (fără stoc), cu termen de execuție definit? */
    public function madeToOrderAvailable(): bool
    {
        return $this->backorder_enabled && (int) $this->lead_time_days > 0;
    }

    /** De unde s-ar onora acum o comandă: stock | made_to_order | NULL (indisponibil). */
    public function supplyFor(int $qty = 1): ?string
    {
        if ($this->stock_qty !== null && $this->stock_qty >= max(1, $qty)) {
            return 'stock';
        }

        return $this->madeToOrderAvailable() ? 'made_to_order' : null;
    }

    /** Eticheta publică a disponibilității, calculată din stoc și din termenul de execuție; NULL dacă nu e configurată. */
    public function availabilityLabel(): ?string
    {
        return match ($this->supplyFor(1)) {
            'stock' => __('În stoc'),
            'made_to_order' => __('La comandă — termen de execuție :days', ['days' => self::daysLabel((int) $this->lead_time_days)]),
            default => null,
        };
    }

    /** „1 zi”, „5 zile”, „25 de zile” (regula românească pentru numerale ≥ 20). */
    public static function daysLabel(int $n): string
    {
        if ($n === 1) {
            return __('1 zi');
        }
        $r = $n % 100;

        return $r > 0 && $r < 20 ? __(':n zile', ['n' => $n]) : __(':n de zile', ['n' => $n]);
    }

    public static function tiny22(): ?self
    {
        return static::where('code', self::TINY22)->first();
    }
}
