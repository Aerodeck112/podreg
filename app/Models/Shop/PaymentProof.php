<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/** Dovadă încărcată de client (fișier privat). Nu modifică niciodată suma încasată. */
class PaymentProof extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'file_size' => 'integer'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
