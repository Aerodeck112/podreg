<?php

namespace Tests\Feature\Crm;

use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferDocumentData;
use App\Domain\Offers\OfferTotals;
use App\Models\OfferCatalogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class OfferTotalsTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    // lines: 12.5 × 199.99 = 2499.875 → 2499.88 (HALF_UP); 10000.00; optional unticked 3000 (ignored); optional ticked 2 × 1250.50 = 2501.00
    private const SUBTOTAL = 249988 + 1000000 + 250100; // 1.500.088

    public function test_line_total_is_half_up_and_unticked_optional_is_not_counted(): void
    {
        $offer = $this->offer($this->standardLines());
        $this->assertSame(249988, $offer->items[0]->line_total_minor);
        $this->assertSame(300000, $offer->items[2]->line_total_minor); // computed, but not in the subtotal
        $this->assertSame(self::SUBTOTAL, $offer->subtotal_minor);
        $this->assertSame(self::SUBTOTAL, $offer->total_minor); // excluded, no rate => net only
        $this->assertSame(0, $offer->vat_minor);
        $r = app(OfferTotals::class)->compute($offer);
        $this->assertSame(300000, $r['optional_unselected_minor']);
        $this->assertNull($r['vat_minor']);
    }

    public function test_vat_excluded_is_added_once_after_discount(): void
    {
        $offer = $this->offer($this->standardLines(), ['vat_mode' => 'excluded', 'vat_rate_bp' => 2100, 'meta' => ['discount_type' => 'percent', 'discount_bp' => 500]]);
        $discount = 75004; // 5% of 15000.88 = 750.044 → 750.04
        $base = self::SUBTOTAL - $discount; // 1.425.084
        $vat = 299268; // 21% of 14250.84 = 2992.6764 → 2992.68
        $this->assertSame($discount, $offer->discount_minor);
        $this->assertSame($vat, $offer->vat_minor);
        $this->assertSame($base + $vat, $offer->total_minor);
    }

    public function test_vat_included_is_never_taxed_twice(): void
    {
        $offer = $this->offer([['description' => 'Kit', 'qty' => '1', 'unit_price_minor' => 1210000]], ['vat_mode' => 'included', 'vat_rate_bp' => 2100]);
        $this->assertSame(1210000, $offer->total_minor); // gross stays the gross
        $this->assertSame(210000, $offer->vat_minor);    // informative: 12100 − 12100/1.21
        $r = app(OfferTotals::class)->compute($offer);
        $this->assertSame(1000000, $r['net_minor']);
        $rows = collect(OfferDocumentData::summaryRows(app(OfferDocumentData::class)->build($offer)))->keyBy('key');
        $this->assertSame(1210000, $rows['total']['minor']);
    }

    public function test_vat_unknown_shows_no_vat_figures(): void
    {
        $offer = $this->offer([['description' => 'Kit', 'qty' => '1', 'unit_price_minor' => 500000]], ['vat_mode' => 'unknown', 'vat_rate_bp' => 2100]);
        $this->assertSame(500000, $offer->total_minor);
        $this->assertSame(0, $offer->vat_minor);
        $doc = app(OfferDocumentData::class)->build($offer);
        $this->assertNull($doc['totals']['vat_minor']);
        $this->assertSame(['subtotal', 'total'], array_column(OfferDocumentData::summaryRows($doc), 'key'));
        $this->assertSame('Regimul TVA se confirmă la contractare', OfferDocumentData::vatNote($doc));
    }

    public function test_fixed_discount_is_capped_and_transport_assembly_are_added_before_vat(): void
    {
        $offer = $this->offer([['description' => 'Kit', 'qty' => '1', 'unit_price_minor' => 100000]], ['vat_mode' => 'excluded', 'vat_rate_bp' => 1900,
            'meta' => ['discount_type' => 'amount', 'discount_value_minor' => 999999, 'transport_minor' => 20000, 'assembly_minor' => 30000]]);
        $this->assertSame(100000, $offer->discount_minor); // never more than the subtotal
        $this->assertSame(9500, $offer->vat_minor);        // 19% of (0 + 200 + 300)
        $this->assertSame(59500, $offer->total_minor);
    }

    public function test_quantity_keeps_three_exact_decimals(): void
    {
        $this->assertSame('0.335', OfferTotals::qty('0,3345')); // HALF_UP to 3 places
        $this->assertSame('1234.500', OfferTotals::qty('1234.5'));
        $this->assertSame(33, OfferTotals::lineTotalMinor('0.333', 100, 'EUR'));
        $this->assertSame(3334, OfferTotals::lineTotalMinor('33.335', 100, 'EUR')); // 33.335 → 33.34 half up
        $this->expectException(\InvalidArgumentException::class);
        OfferTotals::qty('abc');
    }

    public function test_internal_cost_and_margin_are_computed_but_never_part_of_documents(): void
    {
        $offer = $this->offer($this->standardLines());
        $c = app(OfferTotals::class)->costSummary($offer);
        $this->assertSame(150000 + 700000, $c['cost_minor']); // 12.5 × 120.00 + 7000
        $this->assertSame(249988 + 1000000, $c['revenue_minor']);
        $this->assertSame(1, $c['uncosted_lines']); // ticked optional without cost
        $doc = json_encode(app(OfferDocumentData::class)->build($offer));
        $this->assertStringNotContainsString('cost', $doc);
        $this->assertStringNotContainsString('margin', $doc);
        $this->assertArrayNotHasKey('cost_minor', $offer->items[0]->toArray()); // hidden on the model too
    }

    public function test_cost_ability_is_limited_to_authorised_roles(): void
    {
        $this->assertFalse(Gate::forUser($this->staff('sales'))->allows('offers.view_cost'));
        $this->assertFalse(Gate::forUser($this->staff('editor'))->allows('offers.view_cost'));
        $this->assertTrue(Gate::forUser($this->staff('finance'))->allows('offers.view_cost'));
        $this->assertTrue(Gate::forUser($this->staff('admin'))->allows('offers.view_cost'));
    }

    public function test_catalog_entry_is_added_with_exact_figures_and_currency_is_never_converted(): void
    {
        $offer = $this->offer([]);
        $entry = OfferCatalogEntry::create(['code' => 'GR-15', 'chapter' => 'Structură', 'description' => 'Grindă lamelară', 'unit' => 'ml', 'unit_price_minor' => 4550, 'currency' => 'EUR', 'cost_minor' => 3000]);
        $item = app(OfferBuilder::class)->addCatalogEntry($offer, $entry, '7,5');
        $this->assertSame(34125, $item->line_total_minor);
        $this->assertSame(34125, $offer->fresh()->total_minor);
        $ron = OfferCatalogEntry::create(['code' => 'RON-1', 'description' => 'Articol în lei', 'unit_price_minor' => 100, 'currency' => 'RON']);
        $this->expectException(\InvalidArgumentException::class);
        app(OfferBuilder::class)->addCatalogEntry($offer, $ron);
    }

    public function test_reorder_changes_positions_only(): void
    {
        $offer = $this->offer($this->standardLines());
        $ids = $offer->items->pluck('id')->all();
        app(OfferBuilder::class)->reorderItems($offer, [$ids[3], $ids[0]]);
        $this->assertSame([$ids[3], $ids[0], $ids[1], $ids[2]], $offer->fresh()->items->pluck('id')->all());
        $this->assertSame(self::SUBTOTAL, $offer->fresh()->subtotal_minor);
    }
}
