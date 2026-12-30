<?php

namespace App\Models\Shop;

use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/** Registru de încasări: fiecare rând corespunde unei tranzacții din extras (referință bancară unică). */
class Payment extends Model
{
    public const TYPES = ['payment' => 'Încasare', 'refund' => 'Restituire', 'reversal' => 'Storno'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'booked_on' => 'date'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function reverses()
    {
        return $this->belongsTo(self::class, 'reverses_payment_id');
    }

    public function reversal()
    {
        return $this->hasOne(self::class, 'reverses_payment_id');
    }

    public function money(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    public function signedMinor(): int
    {
        return $this->type === 'payment' ? $this->amount_minor : -$this->amount_minor;
    }
}
