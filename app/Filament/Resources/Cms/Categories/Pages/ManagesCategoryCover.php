<?php

namespace App\Filament\Resources\Cms\Categories\Pages;

use App\Domain\Cms\MediaLibrary;
use App\Filament\Forms\MediaField;
use App\Filament\Support\Cms;
use App\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait ManagesCategoryCover
{
    protected ?array $coverState = null;

    protected function cmsExtraFill(array $data): array
    {
        $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
        if ($record?->exists) {
            $data['cover'] = MediaField::state(app(MediaLibrary::class)->collections($record)['hero'] ?? []);
        }

        return $data;
    }

    protected function cmsExtraSave(array $data): array
    {
        $this->coverState = (Cms::canEdit() && array_key_exists('cover', $data)) ? MediaField::ids($data['cover']) : null;
        unset($data['cover']);
        $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
        if (! $record?->exists && Cms::canEdit()) {
            $base = Str::limit(Str::slug((string) ($data['title']['ro'] ?? 'categorie')) ?: 'categorie', 50, '');
            $code = $base;
            $i = 2;
            while (Category::where('code', $code)->exists()) {
                $code = $base.'-'.$i++;
            }
            $data += ['code' => $code, 'status' => 'draft', 'published_locales' => [], 'position' => ((int) Category::max('position')) + 1];
        }

        return $data;
    }

    protected function cmsAfterPersist(Model $record, bool $created): void
    {
        if ($this->coverState !== null) {
            app(MediaLibrary::class)->syncCollection($record, 'hero', $this->coverState);
            $this->coverState = null;
        }
    }
}
