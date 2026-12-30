<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\OrderLifecycle;
use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\PaymentLedger;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\SkuReadiness;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Shop\Order;
use App\Models\Shop\PaymentException;
use App\Models\Shop\StockReservation;
use App\Support\Money;
use Mockery;

/** Rezervare temporară, expirare cu eliberare de stoc, anulare, plată după expirare, ultima unitate. */
class ReservationTest extends ShopTestCase
{
    public function test_cancellation_releases_stock(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $this->assertSame(0, $this->sku->fresh()->stock_qty);

        try {
            app(OrderLifecycle::class)->cancel($order, $this->finance, 'test');
            $this->fail('Financiarul nu anulează comenzi.');
        } catch (ShopException $e) {
            $this->assertSame('forbidden', $e->reason);
        }
        app(OrderLifecycle::class)->cancel($order, $this->admin, 'Clientul a renunțat');
        $order->refresh();
        $this->assertSame('cancelled', $order->fulfillment_status);
        $this->assertSame('cancelled', $order->financial_status);
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        $this->assertSame('released', StockReservation::first()->status);
        $this->assertSame(1, OutboxMessage::where('type', 'order.cancelled')->count());

        // a doua anulare nu mai eliberează stoc
        try {
            app(OrderLifecycle::class)->cancel($order, $this->admin, 'din nou');
        } catch (ShopException) {
        }
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        // unitatea eliberată poate fi comandată din nou
        $this->assertNotNull($this->placeOrder());
    }

    public function test_cancelling_a_confirmed_order_releases_stock_and_keeps_collected_money_for_refund(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        app(PaymentLedger::class)->record($order, $this->finance, Money::of(500000, 'RON'), now(), 'REF-1');
        app(OrderLifecycle::class)->cancel($order->fresh(), $this->admin, 'Renunțare după avans');
        $order->refresh();
        $this->assertSame('cancelled', $order->fulfillment_status);
        $this->assertSame('partially_paid', $order->financial_status); // banii rămân în registru până la restituire
        $this->assertSame(500000, $order->paid_minor);
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        $this->assertSame(1, PaymentException::where('status', 'open')->count());
    }

    public function test_expired_reservation_job_releases_stock_once(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $this->artisan('shop:expire-reservations')->assertSuccessful();
        $this->assertSame('reserved', $order->fresh()->fulfillment_status); // încă în termen

        $this->travel(73)->hours();
        $this->artisan('shop:expire-reservations')->assertSuccessful();
        $this->artisan('shop:expire-reservations')->assertSuccessful(); // idempotent
        $order->refresh();
        $this->assertSame('expired', $order->fulfillment_status);
        $this->assertSame('awaiting_payment', $order->financial_status);
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        $this->assertSame('expired', $order->reservation->status);
        $this->assertSame(1, OutboxMessage::where('type', 'order.reservation_expired')->count());
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'order.reservation_expired_internal')->count());

        $this->get($order->accessPath())->assertOk()->assertSee('Rezervarea a expirat.')->assertDontSee('Datele pentru transfer bancar');
        $this->get($order->accessPath('instructiuni-plata.pdf'))->assertStatus(410);
    }

    public function test_confirmed_reservation_does_not_expire(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        app(PaymentLedger::class)->record($order, $this->finance, Money::of(500000, 'RON'), now(), 'REF-1');
        $this->travel(30)->days();
        $this->assertSame(0, app(OrderLifecycle::class)->expireDue());
        $this->assertSame('confirmed', $order->fresh()->fulfillment_status);
        $this->assertSame(0, $this->sku->fresh()->stock_qty);
    }

    public function test_payment_arriving_after_expiry_opens_an_exception_for_stock_verification(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $this->travel(73)->hours();
        app(OrderLifecycle::class)->expireDue();

        // între timp altcineva comandă ultima unitate
        $other = $this->placeOrder(['email' => 'altul@example.test']);
        $this->assertSame(0, $this->sku->fresh()->stock_qty);

        app(PaymentLedger::class)->record($order->fresh(), $this->finance, Money::of(500000, 'RON'), now(), 'REF-LATE');
        $order->refresh();
        $this->assertSame(500000, $order->paid_minor);          // banii sunt în registru
        $this->assertSame('partially_paid', $order->financial_status);
        $this->assertSame('expired', $order->fulfillment_status); // dar comanda NU se confirmă automat
        $ex = PaymentException::where('order_id', $order->id)->first();
        $this->assertSame('late_payment', $ex->kind);
        $this->assertSame('open', $ex->status);
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'order.exception_internal')->count());

        // fără stoc: realocarea e refuzată
        try {
            app(OrderLifecycle::class)->resolveException($ex, $this->admin, 'reassign');
            $this->fail('Fără stoc nu se realocă.');
        } catch (ShopException $e) {
            $this->assertSame('out_of_stock', $e->reason);
        }
        $this->assertSame('open', $ex->fresh()->status);

        // cealaltă comandă se anulează → există stoc → realocare și confirmare
        app(OrderLifecycle::class)->cancel($other, $this->admin, 'test');
        app(OrderLifecycle::class)->resolveException($ex->fresh(), $this->admin, 'reassign', 'Stoc verificat');
        $this->assertSame('confirmed', $order->fresh()->fulfillment_status);
        $this->assertSame('resolved', $ex->fresh()->status);
        $this->assertSame('stock_reassigned', $ex->fresh()->resolution);
        $this->assertSame(0, $this->sku->fresh()->stock_qty);
    }

    public function test_last_unit_two_simultaneous_orders_one_succeeds_the_other_gets_a_clear_message(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 1]);
        $cartA = $this->cart();
        $cartB = $this->cart();
        $dataA = $this->checkoutData($cartA, ['email' => 'a@example.test']);
        $dataB = $this->checkoutData($cartB, ['email' => 'b@example.test']);

        // simultan: ambele cereri au trecut de verificările prealabile când stocul era încă 1
        $real = app(SkuReadiness::class);
        $stale = Mockery::mock($real)->makePartial();
        $stale->shouldReceive('transferBlockers')->andReturn([]);
        $this->app->instance(SkuReadiness::class, $stale);
        $placer = app(OrderPlacer::class);

        $first = $placer->place($cartA, $dataA, 'ro', 'sim-a');
        try {
            $placer->place($cartB, $dataB, 'ro', 'sim-b');
            $this->fail('A doua comandă pentru ultima unitate trebuia refuzată.');
        } catch (ShopException $e) {
            $this->assertSame('out_of_stock', $e->reason);
            $this->assertStringContainsString('Ultima unitate a fost rezervată de altă comandă', $e->getMessage());
        }

        $this->assertSame(1, Order::count());
        $this->assertSame($first->id, Order::first()->id);
        $this->assertSame(0, $this->sku->fresh()->stock_qty); // niciodată negativ
        $this->assertSame(1, StockReservation::count());
        // tranzacția eșuată nu lasă urme: nici lead, nici număr consumat vizibil, nici e-mail
        $this->assertSame(1, Lead::where('source', 'checkout')->count());
        $this->assertSame(1, OutboxMessage::where('type', 'order.placed_client')->count());
        $this->assertSame('open', $cartB->fresh()->status);
    }

    public function test_second_buyer_gets_a_clear_message_over_http(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 1]);
        $this->post('/tiny-house-22/livrare/', ['country' => 'RO', 'locality' => 'Răstolița', 'postal_code' => '547535', 'access' => 'ok', 'ground' => 'ready']);
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy']);
        $html = $this->get('/finalizare-comanda/')->getContent();
        preg_match('/name="price_hash" value="([a-f0-9]{64})"/', $html, $h);
        preg_match('/name="terms_version_id" value="(\d+)"/', $html, $t);

        $this->placeOrder(['email' => 'primul@example.test']); // alt client ia ultima unitate

        $this->post('/finalizare-comanda/', [
            'customer_type' => 'person', 'name' => 'Al Doilea', 'email' => 'doi@example.test', 'phone' => '0752 000 001',
            'billing' => ['street' => 'x 1', 'city' => 'y', 'county' => 'z', 'country' => 'RO'], 'site' => ['address' => 'teren'],
            'payment_choice' => 'deposit', 'terms_accepted' => '1', 'idempotency_key' => 'http-last-unit', 'price_hash' => $h[1], 'terms_version_id' => $t[1],
        ])->assertRedirect('/tiny-house-22/#informare')->assertSessionHas('shop_notice');
        $this->assertStringContainsString('Ultima unitate a fost rezervată', session('shop_notice'));
        $this->assertSame(1, Order::count());
    }

    public function test_fulfillment_statuses_are_separate_from_financial_and_follow_allowed_transitions(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $life = app(OrderLifecycle::class);
        try {
            $life->transition($order, $this->admin, 'in_production'); // rezervare neplătită → nu intră în producție
            $this->fail('Tranziție nepermisă.');
        } catch (ShopException $e) {
            $this->assertSame('invalid_transition', $e->reason);
        }
        app(PaymentLedger::class)->record($order, $this->finance, Money::of(500000, 'RON'), now(), 'REF-1');
        foreach (['in_production', 'ready', 'transport_scheduled', 'delivered', 'handed_over'] as $to) {
            $life->transition($order->fresh(), $this->admin, $to);
        }
        $order->refresh();
        $this->assertSame('handed_over', $order->fulfillment_status);
        $this->assertSame('partially_paid', $order->financial_status); // livrarea nu modifică starea financiară
        $this->assertSame(5, OutboxMessage::where('type', 'order.status_changed')->count());
        $this->expectException(ShopException::class);
        $life->cancel($order, $this->admin, 'prea târziu');
    }
}
