<?php

namespace App\Models\Shop;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class OrderInstallment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'paid_minor' => 'integer', 'due_at' => 'datetime', 'position' => 'integer'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    public function label(): string
    {
        return __(['deposit' => 'Avans', 'balance' => 'Rest de plată', 'full' => 'Plată integrală'][$this->kind] ?? $this->kind);
    }
}
