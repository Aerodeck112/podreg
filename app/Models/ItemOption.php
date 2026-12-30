<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class ItemOption extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'description' => 'array',
            'incompatible_with' => 'array',
            'is_structural' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected array $translatable = ['title', 'description'];

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function prices()
    {
        return $this->morphMany(Price::class, 'priceable');
    }
}
