<?php

namespace Tests\Feature\Shop;

use App\Domain\Pricing\PricingService;
use App\Domain\Shop\SkuPricing;
use App\Models\CatalogItem;
use App\Models\Price;
use App\Models\Shop\Sku;
use Database\Seeders\PilotSeeder;
use Database\Seeders\Tiny22DraftSeeder;

/** Tiny House 22 m² este SKU nou, separat complet de „Tiny House 23” și de estimarea pe m². */
class SkuSeparationTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PilotSeeder::class);
        $this->sku = Sku::tiny22();
    }

    public function test_draft_seeder_creates_an_empty_sku_without_any_figure(): void
    {
        $sku = $this->sku;
        $item = $sku->item;

        $this->assertSame('draft', $sku->status);
        $this->assertSame('finished_product', $item->delivery_stage->value);
        $this->assertSame('draft', $item->status);
        foreach (['area_useful_m2', 'area_built_m2', 'area_gross_m2', 'dimensions', 'levels', 'rooms', 'insulation', 'walls', 'includes', 'excludes', 'summary', 'description'] as $f) {
            $this->assertNull($item->getAttribute($f), "catalog_items.{$f} trebuie să rămână necompletat");
        }
        foreach (['stock_qty', 'deposit_type', 'deposit_fixed_minor', 'deposit_percent_bp', 'payment_currency', 'reservation_hours', 'content', 'capacity_per_month'] as $f) {
            $this->assertNull($sku->getAttribute($f), "skus.{$f} trebuie să rămână necompletat");
        }
        $this->assertSame(0, $sku->prices()->count());
        $this->assertSame(0, $item->prices()->count());
        $this->assertSame(0, $item->options()->count());
        $this->assertFalse((bool) $item->configurator_enabled);
        $this->assertSame(22, $sku->checklist()->count());
        $this->assertSame(0, $sku->checklist()->whereNotNull('validated_at')->count());
    }

    public function test_sku_22_shares_nothing_with_tiny_house_23(): void
    {
        $t23 = CatalogItem::where('code', 'tiny-house-23')->firstOrFail();
        $t22 = $this->sku->item;

        $this->assertNotSame($t23->id, $t22->id);
        $this->assertNotSame($t23->code, $t22->code);
        $this->assertNull($t23->sku);
        $this->assertSame(0, Sku::where('catalog_item_id', $t23->id)->count());
        $this->assertEquals(23, $t23->area_built_m2);
        $this->assertNull($t22->area_built_m2);

        // prețul lui 23 (11.700 EUR) nu alimentează SKU-ul nou
        $this->assertSame(1170000, app(PricingService::class)->quoteForItem($t23)->known->minor);
        $pricing = app(SkuPricing::class);
        $this->assertNull($pricing->confirmedPrice($this->sku));
        $this->assertSame('missing', $pricing->totals($this->sku)->blockedReason);
        $this->assertNull($pricing->totals($this->sku)->product);

        // nici estimarea de catalog pentru articolul 22 nu are preț (prețul stă pe SKU, nu pe articol)
        $this->assertTrue(app(PricingService::class)->quoteForItem($t22)->requiresOffer);
    }

    public function test_sku_price_is_its_own_and_ignores_changes_to_23(): void
    {
        $this->makeSellable();
        $pricing = app(SkuPricing::class);
        $before = $pricing->totals($this->sku);
        $this->assertSame(10000000, $before->product->minor);
        $this->assertSame('RON', $before->product->currency);

        $t23 = CatalogItem::where('code', 'tiny-house-23')->first();
        Price::where('priceable_type', $t23->getMorphClass())->where('priceable_id', $t23->id)->update(['amount_minor' => 999900]);

        $after = $pricing->totals($this->sku->fresh());
        $this->assertSame($before->priceHash, $after->priceHash);
        $this->assertSame(10000000, $after->product->minor);
        // prețul SKU-ului nu apare pe articolul 23 și invers
        $this->assertSame(1, Price::where('priceable_type', $this->sku->getMorphClass())->count());
        $this->assertSame(0, Price::where('priceable_type', $t23->getMorphClass())->where('priceable_id', $this->sku->catalog_item_id)->count());
    }

    public function test_seeder_is_idempotent_and_never_touches_23(): void
    {
        $t23 = CatalogItem::where('code', 'tiny-house-23')->first()->toArray();
        $this->seed(Tiny22DraftSeeder::class);
        $this->seed(Tiny22DraftSeeder::class);
        $this->assertSame(1, Sku::count());
        $this->assertSame(1, CatalogItem::where('code', 'tiny-house-22')->count());
        $this->assertEquals($t23, CatalogItem::where('code', 'tiny-house-23')->first()->toArray());
    }

    public function test_campaign_page_is_not_public_while_sku_is_draft(): void
    {
        $this->get('/tiny-house-22/')->assertNotFound();
        $this->get('/tiny-house-22/livrare/')->assertNotFound();
        $this->get('/finalizare-comanda/')->assertNotFound();
        $this->post('/cos/adauga/', ['qty' => 1])->assertNotFound();
    }
}
