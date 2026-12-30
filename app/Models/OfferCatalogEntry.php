<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfferCatalogEntry extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['cost_minor'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'unit_price_minor' => 'integer', 'cost_minor' => 'integer'];
    }
}
