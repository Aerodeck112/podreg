<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'snapshot' => 'array',
            'public_snapshot' => 'array',
            'requires_offer' => 'boolean',
            'total_minor' => 'integer',
        ];
    }

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function lead()
    {
        return $this->hasOne(Lead::class);
    }
}
