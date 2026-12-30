<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'label' => 'array',
            'url' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected array $translatable = ['label', 'url'];

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function linkable()
    {
        return $this->morphTo();
    }
}
