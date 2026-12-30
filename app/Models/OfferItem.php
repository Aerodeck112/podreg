<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfferItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_optional' => 'boolean',
            'is_selected' => 'boolean',
            'unit_price_minor' => 'integer',
            'line_total_minor' => 'integer',
            'cost_minor' => 'integer',
        ];
    }

    protected $hidden = ['cost_minor'];

    public function offer()
    {
        return $this->belongsTo(Offer::class);
    }
}
