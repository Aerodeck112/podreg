<?php

namespace App\Models\Shop;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

class DeliveryCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reasons' => 'array', 'transport_minor' => 'integer', 'crane_minor' => 'integer', 'assembly_minor' => 'integer',
            'quoted_at' => 'datetime', 'quote_valid_until' => 'date',
        ];
    }

    public function sku()
    {
        return $this->belongsTo(Sku::class);
    }

    public function zone()
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function cart()
    {
        return $this->belongsTo(Cart::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    /** Costurile sunt utilizabile la checkout: rezultat „known” și, dacă e cotație manuală, încă valabilă. */
    public function isUsable(): bool
    {
        return $this->result === 'known' && (! $this->quote_valid_until || $this->quote_valid_until->endOfDay()->isFuture());
    }
}
