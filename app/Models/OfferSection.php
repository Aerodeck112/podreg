<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfferSection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
        ];
    }

    public function offer()
    {
        return $this->belongsTo(Offer::class);
    }
}
