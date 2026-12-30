<?php

namespace App\Models;

use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Price extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'is_from' => 'boolean',
            'is_public' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'approved_at' => 'datetime',
            'amount_minor' => 'integer',
            'vat_rate_bp' => 'integer',
        ];
    }

    public function priceable()
    {
        return $this->morphTo();
    }

    public function money(): ?Money
    {
        return $this->amount_minor === null ? null : Money::of($this->amount_minor, $this->currency);
    }

    /** Usable for automatic calculation at a given date? Returns null when OK, else the blocking reason code. */
    public function blockReason(?CarbonInterface $at = null): ?string
    {
        $at ??= now();

        return match (true) {
            $this->approval_status !== 'approved' => 'not_approved',
            $this->ambiguity !== null && $this->ambiguity !== '' => 'ambiguous',
            $this->amount_minor === null => 'missing',
            $this->valid_from && $this->valid_from->startOfDay()->gt($at) => 'not_yet_valid',
            $this->valid_until && $this->valid_until->endOfDay()->lt($at) => 'expired',
            default => null,
        };
    }
}
