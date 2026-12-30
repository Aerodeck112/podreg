<?php

namespace App\Filament\Resources\Cms\CatalogItems\Pages;

use App\Domain\Cms\MediaLibrary;
use App\Domain\Cms\PriceWorkflow;
use App\Domain\Cms\PublishChecklist;
use App\Domain\Cms\RedirectValidator;
use App\Filament\Forms\MediaField;
use App\Filament\Support\Cms;
use App\Models\CatalogItem;
use App\Models\ItemOption;
use App\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Non-column parts of the model form: media collections, default alt/source, first price, first options, public path. */
trait ManagesItemExtras
{
    /** @var array<string, mixed> */
    protected array $itemExtras = [];

    protected function cmsOptions(): array
    {
        return ['html' => ['description'], 'lists' => ['includes', 'excludes', 'conditions']];
    }

    protected function cmsExtraFill(array $data): array
    {
        $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
        if ($record?->exists) {
            $sets = app(MediaLibrary::class)->collections($record);
            foreach (['hero', 'exterior', 'interior', 'plan', 'video'] as $collection) {
                $data['media_sets'][$collection] = MediaField::state($sets[$collection] ?? []);
            }
            // legacy/imported photos without a specific collection are shown with the exterior ones
            $data['media_sets']['exterior'] = array_merge($data['media_sets']['exterior'], MediaField::state($sets['gallery'] ?? []));
        }

        return $data;
    }

    protected function cmsExtraSave(array $data): array
    {
        $extraKeys = ['media_sets', 'media_alt_default', 'spec_source_default', 'new_price', 'new_options'];
        $this->itemExtras = Cms::canEdit() ? array_intersect_key($data, array_flip($extraKeys)) : [];
        $data = array_diff_key($data, array_flip($extraKeys));
        if (! Cms::canEdit()) {
            return $data;
        }

        // sources: default source for figures without one, date of check, drop empties
        if (array_key_exists('spec_sources', $data) || filled($this->itemExtras['spec_source_default'] ?? null)) {
            $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
            $old = (array) ($record?->spec_sources ?? []);
            $sources = [];
            foreach (array_keys(PublishChecklist::NUMERIC_SPECS) as $field) {
                $source = trim((string) ($data['spec_sources'][$field]['source'] ?? ''));
                if ($source === '' && filled($data[$field] ?? null)) {
                    $source = trim((string) ($this->itemExtras['spec_source_default'] ?? ''));
                }
                if ($source === '') {
                    continue;
                }
                $sources[$field] = [
                    'source' => $source,
                    'checked_at' => ($old[$field]['source'] ?? null) === $source ? ($old[$field]['checked_at'] ?? now()->toDateString()) : now()->toDateString(),
                ];
            }
            $data['spec_sources'] = $sources ?: null;
        }
        if (($data['delivery_stage'] ?? null) !== 'finished_product') {
            unset($data['sku']); // SKU only for finished products
        } elseif (array_key_exists('sku', $data) && blank($data['sku'])) {
            $data['sku'] = null;
        }
        $data['updated_by'] = auth()->id();
        $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
        if (! $record?->exists) {
            $data['code'] = self::uniqueCode((string) ($data['title']['ro'] ?? 'model'));
            $data['created_by'] = auth()->id();
            $data['status'] = 'draft';
            $data['published_locales'] = [];
        }

        return $data;
    }

    protected function cmsAfterPersist(Model $record, bool $created): void
    {
        /** @var CatalogItem $record */
        if (! Cms::canEdit()) {
            return;
        }
        $library = app(MediaLibrary::class);
        $sets = $this->itemExtras['media_sets'] ?? null;
        if (is_array($sets)) {
            foreach (['hero', 'exterior', 'interior', 'plan', 'video'] as $collection) {
                if (array_key_exists($collection, $sets)) {
                    $library->syncCollection($record, $collection, MediaField::ids($sets[$collection]));
                }
            }
            if (array_key_exists('exterior', $sets)) {
                $library->syncCollection($record, 'gallery', []); // merged into "exterior" by the form
            }
            if ($posterId = MediaField::id($sets['video_poster'] ?? null)) {
                foreach (Media::whereIn('id', MediaField::ids($sets['video'] ?? []))->whereNull('poster_media_id')->get() as $video) {
                    $library->setPoster($video, Media::find($posterId));
                }
            }
        }
        if (filled($alt = trim((string) ($this->itemExtras['media_alt_default'] ?? '')))) {
            $n = [];
            foreach ($record->media()->get() as $media) {
                if (! str_starts_with((string) $media->mime, 'image/') || filled($media->t('alt', 'ro', false))) {
                    continue;
                }
                $collection = $media->pivot->collection;
                $n[$collection] = ($n[$collection] ?? 0) + 1;
                $label = ['hero' => 'imagine principală', 'exterior' => 'exterior', 'interior' => 'interior', 'plan' => 'plan'][$collection] ?? 'fotografie';
                $media->setT('alt', 'ro', $collection === 'hero' ? $alt : "{$alt} — {$label}, fotografia {$n[$collection]}")->save();
            }
        }

        if ($created) {
            $price = $this->itemExtras['new_price'] ?? [];
            if (filled($price['amount'] ?? null) && in_array($record->price_display, ['public', 'email_only'], true)) {
                app(PriceWorkflow::class)->draft($record, $price + ['is_public' => $record->price_display === 'public'], Cms::user());
            }
            foreach (array_values((array) ($this->itemExtras['new_options'] ?? [])) as $i => $option) {
                if (blank($option['title'] ?? null)) {
                    continue;
                }
                $structural = (bool) ($option['is_structural'] ?? false);
                $code = Str::slug((string) $option['title']) ?: 'optiune';
                while (ItemOption::where('catalog_item_id', $record->id)->where('code', $code)->exists()) {
                    $code .= '-'.($i + 2);
                }
                ItemOption::create([
                    'catalog_item_id' => $record->id, 'code' => Str::limit($code, 80, ''), 'title' => ['ro' => strip_tags((string) $option['title'])],
                    'kind' => $structural ? 'quote_required' : ($option['kind'] ?? 'optional'), 'is_structural' => $structural, 'position' => $i + 1,
                ]);
            }
        }

        $this->syncPublicPath($record);
        $this->itemExtras = [];
    }

    /** path_ro = "<slug categorie>/<slug model>"; imported legacy URLs are never changed; a changed public URL leaves a 301. */
    protected function syncPublicPath(CatalogItem $record): void
    {
        $slug = $record->t('slug', 'ro', false);
        if (blank($slug) || filled($record->source_key)) {
            return;
        }
        $categorySlug = $record->category?->t('slug', 'ro', false);
        $expected = trim(($categorySlug ? $categorySlug.'/' : '').$slug, '/');
        if ($record->path_ro === $expected) {
            return;
        }
        $old = $record->path_ro;
        $record->forceFill(['path_ro' => $expected])->saveQuietly();
        if (filled($old) && $record->status === 'published') {
            try {
                app(RedirectValidator::class)->save(['from_path' => '/'.$old.'/', 'to_path' => '/'.$expected.'/', 'status' => 301, 'note' => 'Automat: adresa modelului a fost schimbată']);
            } catch (\Throwable) {
                // a redirect for the old address already exists
            }
        }
    }

    public static function uniqueCode(string $base): string
    {
        $base = Str::limit(Str::slug($base) ?: 'model', 70, '');
        $code = $base;
        $i = 2;
        while (CatalogItem::withTrashed()->where('code', $code)->exists()) {
            $code = $base.'-'.$i++;
        }

        return $code;
    }
}
