<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\MediaLibrary;
use App\Domain\Cms\PriceWorkflow;
use App\Filament\Resources\Cms\CatalogItems\Pages\ListCatalogItems;
use App\Models\CatalogItem;
use App\Models\ItemOption;
use Livewire\Livewire;

class DuplicateModelTest extends CmsTestCase
{
    public function test_duplicate_copies_content_but_never_sku_publication_or_approvals(): void
    {
        $source = $this->item([
            'sku' => 'TH-22-001', 'delivery_stage' => 'finished_product', 'status' => 'published', 'published_locales' => ['ro', 'en'],
            'title' => ['ro' => 'Tiny House', 'en' => 'Tiny House EN'], 'slug' => ['ro' => 'tiny-house', 'en' => 'tiny-house-en'],
            'path_ro' => 'casute-de-lemn/tiny-house', 'is_featured' => true, 'price_display' => 'public', 'configurator_enabled' => true,
            'area_built_m2' => '22.00', 'source_key' => 'wp:/tiny-house/', 'publish_at' => now()->subDay(),
        ]);
        $workflow = app(PriceWorkflow::class);
        $price = $workflow->draft($source, ['amount' => '11700', 'currency' => 'EUR', 'vat_mode' => 'excluded', 'is_public' => true, 'source' => 'test'], $this->editor);
        $workflow->approve($price, $this->admin);
        $option = ItemOption::create(['catalog_item_id' => $source->id, 'code' => 'terasa', 'title' => ['ro' => 'Terasă'], 'kind' => 'optional']);
        $workflow->approve($workflow->draft($option, ['amount' => '900', 'currency' => 'EUR', 'vat_mode' => 'excluded', 'is_public' => true, 'source' => 'test'], $this->editor), $this->admin);
        $media = app(MediaLibrary::class)->store($this->image('a.jpg', 600, 400));
        app(MediaLibrary::class)->attach($source, $media, 'exterior');

        $this->actingAs($this->editor);
        Livewire::test(ListCatalogItems::class)->callTableAction('duplicate', $source);

        $copy = CatalogItem::where('id', '!=', $source->id)->latest('id')->firstOrFail();
        $this->assertNull($copy->sku, 'SKU is never copied');
        $this->assertNull($copy->source_key);
        $this->assertSame('draft', $copy->status);
        $this->assertSame([], $copy->published_locales);
        $this->assertNull($copy->publish_at);
        $this->assertFalse($copy->is_featured);
        $this->assertFalse($copy->configurator_enabled);
        $this->assertNull($copy->path_ro);
        $this->assertNotSame($source->code, $copy->code);
        $this->assertSame('Tiny House (copie)', $copy->title['ro']);
        $this->assertSame('tiny-house-copie', $copy->slug['ro']);
        $this->assertEqualsWithDelta(22.0, (float) $copy->area_built_m2, 0.001);
        $this->assertFalse(CatalogItem::publishedIn('ro')->whereKey($copy->id)->exists());

        // prices arrive as drafts: no approval, not public
        $this->assertCount(1, $copy->prices);
        $copied = $copy->prices->first();
        $this->assertSame('draft', $copied->approval_status);
        $this->assertNull($copied->approved_by);
        $this->assertNull($copied->approved_at);
        $this->assertFalse($copied->is_public);
        $this->assertSame(1170000, $copied->amount_minor);
        $this->assertSame('not_approved', $copied->blockReason());
        $optionPrice = $copy->options->first()->prices->first();
        $this->assertSame('draft', $optionPrice->approval_status);
        $this->assertNull($optionPrice->approved_by);

        // media and options are reused / copied
        $this->assertSame([$media->id], $copy->media()->pluck('media.id')->all());
        $this->assertSame('Terasă', $copy->options->first()->title['ro']);

        // the original is untouched
        $source->refresh();
        $this->assertSame('TH-22-001', $source->sku);
        $this->assertSame('published', $source->status);
        $this->assertSame('approved', $price->fresh()->approval_status);
    }

    public function test_translator_cannot_duplicate(): void
    {
        $source = $this->item();
        $this->actingAs($this->translator);
        Livewire::test(ListCatalogItems::class)->assertTableActionHidden('duplicate', $source);
        $this->assertSame(1, CatalogItem::count());
    }
}
