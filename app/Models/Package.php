<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'summary' => 'array',
            'includes' => 'array',
            'excludes' => 'array',
            'conditions' => 'array',
        ];
    }

    protected array $translatable = ['title', 'summary', 'includes', 'excludes', 'conditions'];
}
