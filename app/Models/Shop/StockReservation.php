<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class StockReservation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'released_at' => 'datetime', 'qty' => 'integer'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function sku()
    {
        return $this->belongsTo(Sku::class);
    }
}
