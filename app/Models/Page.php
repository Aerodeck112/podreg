<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Page extends Model
{
    use HasTranslations, SoftDeletes;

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
            'publish_at' => 'datetime',
        ];
    }

    protected array $translatable = ['slug', 'title', 'summary', 'blocks', 'seo'];

    public function revisions()
    {
        return $this->morphMany(Revision::class, 'revisable')->latest();
    }

    public function media()
    {
        return $this->morphToMany(Media::class, 'mediable')->withPivot(['collection', 'position', 'meta'])->orderBy('mediables.position');
    }
}
