<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contract extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['variables' => 'array', 'warnings' => 'array', 'signed_at' => 'datetime', 'total_minor' => 'integer', 'advance_minor' => 'integer', 'study_fee_deducted_minor' => 'integer'];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function offer()
    {
        return $this->belongsTo(Offer::class);
    }

    public function template()
    {
        return $this->belongsTo(ContractTemplate::class, 'contract_template_id');
    }

    /** Avans rămas de plată după deducerea (unică) a taxei de studiu. */
    public function advanceBalanceMinor(): ?int
    {
        return $this->advance_minor === null ? null : max(0, $this->advance_minor - $this->study_fee_deducted_minor);
    }
}
