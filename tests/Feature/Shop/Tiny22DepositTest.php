<?php

namespace Tests\Feature\Shop;

use App\Domain\Pricing\PricingService;
use App\Domain\Shop\CartService;
use App\Domain\Shop\LaunchOffer;
use App\Domain\Shop\OrderLifecycle;
use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\PaymentLedger;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\SkuPricing;
use App\Domain\Shop\SkuReadiness;
use App\Mail\OutboxMail;
use App\Models\OutboxMessage;
use App\Models\Shop\BankAccount;
use App\Models\Shop\Cart;
use App\Models\Shop\FxRule;
use App\Models\Shop\Order;
use App\Models\Shop\StockReservation;
use App\Models\Shop\TermsVersion;
use App\Support\Money;
use App\Support\Settings;
use Database\Seeders\Tiny22LaunchSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * Regula de plată reală a Tiny House PODREG – 22 m² (decizia proprietarului, 2026-12-31): „Avans 5000 RON, fără termen
 * de rezervare”. Prețul rămâne 14.000 EUR + TVA; NU există conversie valutară și nici curs. Contul bancar și termenii
 * aprobați din teste sunt DATE DE TEST.
 */
class Tiny22DepositTest extends ShopTestCase
{
    private const REST = 'Se achită conform contractului, după scăderea avansului.';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(Tiny22LaunchSeeder::class);
        $this->sku = $this->sku->fresh();
    }

    private function approveTerms(): void
    {
        TermsVersion::where('code', 'shop_terms')->delete();
        TermsVersion::create(['code' => 'shop_terms', 'version' => 1, 'locale' => 'ro', 'title' => 'Termeni TEST', 'body' => 'Text de test.', 'status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
    }

    private function bank(string $currency): BankAccount
    {
        return BankAccount::create(['version' => 1, 'beneficiary' => 'TEST BENEFICIAR SRL', 'bank_name' => 'BANCA TEST', 'iban' => 'RO49AAAA1B31007593840000',
            'currency' => $currency, 'is_active' => true, 'approved_by' => $this->finance->id, 'approved_at' => now()]);
    }

    private function sellable(): void
    {
        $this->approveTerms();
        $this->bank('RON');
    }

    private function order(string $email = 'ana@example.test'): Order
    {
        $cart = Cart::create(['token_hash' => hash('sha256', bin2hex(random_bytes(20))), 'status' => 'open', 'locale' => 'ro', 'last_activity_at' => now()]);
        app(CartService::class)->add($cart, $this->sku->fresh(), 1, null);
        $totals = app(SkuPricing::class)->totals($this->sku->fresh(), 1, null);

        return app(OrderPlacer::class)->place($cart->fresh(), [
            'customer_type' => 'person', 'name' => 'Ana Test', 'email' => $email, 'phone' => '0752 000 000',
            'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'country' => 'RO'],
            'site' => ['address' => 'Teren test nr. 5', 'locality' => 'Brașov', 'country' => 'RO', 'placement' => 'piles'],
            'payment_choice' => 'deposit', 'terms_version_id' => TermsVersion::current('shop_terms', 'ro')?->id, 'price_hash' => $totals->priceHash,
        ], 'ro');
    }

    /** Nicio sumă convertită: prețul nu apare în lei, avansul nu apare în euro, nu există curs. */
    private function assertNoConvertedAmount(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('/(14\.000|2\.940|16\.940)(,00)?\s*(lei|RON)/u', $html);
        $this->assertDoesNotMatchRegularExpression('/5\.000(,00)?\s*(EUR|€)/u', $html);
        foreach (['la cursul', 'Curs aplicat', 'Sold după această plată'] as $word) {
            $this->assertStringNotContainsString($word, $html);
        }
        // restul nu are nicio cifră: nici diferența în lei, nici în euro
        $this->assertDoesNotMatchRegularExpression('/Restul de plată[^<]*<\/d[td]>\s*<dd[^>]*>[^<]*\d/u', $html);
    }

    public function test_seeder_sets_fixed_ron_deposit_and_open_ended_reservation_without_inventing_a_bank_account(): void
    {
        $sku = $this->sku;
        $this->assertSame(['fixed', 500000, 'RON'], [$sku->deposit_type, $sku->deposit_fixed_minor, $sku->deposit_currency]);
        $this->assertTrue($sku->reservation_no_expiry);
        $this->assertNull($sku->reservation_hours);
        $this->assertNull($sku->payment_currency);
        $price = app(SkuPricing::class)->confirmedPrice($sku);
        $this->assertSame([1400000, 'EUR', 'excluded'], [$price->amount_minor, $price->currency, $price->vat_mode]);
        $this->assertSame(0, BankAccount::count());
        $this->assertSame(0, FxRule::count());

        // fără cont în RON și fără termeni aprobați: pagina rămâne pe cerere și NU promite plata online
        $this->assertSame(['bank_account_missing', 'terms_missing'], array_keys(app(SkuReadiness::class)->transferBlockers($sku, 'ro')));
        $this->get('/tiny-house-22/')->assertOk()->assertSee("14.000\u{00A0}€")->assertDontSee('Cum rezerv?')->assertDontSee('5.000')
            ->assertDontSee('Comandă cu transfer bancar');

        // a doua rulare nu suprascrie o regulă schimbată din admin
        $sku->forceFill(['deposit_fixed_minor' => 700000])->save();
        $this->seed(Tiny22LaunchSeeder::class);
        $this->assertSame(700000, $this->sku->fresh()->deposit_fixed_minor);
    }

    public function test_only_a_eur_account_keeps_the_transfer_blocked_with_a_clear_reason(): void
    {
        $this->approveTerms();
        $this->bank('EUR');
        $blockers = app(SkuReadiness::class)->transferBlockers($this->sku, 'ro');
        $this->assertSame(['bank_account_missing'], array_keys($blockers));
        $this->assertSame('Nu există un cont bancar activ și aprobat în RON.', $blockers['bank_account_missing']);
        $this->assertSame('info', app(SkuReadiness::class)->mode($this->sku, 'ro'));
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/tiny-house-22/#informare');
        $this->assertSame(0, Order::count());

        $this->bank('RON');
        $this->assertSame('sales', app(SkuReadiness::class)->mode($this->sku->fresh(), 'ro'));
    }

    public function test_checkout_asks_5000_lei_now_and_shows_the_total_in_eur_without_any_converted_amount(): void
    {
        $this->sellable();
        $this->assertSame(0, FxRule::count(), 'nu este nevoie de nicio regulă de curs');

        $page = $this->get('/tiny-house-22/')->assertOk()->assertSee('Comandă cu transfer bancar')->assertSee('Cum rezerv?')
            ->assertSee('virezi avansul de 5.000 lei prin transfer bancar')->getContent();
        $this->assertStringNotContainsString('ore de la plasare', $page);

        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/finalizare-comanda/');
        $html = $this->get('/finalizare-comanda/')->assertOk()
            ->assertSee('14.000 EUR')->assertSee('TVA (21%)')->assertSee('2.940 EUR')->assertSee('16.940 EUR')
            ->assertSee('De virat acum')->assertSee('5.000,00 lei')
            ->assertSee('Restul de plată se achită conform contractului, după scăderea avansului.')
            ->assertSee('Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar după ce te contactăm.')
            ->assertDontSee('Integral')->assertDontSee('ore de la plasare')->getContent();
        $this->assertNoConvertedAmount($html);

        preg_match('/name="price_hash" value="([a-f0-9]{64})"/', $html, $h);
        preg_match('/name="terms_version_id" value="(\d+)"/', $html, $t);
        preg_match('/name="idempotency_key" value="([a-f0-9]+)"/', $html, $k);
        $form = [
            'customer_type' => 'person', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0752 000 000',
            'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'country' => 'RO'],
            'site' => ['address' => 'Teren test nr. 5', 'locality' => 'Brașov', 'country' => 'RO', 'placement' => 'chassis'],
            'terms_accepted' => '1', 'terms_version_id' => $t[1], 'price_hash' => $h[1], 'idempotency_key' => $k[1],
        ];
        // plata integrală prin comandă nu există în acest mod
        $this->from('/finalizare-comanda/')->post('/finalizare-comanda/', $form + ['payment_choice' => 'full'])->assertRedirect();
        $this->assertSame(0, Order::count());
        $this->post('/finalizare-comanda/', $form + ['payment_choice' => 'deposit'])->assertRedirect();

        $order = Order::sole();
        [$net, $vat, $gross] = app(PricingService::class)->vat(Money::of(1400000, 'EUR'), 'excluded', (int) Settings::get('pricing.default_vat_rate_bp'));
        $this->assertSame([1400000, 294000, 1694000], [$net->minor, $vat->minor, $gross->minor]);
        // totalul rămâne în EUR; registrul comenzii ține numai avansul, în RON
        $this->assertSame(['EUR', 1694000], [$order->price_currency, $order->total_price_minor]);
        $this->assertSame([1400000, 294000], [$order->price_snapshot['net_minor'], $order->price_snapshot['vat_minor']]);
        $this->assertSame(['RON', 500000, 500000, 'contract', 'deposit'], [$order->currency, $order->total_minor, $order->deposit_minor, $order->balance_mode, $order->payment_choice]);
        $this->assertNull($order->fx_snapshot);
        $this->assertSame('RON', $order->bank_snapshot['currency']);
        $this->assertNull($order->reserved_until);
        $this->assertNull($order->reservation->expires_at);
        $this->assertSame([['deposit', 500000, 'RON', null]], $order->installments->map(fn ($i) => [$i->kind, $i->amount_minor, $i->currency, $i->due_at])->all());

        // pagina comenzii: avansul în lei, totalul în EUR, restul fără cifră, fără scadență
        $view = $this->get($order->accessPath())->assertOk()
            ->assertSee('5.000,00 lei')->assertSee('RO49 AAAA')->assertSee('16.940,00 EUR')->assertSee('14.000,00 EUR')->assertSee('2.940,00 EUR')
            ->assertSee(self::REST)->assertSee('Conform contractului, după scăderea avansului')
            ->assertSee('Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar după ce te contactăm.')
            ->assertDontSee('Scadența')->assertDontSee('până la scadență')->getContent();
        $this->assertNoConvertedAmount($view);

        // e-mailul de plasare: aceleași sume din snapshot, fără termen-limită
        $msg = OutboxMessage::where('type', 'order.placed_client')->sole();
        $this->assertSame('contract', $msg->payload['amounts']['balance_mode']);
        $this->assertNull($msg->payload['amounts']['reserved_until']);
        $mail = (new OutboxMail($msg))->render();
        foreach (['5.000,00 lei', '16.940,00 EUR', self::REST, 'Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar după ce te contactăm.'] as $text) {
            $this->assertStringContainsString($text, $mail);
        }
        foreach (['Scadența', 'scadență', 'expiră', 'ora României', 'Sold după această plată'] as $text) {
            $this->assertStringNotContainsString($text, $mail);
        }
        $this->assertNoConvertedAmount($mail);
        $internal = (new OutboxMail(OutboxMessage::where('type', 'order.placed_internal')->firstOrFail()))->render();
        $this->assertStringContainsString('Rezervare fără termen', $internal);
        $this->assertStringContainsString('16.940,00 EUR', $internal);
    }

    public function test_confirming_the_ron_deposit_makes_the_order_firm_and_counts_the_launch_contract(): void
    {
        $this->sellable();
        $order = $this->order();
        $ledger = app(PaymentLedger::class);
        $launch = app(LaunchOffer::class);
        $this->assertSame([0, 1], [$launch->confirmed($this->sku->fresh()), $launch->held($this->sku->fresh())]);

        // registrul este în RON: o sumă în EUR nu se înregistrează (nu se compară și nu se scad monede diferite)
        try {
            $ledger->record($order, $this->finance, Money::of(1694000, 'EUR'), now(), 'EXTRAS-EUR-1');
            $this->fail('Registrul comenzii este în RON.');
        } catch (ShopException $e) {
            $this->assertSame('currency_mismatch', $e->reason);
        }

        $ledger->record($order, $this->finance, Money::of(500000, 'RON'), now(), 'EXTRAS-RON-1');
        $order = $order->fresh();
        $this->assertSame(['deposit_paid', 'confirmed', 500000], [$order->financial_status, $order->fulfillment_status, $order->paid_minor]);
        $this->assertSame('converted', $order->reservation->status);
        $this->assertSame([1, 0], [$launch->confirmed($this->sku->fresh()), $launch->held($this->sku->fresh())]);
        $this->assertSame(1, $this->sku->fresh()->stock_qty);

        $view = $this->get($order->accessPath())->assertOk()->assertSee('Avans încasat')->assertSee('Avansul este încasat și confirmat.')
            ->assertSee('16.940,00 EUR')->assertDontSee('Plătită integral')->assertDontSee('Datele pentru transfer bancar')->getContent();
        $this->assertNoConvertedAmount($view);
        $mail = (new OutboxMail(OutboxMessage::where('type', 'order.payment_confirmed')->sole()))->render();
        $this->assertStringContainsString('5.000', $mail);
        $this->assertStringContainsString(self::REST, $mail);
        $this->assertNoConvertedAmount($mail);
    }

    public function test_unpaid_order_never_expires_and_manual_cancel_releases_stock_and_the_launch_slot(): void
    {
        $this->sellable();
        $this->sku->forceFill(['launch_offline_contracts' => 9])->save(); // a rămas un singur loc la prețul de lansare
        $order = $this->order();
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        $this->assertFalse(app(LaunchOffer::class)->available($this->sku->fresh()));
        $this->assertFalse($order->isStaleUnpaid());

        $this->travel(400)->days();
        $this->artisan('shop:expire-reservations')->assertSuccessful();
        $this->assertSame(0, app(OrderLifecycle::class)->expireDue());
        $order = $order->fresh();
        $this->assertSame(['reserved', 'awaiting_payment'], [$order->fulfillment_status, $order->financial_status]);
        $this->assertSame('active', $order->reservation->status);
        $this->assertSame(1, $this->sku->fresh()->stock_qty, 'stocul rămâne ținut');
        $this->assertFalse(app(LaunchOffer::class)->available($this->sku->fresh()), 'locul de lansare rămâne ținut');
        $this->assertSame(0, OutboxMessage::where('type', 'order.reservation_expired')->count());
        $this->get($order->accessPath())->assertOk()->assertSee('5.000,00 lei')->assertDontSee('Rezervarea a expirat');

        // în admin: evidențiată ca neplătită de peste 7 zile
        $this->assertTrue($order->isStaleUnpaid());
        $this->assertSame([$order->id], Order::staleUnpaid()->pluck('id')->all());

        // anularea manuală eliberează stocul și locul la prețul de lansare
        app(OrderLifecycle::class)->cancel($order, $this->admin, 'clientul nu a mai răspuns');
        $this->assertSame(2, $this->sku->fresh()->stock_qty);
        $this->assertTrue(app(LaunchOffer::class)->available($this->sku->fresh()));
        $this->assertSame('released', StockReservation::where('order_id', $order->id)->sole()->status);
        $this->assertSame(0, Order::staleUnpaid()->count());
        $this->assertFalse($order->fresh()->isStaleUnpaid());
    }

    public function test_orders_with_a_deadline_are_still_highlighted_only_after_seven_days_and_recent_ones_are_not(): void
    {
        $this->sellable();
        $order = $this->order();
        $this->travel(6)->days();
        $this->assertSame(0, Order::staleUnpaid()->count());
        $this->travel(2)->days();
        $this->assertSame(1, Order::staleUnpaid()->count());
        app(PaymentLedger::class)->record($order, $this->finance, Money::of(500000, 'RON'), now(), 'EXTRAS-RON-2');
        $this->assertSame(0, Order::staleUnpaid()->count(), 'o comandă cu avansul confirmat nu mai este „neplătită”');
    }

    public function test_null_reservation_hours_without_the_explicit_no_expiry_mode_stays_blocked(): void
    {
        $this->sellable();
        $this->assertSame([], app(SkuReadiness::class)->transferBlockers($this->sku, 'ro'));

        // același produs fără modul explicit: NULL nu este „fără termen”, este „neconfigurat”
        $this->sku->forceFill(['reservation_no_expiry' => false, 'reservation_hours' => null])->save();
        $this->assertSame(['reservation_hours_missing'], array_keys(app(SkuReadiness::class)->transferBlockers($this->sku->fresh(), 'ro')));
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/tiny-house-22/#informare');
        $this->assertSame(0, Order::count());

        // un alt SKU, creat cu valorile implicite ale coloanelor: modul nou este oprit și comanda rămâne blocată
        $item = $this->sku->item->replicate();
        $item->forceFill(['code' => 'alt-produs-test', 'slug' => 'alt-produs-test', 'source_key' => 'test:alt-produs', 'sku' => 'ALT-TEST', 'path_ro' => null])->save();
        $other = $this->sku->replicate(['code', 'reservation_no_expiry', 'deposit_currency']);
        $other->code = 'alt-produs-test';
        $other->catalog_item_id = $item->id;
        $other->reservation_hours = null;
        $other->save();
        $other = $other->fresh();
        $this->assertFalse($other->reservation_no_expiry);
        $this->assertNull($other->deposit_currency);
        $this->assertArrayHasKey('reservation_hours_missing', app(SkuReadiness::class)->transferBlockers($other, 'ro'));
    }

    public function test_same_currency_fixed_deposit_keeps_the_classic_behaviour(): void
    {
        // avans fix în moneda prețului: există rest calculat (aceeași monedă), termen de rezervare și cont în EUR
        $this->approveTerms();
        $this->bank('EUR');
        $this->sku->forceFill(['deposit_fixed_minor' => 200000, 'deposit_currency' => 'EUR', 'reservation_no_expiry' => false, 'reservation_hours' => 48])->save();
        $order = $this->order();
        $this->assertSame(['EUR', 1694000, 200000, 'ledger'], [$order->currency, $order->total_minor, $order->deposit_minor, $order->balance_mode]);
        $this->assertNotNull($order->reserved_until);
        $this->assertSame(2, $order->installments()->count());
        $this->get($order->accessPath())->assertOk()->assertSee('Scadența')->assertSee('Sold după această plată')->assertDontSee(self::REST);
    }
}
