<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyFeeCredit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'paid_verified_at' => 'datetime', 'applied_at' => 'datetime', 'amount_minor' => 'integer', 'applied_minor' => 'integer', 'journal' => 'array'];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function offer()
    {
        return $this->belongsTo(Offer::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class, 'applied_contract_id');
    }
}
