<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    use HasTranslations;

    protected $table = 'media';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'alt' => 'array',
            'caption' => 'array',
            'variants' => 'array',
            'subtitles' => 'array',
            'is_authentic' => 'boolean',
            'focal_x' => 'float',
            'focal_y' => 'float',
        ];
    }

    protected array $translatable = ['alt', 'caption'];

    public function poster()
    {
        return $this->belongsTo(self::class, 'poster_media_id');
    }

    public function url(?int $width = null, bool $webp = false): string
    {
        $path = $this->path;
        if ($width && is_array($this->variants)) {
            $key = ($webp ? 'webp_' : '').$width;
            $path = $this->variants[$key] ?? $path;
        }

        return Storage::disk($this->disk)->url($path);
    }

    /** srcset string from generated variants ("webp_" prefixed keys for webp). */
    public function srcset(bool $webp = false): string
    {
        $out = [];
        foreach ($this->variants ?? [] as $key => $path) {
            $isWebp = str_starts_with((string) $key, 'webp_');
            if ($isWebp !== $webp) {
                continue;
            }
            $w = (int) str_replace('webp_', '', (string) $key);
            $out[$w] = Storage::disk($this->disk)->url($path).' '.$w.'w';
        }
        ksort($out);

        return implode(', ', $out);
    }
}
