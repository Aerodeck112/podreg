<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/** Regulă logistică: țară + prefix de cod poștal → costuri cunoscute sau „necesită cotare” (NULL). */
class DeliveryZone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'transport_minor' => 'integer', 'crane_minor' => 'integer', 'assembly_minor' => 'integer', 'vat_rate_bp' => 'integer',
            'crane_required' => 'boolean', 'assembly_required' => 'boolean', 'is_served' => 'boolean', 'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function sku()
    {
        return $this->belongsTo(Sku::class);
    }
}
