<?php

namespace App\Models;

use App\Enums\ConstructionType;
use App\Enums\DeliveryStage;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CatalogItem extends Model
{
    use HasTranslations, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'slug' => 'array',
            'title' => 'array',
            'summary' => 'array',
            'description' => 'array',
            'blocks' => 'array',
            'seo' => 'array',
            'walls' => 'array',
            'insulation' => 'array',
            'joinery' => 'array',
            'finishes' => 'array',
            'destination' => 'array',
            'includes' => 'array',
            'excludes' => 'array',
            'conditions' => 'array',
            'delivery' => 'array',
            'spec_sources' => 'array',
            'published_locales' => 'array',
            'terrace_is_optional' => 'boolean',
            'location_verified' => 'boolean',
            'configurator_enabled' => 'boolean',
            'is_featured' => 'boolean',
            'publish_at' => 'datetime',
            'unpublish_at' => 'datetime',
            'construction_type' => ConstructionType::class,
            'delivery_stage' => DeliveryStage::class,
        ];
    }

    protected array $translatable = ['slug', 'title', 'summary', 'description', 'blocks', 'seo', 'walls', 'insulation', 'joinery', 'finishes', 'destination', 'includes', 'excludes', 'conditions', 'delivery'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function options()
    {
        return $this->hasMany(ItemOption::class)->orderBy('position');
    }

    public function prices()
    {
        return $this->morphMany(Price::class, 'priceable');
    }

    public function media()
    {
        return $this->morphToMany(Media::class, 'mediable')->withPivot(['collection', 'position', 'meta'])->orderBy('mediables.position');
    }

    public function revisions()
    {
        return $this->morphMany(Revision::class, 'revisable')->latest();
    }

    public function faqs()
    {
        return $this->morphMany(Faq::class, 'subject')->orderBy('position');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function mediaIn(string $collection)
    {
        return $this->media->filter(fn ($m) => $m->pivot->collection === $collection)->values();
    }

    /** Duplicate for "Duplică model": never copies SKU, stock, approvals or publication. */
    public function duplicateAsDraft(?int $userId = null): self
    {
        $copy = $this->replicate(['sku', 'source_key', 'status', 'published_locales', 'publish_at', 'unpublish_at', 'is_featured']);
        $copy->code = $this->code.'-copie-'.substr(bin2hex(random_bytes(3)), 0, 5);
        $copy->status = 'draft';
        $copy->published_locales = [];
        $copy->path_ro = null;
        $slug = $this->slug ?? [];
        foreach ($slug as $l => $s) {
            $slug[$l] = $s.'-copie';
        }
        $copy->slug = $slug;
        $copy->created_by = $userId;
        $copy->save();
        foreach ($this->media as $m) {
            $copy->media()->attach($m->id, ['collection' => $m->pivot->collection, 'position' => $m->pivot->position, 'meta' => $m->pivot->meta]);
        }
        foreach ($this->options as $o) {
            $no = $o->replicate();
            $no->catalog_item_id = $copy->id;
            $no->save();
            // option prices are copied as DRAFT (approval is not inherited)
            foreach ($o->prices as $p) {
                $np = $p->replicate(['approved_by', 'approved_at']);
                $np->priceable_id = $no->id;
                $np->approval_status = 'draft';
                $np->is_public = false;
                $np->version = 1;
                $np->save();
            }
        }
        foreach ($this->prices as $p) {
            $np = $p->replicate(['approved_by', 'approved_at']);
            $np->priceable_id = $copy->id;
            $np->approval_status = 'draft';
            $np->is_public = false;
            $np->version = 1;
            $np->save();
        }

        return $copy;
    }
}
