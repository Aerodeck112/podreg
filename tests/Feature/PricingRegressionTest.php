<?php

namespace Tests\Feature;

use App\Domain\Import\Wp\ConfirmedPrices;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteLine;
use App\Models\CatalogItem;
use App\Models\ItemOption;
use App\Models\Price;
use App\Models\Setting;
use App\Support\LegacyPriceParser;
use App\Support\Settings;
use Database\Seeders\BaselineSeeder;
use Database\Seeders\PilotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Regression list from the mandate §5 and acceptance table §12 (Configurator). */
class PricingRegressionTest extends TestCase
{
    use RefreshDatabase;

    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PilotSeeder::class);
        $this->pricing = app(PricingService::class);
    }

    private function item(string $code): CatalogItem
    {
        return CatalogItem::where('code', $code)->firstOrFail();
    }

    public function test_poiana_marului_uses_model_price_not_generic_formula(): void
    {
        $q = $this->pricing->quoteForItem($this->item('poiana-marului'));
        $this->assertSame(5696000, $q->known->minor);
        $this->assertNotSame(4275000, $q->known->minor); // 114 × 375 must never appear
        $this->assertSame('EUR', $q->known->currency);
        $this->assertSame('excluded', $q->vatMode);
        $this->assertTrue($q->isFrom);
        $this->assertFalse($q->requiresOffer);
        $this->assertSame('EXW Răstolița', $q->deliveryTerms);
        $this->assertSame('public', $q->visibility);
        $this->assertNull($q->vat); // VAT rate not configured => no invented VAT figure
        $this->assertSame('56.960 EUR', $q->toPublicArray('ro')['known']);
    }

    public function test_terrace_without_rule_is_never_charged(): void
    {
        $item = $this->item('poiana-marului');
        $terrace = $item->options->firstWhere('code', 'terasa-30');
        $q = $this->pricing->quoteForItem($item, [$terrace->id]);
        $this->assertSame(5696000, $q->known->minor);
        $this->assertTrue($q->requiresOffer);
        $this->assertFalse($q->isComplete);
        $line = collect($q->lines)->firstWhere('code', 'terasa-30');
        $this->assertSame(QuoteLine::QUOTE_REQUIRED, $line->kind);
        $this->assertNull($line->amount);

        // unticked optional is neither charged nor listed
        $q2 = $this->pricing->quoteForItem($item, []);
        $this->assertNull(collect($q2->lines)->firstWhere('code', 'terasa-30'));
    }

    public function test_structural_change_marks_requires_offer_without_extrapolation(): void
    {
        $item = $this->item('poiana-marului');
        $q = $this->pricing->quoteForItem($item, [$item->options->firstWhere('code', 'modificare-plan')->id]);
        $this->assertTrue($q->requiresOffer);
        $this->assertSame(5696000, $q->known->minor);
        $this->assertSame('structural', collect($q->lines)->firstWhere('code', 'modificare-plan')->reason);
    }

    public function test_garden_house_and_tiny_23_keep_their_own_prices(): void
    {
        $g = $this->pricing->quoteForItem($this->item('casuta-de-gradina-din-lemn-profilat'));
        $this->assertSame(410000, $g->known->minor);
        $this->assertFalse($g->isFrom);
        $t = $this->pricing->quoteForItem($this->item('tiny-house-23'));
        $this->assertSame(1170000, $t->known->minor);
        $this->assertTrue($t->isFrom);
        $this->assertNull($this->item('tiny-house-23')->sku); // never feeds the new 22 m² SKU
    }

    public function test_new_ambiguous_value_still_blocks_automatic_calculation(): void
    {
        // o valoare NOUĂ, neconfirmată de nimeni: „12,345 EUR” poate fi 12.345 sau 12,345 → nu se calculează nimic automat
        $item = $this->item('cabana-saint-denis');
        Price::where(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id])->delete();
        $parsed = LegacyPriceParser::parse('12,345 EUR');
        $this->assertNull($parsed['amount_minor']);
        $this->assertNotNull($parsed['ambiguity']);
        foreach (['draft', 'approved'] as $status) {
            Price::query()->delete();
            Price::create(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id, 'kind' => 'base', 'amount_minor' => $parsed['amount_minor'], 'currency' => 'EUR',
                'vat_mode' => 'excluded', 'approval_status' => $status, 'raw_source_value' => '12,345 EUR', 'ambiguity' => $parsed['ambiguity'], 'source' => 'introdus manual']);
            $q = $this->pricing->quoteForItem($item->fresh());
            $this->assertNull($q->known, $status);
            $this->assertTrue($q->requiresOffer);
            $this->assertContains($q->blockedReason, ['ambiguous', 'not_approved']);
            $this->assertNull($q->toPublicArray()['known']);
        }
    }

    public function test_owner_confirmed_site_values_use_the_thousands_separator(): void
    {
        // decizia proprietarului (2026-12-31) privește doar valorile deja afișate pe site; modul este explicit
        $this->assertSame(4487500, LegacyPriceParser::parse('44,875 Euro*', true)['amount_minor']);
        $this->assertSame(5696000, LegacyPriceParser::parse('56.960 EUR', true)['amount_minor']);
        $this->assertSame(1173700, LegacyPriceParser::parse('11,737 lei*', true)['amount_minor']);
        $this->assertSame('RON', LegacyPriceParser::parse('11,737 lei*', true)['currency']);
        $this->assertNull(LegacyPriceParser::parse('44,875', true)['amount_minor'], 'fără monedă nu se aprobă nimic nici în modul confirmat');
        $this->assertNull(LegacyPriceParser::parse('44,875 Euro*')['amount_minor'], 'implicit parserul rămâne strict');

        $item = $this->item('cabana-saint-denis');
        Price::where(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id])->delete();
        $price = Price::create(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id, 'kind' => 'base', 'amount_minor' => null, 'currency' => 'EUR', 'vat_mode' => 'excluded',
            'approval_status' => 'draft', 'is_public' => false, 'raw_source_value' => '44,875 Euro*', 'ambiguity' => 'Separator ambiguu', 'source' => 'https://podreg.ro/cabane-case-lemn/cabana-saint-denis/',
            'conditions' => ['ro' => ['context' => 'Pret*pornind de la (fara TVA): 44,875 Euro *Oferta se referă la o livrare în kit']]]);
        $this->assertTrue((new ConfirmedPrices)->approve($price));
        $q = $this->pricing->quoteForItem($item->fresh());
        $this->assertSame(4487500, $q->known->minor);
        $this->assertSame('EUR', $q->known->currency);
        $this->assertTrue($q->isFrom);
        $this->assertSame('excluded', $q->vatMode);
        $this->assertSame('44,875 Euro*', $price->fresh()->raw_source_value, 'șirul de pe site rămâne neschimbat');
        // un preț introdus de om (altă sursă) nu este atins de regula de import
        $manual = Price::create(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id, 'kind' => 'option', 'currency' => 'EUR', 'vat_mode' => 'unknown',
            'approval_status' => 'draft', 'raw_source_value' => '1,250 EUR', 'ambiguity' => 'Separator ambiguu', 'source' => 'introdus manual']);
        $this->assertFalse((new ConfirmedPrices)->approve($manual));
    }

    public function test_options_with_known_cost_and_included_items(): void
    {
        $item = $this->item('casuta-de-gradina-din-lemn-profilat');
        $inc = ItemOption::create(['catalog_item_id' => $item->id, 'code' => 'tratament', 'title' => ['ro' => 'Tratament lemn'], 'kind' => 'included']);
        $opt = ItemOption::create(['catalog_item_id' => $item->id, 'code' => 'podea', 'title' => ['ro' => 'Podea'], 'kind' => 'optional']);
        Price::create(['priceable_type' => $inc->getMorphClass(), 'priceable_id' => $inc->id, 'kind' => 'option', 'amount_minor' => 99900, 'currency' => 'EUR', 'vat_mode' => 'excluded', 'approval_status' => 'approved']);
        Price::create(['priceable_type' => $opt->getMorphClass(), 'priceable_id' => $opt->id, 'kind' => 'option', 'amount_minor' => 35000, 'currency' => 'EUR', 'vat_mode' => 'excluded', 'approval_status' => 'approved']);
        $item->unsetRelations();

        $q = $this->pricing->quoteForItem($item, [$inc->id, $opt->id]);
        $this->assertSame(410000 + 35000, $q->known->minor); // included is not added again
        $this->assertSame(QuoteLine::INCLUDED, collect($q->lines)->firstWhere('code', 'tratament')->kind);
        $this->assertFalse($q->requiresOffer);

        $unticked = $this->pricing->quoteForItem($item->fresh(), []);
        $this->assertSame(410000, $unticked->known->minor);
        $this->assertNotSame($q->priceHash, $unticked->priceHash);
    }

    public function test_vat_excluded_included_unknown(): void
    {
        $item = $this->item('casuta-de-gradina-din-lemn-profilat');
        $price = $item->prices->first();

        $price->update(['vat_rate_bp' => 2100]);
        $q = $this->pricing->quoteForItem($item->fresh());
        $this->assertSame([410000, 86100, 496100], [$q->net->minor, $q->vat->minor, $q->gross->minor]);

        $price->update(['vat_mode' => 'included', 'amount_minor' => 496100]);
        $q = $this->pricing->quoteForItem($item->fresh());
        $this->assertSame([410000, 86100, 496100], [$q->net->minor, $q->vat->minor, $q->gross->minor]); // no double taxation

        $price->update(['vat_mode' => 'unknown']);
        $q = $this->pricing->quoteForItem($item->fresh());
        $this->assertSame(496100, $q->known->minor);
        $this->assertNull($q->vat);
        $this->assertNull($q->gross);
    }

    public function test_expired_or_unapproved_price_requires_offer(): void
    {
        $item = $this->item('casuta-de-gradina-din-lemn-profilat');
        $item->prices->first()->update(['valid_until' => now()->subDay()->toDateString()]);
        $q = $this->pricing->quoteForItem($item->fresh());
        $this->assertSame('expired', $q->blockedReason);
        $this->assertNull($q->known);

        $item->prices->first()->update(['valid_until' => null, 'approval_status' => 'draft']);
        $this->assertSame('not_approved', $this->pricing->quoteForItem($item->fresh())->blockedReason);
    }

    public function test_option_in_other_currency_is_not_converted(): void
    {
        $item = $this->item('casuta-de-gradina-din-lemn-profilat');
        $opt = ItemOption::create(['catalog_item_id' => $item->id, 'code' => 'ron', 'title' => ['ro' => 'Opțiune în lei'], 'kind' => 'optional']);
        Price::create(['priceable_type' => $opt->getMorphClass(), 'priceable_id' => $opt->id, 'kind' => 'option', 'amount_minor' => 100000, 'currency' => 'RON', 'vat_mode' => 'excluded', 'approval_status' => 'approved']);
        $q = $this->pricing->quoteForItem($item->fresh(), [$opt->id]);
        $this->assertSame(410000, $q->known->minor);
        $this->assertSame('currency_mismatch', collect($q->lines)->firstWhere('code', 'ron')->reason);
    }

    public function test_generic_configurator_test_mode_60_sqm_is_22500_eur_and_limits(): void
    {
        config(['podreg.pricing.generic_test_mode' => true]);
        $q = $this->pricing->quoteGeneric('60');
        $this->assertSame(2250000, $q->known->minor);
        $this->assertSame('EUR', $q->known->currency);
        $this->assertSame(375000, $this->pricing->quoteGeneric(10)->known->minor);
        $this->assertSame(11250000, $this->pricing->quoteGeneric(300)->known->minor);
        $this->assertSame(2268750, $this->pricing->quoteGeneric('60,5')->known->minor);
        foreach (['9', '301', '9.99', '300.01', '-5', 'abc', '60.123'] as $bad) {
            try {
                $this->pricing->quoteGeneric($bad);
                $this->fail("Suprafața {$bad} trebuia respinsă");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_generic_rate_is_confidential(): void
    {
        config(['podreg.pricing.generic_test_mode' => true]);
        $q = $this->pricing->quoteGeneric('60');
        $public = json_encode($q->toPublicArray('ro'));
        $this->assertSame('email_only', $q->visibility);
        foreach (['375', '37500', '22500', '22.500', '2250000', 'rate_minor'] as $needle) {
            $this->assertStringNotContainsString($needle, $public);
        }
        $this->assertSame(37500, $q->toSnapshot()['internal']['rate_minor']); // only in the private snapshot
    }

    public function test_generic_rate_is_not_used_commercially_until_confirmed(): void
    {
        config(['podreg.pricing.generic_test_mode' => false]);
        Settings::set('pricing.generic_rate_minor', 37500, 'pricing', true);
        Settings::set('pricing.generic_currency', 'EUR', 'pricing');
        Settings::set('pricing.generic_confirmed', false, 'pricing');
        $q = $this->pricing->quoteGeneric('60');
        $this->assertNull($q->known);
        $this->assertSame('rate_not_confirmed', $q->blockedReason);

        Settings::set('pricing.generic_confirmed', true, 'pricing');
        Settings::set('pricing.generic_vat_mode', 'excluded', 'pricing');
        $this->assertSame(2250000, $this->pricing->quoteGeneric('60')->known->minor);
    }

    public function test_owner_confirmed_generic_rate_is_seeded_and_stays_server_side(): void
    {
        // decizia proprietarului (2026-12-31): tariful generic rămâne cel de pe site; e confirmat, dar strict confidențial
        config(['podreg.pricing.generic_test_mode' => false]);
        Setting::whereIn('key', ['pricing.generic_rate_minor', 'pricing.generic_confirmed', 'pricing.generic_currency', 'pricing.generic_vat_mode', 'pricing.generic_vat_rate_bp', 'pricing.default_vat_rate_bp'])->delete();
        $this->seed(BaselineSeeder::class);

        $this->assertTrue((bool) Settings::get('pricing.generic_confirmed'));
        $this->assertSame(2100, (int) Settings::get('pricing.default_vat_rate_bp'));
        $this->assertTrue((bool) Setting::where('key', 'pricing.generic_rate_minor')->value('is_secret'));
        $q = $this->pricing->quoteGeneric('60');
        $this->assertSame(2250000, $q->known->minor);
        $this->assertSame('excluded', $q->vatMode);
        $this->assertSame(472500, $q->vat->minor);
        $this->assertSame('email_only', $q->visibility);
        $public = json_encode($q->toPublicArray('ro'));
        foreach (['375', '37500', '22500', '22.500', '2250000', '4725', 'rate_minor'] as $needle) {
            $this->assertStringNotContainsString($needle, $public);
        }
        // o valoare schimbată din administrare nu este suprascrisă de seeder
        Settings::set('pricing.generic_confirmed', false, 'pricing');
        $this->seed(BaselineSeeder::class);
        $this->assertFalse((bool) Settings::get('pricing.generic_confirmed'));
    }
}
