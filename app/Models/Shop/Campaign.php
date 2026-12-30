<?php

namespace App\Models\Shop;

use App\Models\Media;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    public const TINY22 = 'tiny22';

    protected $table = 'shop_campaigns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'locales' => 'array', 'pages' => 'array', 'sources' => 'array', 'texts' => 'array',
            'show_home_card' => 'boolean', 'show_mobile_cta' => 'boolean', 'show_popup' => 'boolean', 'ab_test_enabled' => 'boolean',
        ];
    }

    public function sku()
    {
        return $this->belongsTo(Sku::class);
    }

    public function media()
    {
        return $this->belongsTo(Media::class);
    }

    public function inWindow(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->is_enabled && (! $this->starts_at || $this->starts_at->lte($at)) && (! $this->ends_at || $this->ends_at->gte($at));
    }

    public function text(string $key, ?string $locale = null): ?string
    {
        $v = $this->texts[$locale ?? app()->getLocale()][$key] ?? null;

        return $v === '' ? null : $v;
    }
}
