<?php

namespace Tests\Feature\Shop;

use App\Domain\Pricing\PricingService;
use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\CartService;
use App\Domain\Shop\LaunchOffer;
use App\Domain\Shop\OrderLifecycle;
use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\PaymentLedger;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\SkuPricing;
use App\Domain\Shop\SkuReadiness;
use App\Models\CatalogItem;
use App\Models\Lead;
use App\Models\Media;
use App\Models\Price;
use App\Models\Shop\BankAccount;
use App\Models\Shop\Cart;
use App\Models\Shop\Order;
use App\Models\Shop\Sku;
use App\Models\Shop\StockReservation;
use App\Models\Shop\TermsVersion;
use App\Support\Money;
use App\Support\Settings;
use Database\Seeders\PilotSeeder;
use Database\Seeders\Tiny22LaunchSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * Tiny House PODREG – 22 m² cu DATELE REALE din oferta proprietarului (2026-12-31), prin Tiny22LaunchSeeder:
 * 14.000 EUR + TVA pentru primele 10 contracte, stoc 2 apoi „la comandă” cu 25 de zile, transport calculat separat.
 * Contul bancar, termenii aprobați și regula de avans din teste sunt DATE DE TEST (nu au fost furnizate).
 */
class Tiny22LaunchTest extends ShopTestCase
{
    private const INCLUDED = [
        'Suprafață construită: 22 m².',
        'Structură Timber Frame, izolată pentru utilizare pe tot parcursul anului.',
        'Finisaje interioare incluse.',
        'Construit integral în fabrica PODREG.',
        'Livrat gata asamblat, pentru amplasare cu macara pe șasiu mobil, piloni sau fundație, în funcție de soluția aleasă și de condițiile terenului.',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(Tiny22LaunchSeeder::class);
        $this->sku = Sku::tiny22();
    }

    /**
     * Termeni aprobați (de test) + regula clasică „plată integrală în moneda prețului, rezervare 72 h”, ca testele din
     * acest fișier să acopere prețul de lansare, stocul și livrarea. Regula reală (avans 5.000 RON, fără termen) este
     * testată în Tiny22DepositTest.
     */
    private function completeCommercialRules(): void
    {
        TermsVersion::where('code', 'shop_terms')->delete();
        TermsVersion::create(['code' => 'shop_terms', 'version' => 1, 'locale' => 'ro', 'title' => 'Termeni TEST', 'body' => 'Text de test.', 'status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        $this->sku->forceFill(['deposit_type' => 'none', 'deposit_fixed_minor' => null, 'deposit_currency' => null, 'reservation_hours' => 72, 'reservation_no_expiry' => false])->save();
    }

    private function approveBankAccount(): void
    {
        BankAccount::create(['version' => 1, 'beneficiary' => 'TEST BENEFICIAR SRL', 'bank_name' => 'BANCA TEST', 'iban' => 'RO49AAAA1B31007593840000',
            'currency' => 'EUR', 'is_active' => true, 'approved_by' => $this->finance->id, 'approved_at' => now()]);
    }

    private function sellable(): void
    {
        $this->completeCommercialRules();
        $this->approveBankAccount();
        $this->sku = $this->sku->fresh();
    }

    /** Comandă plasată direct prin OrderPlacer, fără verificare de livrare (transportul se calculează separat). */
    private function order(string $email = 'ana@example.test', ?string $key = null): Order
    {
        $cart = Cart::create(['token_hash' => hash('sha256', bin2hex(random_bytes(20))), 'status' => 'open', 'locale' => 'ro', 'last_activity_at' => now()]);
        app(CartService::class)->add($cart, $this->sku, 1, null);
        $totals = app(SkuPricing::class)->totals($this->sku->fresh(), 1, null);

        return app(OrderPlacer::class)->place($cart->fresh(), [
            'customer_type' => 'person', 'name' => 'Ana Test', 'email' => $email, 'phone' => '0752 000 000',
            'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'country' => 'RO'],
            'site' => ['address' => 'Teren test nr. 5', 'locality' => 'Brașov', 'country' => 'RO', 'placement' => 'piles'],
            'payment_choice' => 'full', 'terms_version_id' => TermsVersion::current('shop_terms', 'ro')?->id, 'price_hash' => $totals->priceHash,
        ], 'ro', $key);
    }

    private function confirm(Order $order): void
    {
        app(PaymentLedger::class)->record($order, $this->finance, $order->total(), now(), 'EXTRAS-'.$order->id);
    }

    public function test_published_page_shows_exactly_the_price_and_conditions_from_the_offer(): void
    {
        $res = $this->get('/tiny-house-22/')->assertOk();
        $html = $res->getContent();

        $res->assertSee('<h1 class="shop-h1">Tiny House PODREG – 22 m²</h1>', false)
            ->assertSee('Ofertă de lansare 2027')
            ->assertSee("14.000\u{00A0}€")->assertSee('+ TVA')
            ->assertSee('Preț de lansare pentru primele 10 contracte')
            ->assertSee('În stoc')
            ->assertSee('7,60 m × 2,90 m')->assertSee('Suprafață construită')
            ->assertSee('Transportul și descărcarea se calculează separat, în funcție de locație.')
            ->assertSee('Obiectele sanitare (WC și chiuvetă) nu sunt incluse în preț')
            ->assertSee('Spațiul destinat băii este pregătit pentru instalare.')
            ->assertSee('Cere planurile și detaliile')
            ->assertSee(config('podreg.company.phone_display'))
            ->assertSee('PODREG – constructori artizani din 1994.');
        foreach (self::INCLUDED as $line) {
            $res->assertSee($line);
        }
        // indexabilă, cu o singură adresă canonică, numai în română
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->get('/en/tiny-house-22/')->assertNotFound();
        // fără numărătoare (implicit ascunsă) și fără tarif pe m²
        $res->assertDontSee('locuri rămase')->assertDontSee('a mai rămas');
        foreach (['EUR/m', '€/m', '/ m²', '375 EUR', "375\u{00A0}€", 'pe m²'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }

        // JSON-LD Product/Offer numai cu date reale: 14000 EUR fără TVA, în stoc
        preg_match('#<script type="application/ld\+json">(\{"@context":"https://schema.org","@type":"Product".*?)</script>#s', $html, $m);
        $ld = json_decode($m[1] ?? 'null', true);
        $this->assertSame('14000.00', $ld['offers']['price']);
        $this->assertSame('EUR', $ld['offers']['priceCurrency']);
        $this->assertFalse($ld['offers']['priceSpecification']['valueAddedTaxIncluded']);
        $this->assertSame('https://schema.org/InStock', $ld['offers']['availability']);
        $this->assertArrayNotHasKey('aggregateRating', $ld);
    }

    public function test_price_is_approved_from_the_owner_offer_and_vat_rate_comes_from_settings(): void
    {
        $price = app(SkuPricing::class)->confirmedPrice($this->sku);
        $this->assertSame(1400000, $price->amount_minor);
        $this->assertSame('EUR', $price->currency);
        $this->assertSame('excluded', $price->vat_mode);
        $this->assertNull($price->vat_rate_bp, 'cota nu se scrie în preț: vine din setări');
        $this->assertSame('ofertă proprietar 2026-12-31', $price->source);
        $this->assertSame('approved', $price->approval_status);

        $rate = (int) Settings::get('pricing.default_vat_rate_bp');
        $totals = app(SkuPricing::class)->totals($this->sku, 1, null);
        [$net, $vat, $gross] = app(PricingService::class)->vat(Money::of(1400000, 'EUR'), 'excluded', $rate);
        $this->assertTrue($totals->isComplete);
        $this->assertSame($rate, $totals->vatRateBp);
        $this->assertSame([$net->minor, $vat->minor, $gross->minor], [$totals->net->minor, $totals->vat->minor, $totals->gross->minor]);
        $this->assertNull($totals->transport, 'fără tarif de transport automat');

        // altă cotă în setări ⇒ alt total, fără nicio modificare în cod sau în preț
        Settings::set('pricing.default_vat_rate_bp', 1900, 'pricing');
        $this->assertSame(1666000, app(SkuPricing::class)->totals($this->sku, 1, null)->gross->minor);
    }

    public function test_without_an_approved_bank_account_there_is_no_transfer_but_the_request_works_with_a_single_lead(): void
    {
        $this->completeCommercialRules(); // tot restul e pregătit: lipsește DOAR contul bancar
        $readiness = app(SkuReadiness::class);
        $this->assertSame(['bank_account_missing'], array_keys($readiness->transferBlockers($this->sku->fresh(), 'ro')));
        $this->assertSame('info', $readiness->mode($this->sku->fresh(), 'ro'));

        $this->get('/tiny-house-22/')->assertOk()->assertSee("14.000\u{00A0}€")
            ->assertDontSee('Comandă cu transfer bancar')->assertDontSee('IBAN')->assertDontSee('cos/adauga');
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/tiny-house-22/#informare');
        $this->get('/finalizare-comanda/')->assertRedirect('/tiny-house-22/#informare');
        $this->assertSame(0, Order::count());

        $form = ['kind' => 'info', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'locality' => 'Brașov', 'placement' => 'piles',
            'message' => 'Aș dori planurile.', 'privacy' => '1', 'idempotency_key' => 'cerere-tiny22-001'];
        $this->post('/tiny-house-22/informare/', $form)->assertRedirect('/tiny-house-22/#informare')->assertSessionHas('shop_inquiry_ref');
        $this->post('/tiny-house-22/informare/', $form)->assertRedirect('/tiny-house-22/#informare'); // dublu click

        $this->assertSame(1, Lead::count());
        $lead = Lead::first();
        $this->assertSame('tiny22_info', $lead->source);
        $this->assertSame($this->sku->catalog_item_id, $lead->catalog_item_id);
        $this->assertStringContainsString('Amplasare dorită: Piloni', $lead->message);
        $this->assertSame(0, Order::count());
    }

    public function test_transfer_checkout_opens_by_itself_when_the_bank_account_is_approved(): void
    {
        $this->completeCommercialRules();
        $this->assertSame('info', app(SkuReadiness::class)->mode($this->sku->fresh(), 'ro'));

        $this->approveBankAccount(); // singura schimbare
        $this->assertSame('sales', app(SkuReadiness::class)->mode($this->sku->fresh(), 'ro'));

        $this->get('/tiny-house-22/')->assertOk()->assertSee('Comandă cu transfer bancar')->assertSee('Cere planurile și detaliile');
        $this->get('/tiny-house-22/livrare/')->assertRedirect('/tiny-house-22/#livrare'); // nu există calculator de transport
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/finalizare-comanda/');
        $html = $this->get('/finalizare-comanda/')->assertOk()
            ->assertSee('14.000 EUR')->assertSee('TVA (21%)')->assertSee('2.940 EUR')->assertSee('16.940 EUR')
            ->assertSee('Se calculează separat')->assertSee('Cum va fi amplasată casa')->assertSee('Șasiu mobil')->assertSee('Piloni')->assertSee('Fundație')
            ->assertSee('În stoc')->getContent();
        $this->assertStringNotContainsString('EUR/m', $html);
        preg_match('/name="price_hash" value="([a-f0-9]{64})"/', $html, $h);
        preg_match('/name="terms_version_id" value="(\d+)"/', $html, $t);
        preg_match('/name="idempotency_key" value="([a-f0-9]+)"/', $html, $k);
        $form = [
            'customer_type' => 'person', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0752 000 000',
            'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'country' => 'RO'],
            'site' => ['address' => 'Teren test nr. 5', 'locality' => 'Brașov', 'country' => 'RO', 'placement' => 'chassis'],
            'payment_choice' => 'full', 'terms_accepted' => '1', 'terms_version_id' => $t[1], 'price_hash' => $h[1], 'idempotency_key' => $k[1],
        ];
        // fără soluția de amplasare comanda nu pleacă
        $this->from('/finalizare-comanda/')->post('/finalizare-comanda/', array_replace_recursive($form, ['site' => ['placement' => '']]))->assertSessionHasErrors('site.placement');
        $this->assertSame(0, Order::count());

        $this->post('/finalizare-comanda/', $form)->assertRedirect();
        $order = Order::sole();
        [$net, $vat, $gross] = app(PricingService::class)->vat(Money::of(1400000, 'EUR'), 'excluded', (int) Settings::get('pricing.default_vat_rate_bp'));
        $this->assertSame(1694000, $gross->minor);
        $this->assertSame('EUR', $order->currency);
        $this->assertSame($gross->minor, $order->total_minor);
        $this->assertSame($gross->minor, $order->deposit_minor);
        $this->assertSame($net->minor, $order->price_snapshot['net_minor']);
        $this->assertSame($vat->minor, $order->price_snapshot['vat_minor']);
        $this->assertNull($order->price_snapshot['transport_minor']);
        $this->assertSame('separate', $order->delivery_snapshot['mode']);
        $this->assertSame('chassis', $order->site['placement']);
        $this->assertSame('stock', $order->supply);
        $this->assertTrue($order->launch_price);
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        $this->assertSame(1, Lead::where('source', 'checkout')->count());
        $this->get($order->accessPath())->assertOk()->assertSee('RO49 AAAA')->assertSee('16.940,00 EUR')->assertSee('Transportul și descărcarea nu sunt incluse în acest total');
    }

    public function test_the_eleventh_contract_does_not_get_the_launch_price(): void
    {
        $this->sellable();
        $launch = app(LaunchOffer::class);
        $this->sku->forceFill(['launch_offline_contracts' => 8, 'stock_qty' => 5])->save(); // 8 contracte semnate în afara site-ului

        $ninth = $this->order('a@example.test');
        $tenth = $this->order('b@example.test');
        // comenzile plasate NU intră în contor, dar țin locul până la plată sau expirare
        $this->assertSame(8, $launch->confirmed($this->sku->fresh()));
        $this->assertSame(2, $launch->held($this->sku->fresh()));
        $this->assertFalse($launch->available($this->sku->fresh()));
        try {
            $this->order('c@example.test');
            $this->fail('Al 11-lea contract nu trebuie să primească prețul de lansare.');
        } catch (ShopException $e) {
            $this->assertSame('launch_exhausted', $e->reason);
        }
        $this->assertSame(2, Order::count());
        $this->assertSame(3, $this->sku->fresh()->stock_qty, 'comanda refuzată nu consumă stoc');

        // o rezervare expirată eliberează locul; o încasare confirmată îl ocupă definitiv
        $tenth->reservation->forceFill(['expires_at' => now()->subMinute()])->save();
        app(OrderLifecycle::class)->expireDue();
        $this->assertTrue($launch->available($this->sku->fresh()));
        $this->confirm($ninth);
        $this->assertSame(9, $launch->confirmed($this->sku->fresh()));
        $this->confirm($this->order('d@example.test'));
        $this->assertSame(10, $launch->confirmed($this->sku->fresh()));
        $this->assertTrue($launch->exhausted($this->sku->fresh()));

        // după cele 10: fără preț inventat — „Necesită ofertă”, cerere în loc de comandă, campania se oprește
        $sku = $this->sku->fresh();
        $this->assertNull(app(SkuPricing::class)->confirmedPrice($sku));
        $this->assertSame(['launch_exhausted'], array_keys(app(SkuReadiness::class)->transferBlockers($sku, 'ro')));
        $this->assertSame('info', app(SkuReadiness::class)->mode($sku, 'ro'));
        $this->assertFalse(app(CampaignGate::class)->isLive('ro'));
        $html = $this->get('/tiny-house-22/')->assertOk()->assertSee('Necesită ofertă.')->assertSee('Cere ofertă')
            ->assertDontSee('Comandă cu transfer bancar')->assertDontSee('Preț de lansare pentru primele')->getContent();
        $this->assertStringNotContainsString('14.000', $html);
        $this->assertStringNotContainsString('application/ld+json">{"@context":"https://schema.org","@type":"Product"', $html);
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/tiny-house-22/#informare');
    }

    public function test_remaining_launch_contracts_are_shown_only_when_the_owner_enables_it(): void
    {
        $this->sku->forceFill(['launch_offline_contracts' => 3])->save();
        $this->get('/tiny-house-22/')->assertOk()->assertSee('Preț de lansare pentru primele 10 contracte')->assertDontSee('locuri rămase');
        $this->sku->forceFill(['launch_show_remaining' => true])->save();
        $this->get('/tiny-house-22/')->assertOk()->assertSee('locuri rămase: 7');
    }

    public function test_stock_of_two_then_the_third_order_is_made_to_order_in_25_days_and_does_not_block(): void
    {
        $this->sellable();
        $this->assertSame(2, $this->sku->stock_qty);
        $first = $this->order('a@example.test');
        $second = $this->order('b@example.test');
        $this->assertSame(['stock', 'stock'], [$first->supply, $second->supply]);
        $this->assertSame(0, $this->sku->fresh()->stock_qty);

        // stoc 0: produsul rămâne comandabil, cu termen de execuție
        $this->assertSame([], app(SkuReadiness::class)->transferBlockers($this->sku->fresh(), 'ro'));
        $html = $this->get('/tiny-house-22/')->assertOk()->assertSee('La comandă — termen de execuție 25 de zile')->assertSee('Comandă cu transfer bancar')->getContent();
        $this->assertStringContainsString('https://schema.org/PreOrder', $html);
        $this->assertStringNotContainsString('https://schema.org/InStock', $html);

        $third = $this->order('c@example.test');
        $this->assertSame('made_to_order', $third->supply);
        $this->assertSame(25, $third->lead_time_days);
        $this->assertSame(0, $this->sku->fresh()->stock_qty, 'comanda „la comandă” nu consumă stoc');
        $this->assertSame(0, $third->reservation->qty);
        $this->assertSame(2, (int) StockReservation::where('status', 'active')->sum('qty'), 'rezervările de stoc acoperă doar cele 2 unități din stoc');
        $this->get($third->accessPath())->assertOk()->assertSee('La comandă — termen de execuție 25 de zile');

        // anularea unei comenzi „la comandă” nu „creează” stoc; anularea uneia din stoc îl eliberează
        app(OrderLifecycle::class)->cancel($third, $this->admin, 'test');
        $this->assertSame(0, $this->sku->fresh()->stock_qty);
        app(OrderLifecycle::class)->cancel($first, $this->admin, 'test');
        $this->assertSame(1, $this->sku->fresh()->stock_qty);

        // plata confirmă și o comandă „la comandă”
        $fourth = $this->order('d@example.test'); // ia unitatea eliberată
        $fifth = $this->order('e@example.test');
        $this->assertSame(['stock', 'made_to_order'], [$fourth->supply, $fifth->supply]);
        $this->confirm($fifth);
        $this->assertSame('confirmed', $fifth->fresh()->fulfillment_status);
        $this->assertSame(0, $this->sku->fresh()->stock_qty);
    }

    public function test_a_client_who_saw_in_stock_reconfirms_when_the_last_unit_was_taken_meanwhile(): void
    {
        $this->sellable();
        $this->sku->forceFill(['stock_qty' => 1])->save();
        $cart = Cart::create(['token_hash' => hash('sha256', 'x'), 'status' => 'open', 'locale' => 'ro', 'last_activity_at' => now()]);
        app(CartService::class)->add($cart, $this->sku, 1, null);
        $seen = app(SkuPricing::class)->totals($this->sku->fresh(), 1, null)->priceHash; // a văzut „În stoc”
        $this->order('a@example.test'); // altcineva ia ultima bucată

        try {
            app(OrderPlacer::class)->place($cart->fresh(), [
                'customer_type' => 'person', 'name' => 'Ana Test', 'email' => 'b@example.test', 'phone' => '0752 000 000',
                'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'country' => 'RO'],
                'site' => ['address' => 'Teren', 'locality' => 'Brașov', 'country' => 'RO', 'placement' => 'undecided'],
                'payment_choice' => 'full', 'terms_version_id' => TermsVersion::current('shop_terms', 'ro')->id, 'price_hash' => $seen,
            ], 'ro');
            $this->fail('Termenul de 25 de zile trebuie reconfirmat de client.');
        } catch (ShopException $e) {
            $this->assertSame('price_changed', $e->reason);
        }
        $this->assertSame(1, Order::count());
    }

    public function test_nothing_shown_only_in_the_images_is_declared_as_included(): void
    {
        $sheet = $this->sku->content['ro'];
        $this->assertSame(self::INCLUDED, $sheet['comes_with']);
        foreach ($sheet['comes_with'] as $line) {
            foreach (['sob', 'mobil', 'teras', 'scări', 'canapea', 'duș', 'chicinet', 'sanitar'] as $word) {
                if ($word === 'mobil' && str_contains($line, 'șasiu mobil')) {
                    continue;
                }
                $this->assertStringNotContainsStringIgnoringCase($word, $line);
            }
        }
        $this->assertContains('Obiectele sanitare (WC și chiuvetă).', $sheet['not_included']);
        foreach (['heating', 'sleeping', 'kitchen', 'bathroom', 'you_prepare', 'transport_dimensions', 'first_stage'] as $unknown) {
            $this->assertArrayNotHasKey($unknown, $sheet, "„{$unknown}” nu a fost furnizat și nu se inventează");
        }
        foreach (['deposit_percent_bp', 'reservation_hours', 'payment_currency', 'capacity_per_month'] as $f) {
            $this->assertNull($this->sku->getAttribute($f), "skus.{$f} nu a fost furnizat");
        }
        $this->assertSame(0, BankAccount::count(), 'seederul nu creează niciun cont bancar');
        $this->assertNull(TermsVersion::current('shop_terms', 'ro'), 'seederul nu aprobă termeni');

        $this->get('/tiny-house-22/')->assertOk()
            ->assertSee('Imagini de prezentare. Terasa, scările, soba, mobilierul și obiectele sanitare din imagini nu fac parte din prețul de lansare dacă nu sunt menționate în ofertă.')
            ->assertSee('Compartimentarea este orientativă')
            ->assertDontSee('garanți')->assertDontSee('Dimensiuni de transport');

        // 6 imagini: copertă, 4 în galerie, plan — cu text alternativ, marcate ca neconfirmate drept fotografii reale
        $item = $this->sku->item->fresh();
        $this->assertSame([1, 4, 1], [$item->mediaIn('hero')->count(), $item->mediaIn('gallery')->count(), $item->mediaIn('plan')->count()]);
        foreach ($item->media as $m) {
            $this->assertNotEmpty($m->t('alt', 'ro'));
            $this->assertFalse($m->is_authentic);
            $this->assertNotNull($m->width);
            $this->assertArrayHasKey('webp_480', $m->variants);
        }
    }

    public function test_sku_stays_separate_from_tiny_house_23_and_from_kit_lists(): void
    {
        $this->seed(PilotSeeder::class);
        $item = $this->sku->item->fresh();
        // elementul de catalog rămâne ciornă: nu intră în nicio listă de modele sau kituri și nu are preț de catalog
        $this->assertSame('draft', $item->status);
        $this->assertSame([], $item->published_locales);
        $this->assertSame('finished_product', $item->delivery_stage->value);
        $this->assertFalse((bool) $item->configurator_enabled);
        $this->assertSame(0, $item->prices()->count());
        $this->assertNotContains($item->id, CatalogItem::publishedIn('ro')->pluck('id')->all());

        $t23 = CatalogItem::where('code', 'tiny-house-23')->firstOrFail();
        $this->assertNull($t23->sku);
        $this->assertSame(1170000, app(PricingService::class)->quoteForItem($t23)->known->minor);
        $this->assertSame(0, Price::where('priceable_type', $t23->getMorphClass())->where('priceable_id', $t23->id)->where('amount_minor', 1400000)->count());
        $this->get('/tiny-house-23/')->assertOk()->assertDontSee('Tiny House PODREG – 22 m²')->assertDontSee("14.000\u{00A0}€");
        $this->get('/tiny-house-22/')->assertOk()->assertDontSee('Tiny House 23')->assertDontSee('11.700')->assertDontSee('Caransebeș')->assertDontSee('10.970');
    }

    public function test_launch_campaign_card_uses_short_offer_text_without_a_countdown(): void
    {
        $this->assertTrue(app(CampaignGate::class)->isLive('ro'));
        $this->assertTrue((bool) Settings::get('tiny22.campaign_active'));
        $this->assertSame('/tiny-house-22/', Settings::get('tiny22.url'));
        $card = app(CampaignGate::class)->card();
        $this->assertSame('Tiny House PODREG – 22 m² | Ofertă de lansare 2027', $card['title']);
        $this->assertSame('Primii 10 clienți care semnează contractul beneficiază de un preț special de lansare.', $card['benefit']);
        $this->assertSame("14.000\u{00A0}€", $card['price']['amount']);
        $this->assertNull($card['launch']['remaining']);
        $this->assertNotNull($card['image']);
        $this->assertFalse(app(CampaignGate::class)->isLive('en'));
    }

    public function test_launch_seeder_is_idempotent_and_keeps_admin_changes(): void
    {
        $this->sku->forceFill(['stock_qty' => 1, 'launch_offline_contracts' => 4])->save();
        $media = Media::count();
        $this->seed(Tiny22LaunchSeeder::class);
        $sku = Sku::tiny22();
        $this->assertSame(1, $sku->stock_qty);
        $this->assertSame(4, $sku->launch_offline_contracts);
        $this->assertSame(1, $sku->prices()->count());
        $this->assertSame($media, Media::count());
        $this->assertSame(6, $sku->item->media()->count());
        $this->assertSame(23, $sku->checklist()->count());
    }
}
