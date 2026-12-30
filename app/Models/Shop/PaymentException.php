<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class PaymentException extends Model
{
    public const KINDS = ['late_payment' => 'Plată după expirarea rezervării', 'overpayment' => 'Sumă peste total', 'other' => 'Altă situație'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
