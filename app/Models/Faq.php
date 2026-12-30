<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'question' => 'array',
            'answer' => 'array',
            'is_active' => 'boolean',
            'approved_for_ai' => 'boolean',
        ];
    }

    protected array $translatable = ['question', 'answer'];

    public function subject()
    {
        return $this->morphTo();
    }
}
