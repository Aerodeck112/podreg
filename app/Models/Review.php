<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'reviewed_on' => 'date',
            'is_approved' => 'boolean',
        ];
    }

    protected array $translatable = ['body'];

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }
}
