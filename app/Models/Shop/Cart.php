<?php

namespace App\Models\Shop;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

/** Coș anonim: fără date personale. Un coș abandonat NU este lead. */
class Cart extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['utm' => 'array', 'resume_expires_at' => 'datetime', 'last_activity_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(CartItem::class);
    }

    public function deliveryCheck()
    {
        return $this->belongsTo(DeliveryCheck::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }
}
