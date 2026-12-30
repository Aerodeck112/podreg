<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'slug' => 'array',
            'title' => 'array',
            'summary' => 'array',
            'blocks' => 'array',
            'seo' => 'array',
            'published_locales' => 'array',
        ];
    }

    protected array $translatable = ['slug', 'title', 'summary', 'blocks', 'seo'];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function items()
    {
        return $this->hasMany(CatalogItem::class)->orderBy('position');
    }

    public function media()
    {
        return $this->morphToMany(Media::class, 'mediable')->withPivot(['collection', 'position', 'meta'])->orderBy('mediables.position');
    }
}
