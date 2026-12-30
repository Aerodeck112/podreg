<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class TermsVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $t) {
            $t->body_sha256 = hash('sha256', (string) $t->body);
        });
    }

    /** Versiunea aprobată curentă pentru un cod și o limbă (fără fallback pe altă limbă: termenii trebuie aprobați pe limbă). */
    public static function current(string $code = 'shop_terms', ?string $locale = null): ?self
    {
        return static::where('code', $code)->where('locale', $locale ?? app()->getLocale())
            ->where('status', 'approved')->orderByDesc('version')->first();
    }
}
