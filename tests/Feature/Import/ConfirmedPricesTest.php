<?php

namespace Tests\Feature\Import;

use App\Domain\Import\Wp\ConfirmedPrices;
use App\Models\CatalogItem;
use App\Models\Price;
use App\Models\Quote;
use App\View\Content;
use App\View\ItemPresenter;
use App\View\Nav;
use Tests\Feature\Public\PublicTestCase;

/**
 * Decizia proprietarului din 2026-12-31: prețurile rămân cum sunt pe site, separatorul este separator de mii, iar valorile
 * sunt aprobate. Verificat pe snapshotul comis, peste datele pilot (ca în baza reală de lucru).
 */
class ConfirmedPricesTest extends PublicTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('podreg:import:load-snapshot')->assertExitCode(0);
        Content::flush();
        ItemPresenter::flush();
        Nav::flush();
    }

    public function test_quick_quote_now_calculates_for_saint_denis_with_the_site_value(): void
    {
        $item = $this->item('cabana-saint-denis');
        $json = $this->postJson('/api/quote', ['item_id' => $item->id])->assertOk()->json();
        $this->assertSame(4487500, $json['known_minor']);
        $this->assertSame('EUR', $json['currency'] ?? $json['known']['currency'] ?? 'EUR');
        $approved = $item->prices()->where('approval_status', 'approved')->firstOrFail();
        $this->assertSame('44,875 Euro*', $approved->raw_source_value);
        $this->assertSame('excluded', $approved->vat_mode);
        $this->assertTrue($approved->is_from);
    }

    public function test_json_ld_offer_appears_only_where_the_price_is_approved_and_public(): void
    {
        $html = $this->get('/cabane-case-lemn/cabana-saint-denis/')->assertOk()->getContent();
        $product = collect($this->jsonLd($html))->firstWhere('@type', 'Product');
        $this->assertNotNull($product, 'model cu preț aprobat și public → Product/Offer');
        $this->assertSame('44875.00', $product['offers']['lowPrice'] ?? $product['offers']['price']);
        $this->assertSame('EUR', $product['offers']['priceCurrency']);
        // formularea de pe site („pornind de la”, asteriscul și nota lui) rămâne în conținut
        $this->assertStringContainsString('Preț* pornind de la (fără TVA): 44.875 EUR', $html);
        $this->assertStringContainsString('*Oferta se referă la o livrare în kit', $html);

        // model fără niciun preț pe site
        $noPrice = CatalogItem::where('source_key', 'like', 'wp:%')->whereDoesntHave('prices')->where('status', 'published')->firstOrFail();
        $htmlNoPrice = $this->get('/'.trim($noPrice->path_ro, '/').'/')->assertOk()->getContent();
        foreach ($this->jsonLd($htmlNoPrice) as $node) {
            $this->assertArrayNotHasKey('offers', $node);
        }
        // preț aprobat, dar retras din afișarea publică de un editor → fără Offer, fără sumă în pagină
        $item = $this->item('cabana-saint-denis');
        $item->update(['price_display' => 'none']);
        ItemPresenter::flush();
        $hidden = $this->get('/cabane-case-lemn/cabana-saint-denis/')->assertOk()->getContent();
        foreach ($this->jsonLd($hidden) as $node) {
            $this->assertArrayNotHasKey('offers', $node);
        }
        $this->assertSame(0, Quote::where('visibility', 'public')->whereNull('total_minor')->count());
    }

    public function test_a_new_ambiguous_price_on_an_imported_model_still_needs_a_human(): void
    {
        $item = $this->item('cabana-comandau');
        $item->prices()->delete();
        $new = Price::create(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id, 'kind' => 'base', 'currency' => 'EUR', 'vat_mode' => 'excluded', 'approval_status' => 'draft',
            'raw_source_value' => '24,500 EUR', 'ambiguity' => 'Separator ambiguu', 'source' => 'introdus în CMS']);
        $this->assertFalse((new ConfirmedPrices)->approve($new), 'regula proprietarului privește doar valorile deja afișate pe site');
        $this->assertNull($this->postJson('/api/quote', ['item_id' => $item->id])->json('known_minor'));
    }
}
