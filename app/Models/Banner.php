<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

/** Site banner managed from the CMS. Visible in a locale only when active, in window and listed in published_locales. */
class Banner extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected array $translatable = ['title', 'text', 'link_label', 'link_url'];

    protected function casts(): array
    {
        return [
            'title' => 'array', 'text' => 'array', 'link_label' => 'array', 'link_url' => 'array',
            'published_locales' => 'array', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    public function media()
    {
        return $this->belongsTo(Media::class);
    }

    /** Banners to show now for a placement and locale. */
    public function scopeVisible($query, string $placement, ?string $locale = null)
    {
        $locale ??= app()->getLocale();

        return $query->where('placement', $placement)->where('is_active', true)
            ->whereJsonContains('published_locales', $locale)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('position');
    }
}
