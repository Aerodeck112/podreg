<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/** Jurnal server-side de evenimente de măsurare. Fără date personale. */
class ShopEvent extends Model
{
    public $timestamps = false;

    protected $table = 'shop_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'is_revenue' => 'boolean', 'created_at' => 'datetime', 'value_minor' => 'integer'];
    }
}
