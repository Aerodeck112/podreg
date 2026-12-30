<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\CartService;
use App\Domain\Shop\DeliveryResolver;
use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\SkuPricing;
use App\Mail\OutboxMail;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Shop\Cart;
use App\Models\Shop\DeliveryCheck;
use App\Models\Shop\Order;

/** Verificare livrare: defalcare separată când totul e cunoscut; altfel cerere de confirmare + link de reluare, fără total final. */
class LogisticsTest extends ShopTestCase
{
    public function test_known_costs_are_shown_as_a_separate_breakdown_with_vat_computed_once(): void
    {
        $this->makeSellable(price: ['vat_mode' => 'excluded', 'vat_rate_bp' => 2100], zone: false);
        $this->zone(['transport_minor' => 150000, 'crane_minor' => 80000, 'assembly_minor' => 20000, 'vat_mode' => 'excluded', 'vat_rate_bp' => 2100]);

        $cart = $this->cart();
        $t = app(SkuPricing::class)->totals($this->sku, 1, $cart->deliveryCheck);
        $this->assertTrue($t->isComplete);
        $this->assertSame([10000000, 150000, 80000, 20000], [$t->product->minor, $t->transport->minor, $t->crane->minor, $t->assembly->minor]);
        $this->assertSame(10250000, $t->net->minor);
        $this->assertSame(2152500, $t->vat->minor); // 21% o singură dată, pe sumă
        $this->assertSame(12402500, $t->gross->minor);

        $this->post('/tiny-house-22/livrare/', ['country' => 'RO', 'locality' => 'Răstolița', 'postal_code' => '547535', 'access' => 'ok', 'ground' => 'ready']);
        $this->get('/tiny-house-22/livrare/')->assertOk()
            ->assertSeeInOrder(['Produs', 'Opțiuni', 'Transport', '1.500 lei', 'Macara', '800 lei', 'Amplasare', '200 lei', 'Subtotal fără TVA', '102.500 lei', 'TVA', '21.525 lei', 'Total', '124.025 lei'])
            ->assertDontSee('Necesită cotare');
    }

    public function test_most_specific_postal_prefix_wins(): void
    {
        $this->makeSellable(zone: false);
        $this->zone(['name' => 'RO general', 'transport_minor' => 300000]);
        $this->zone(['name' => 'Mureș', 'postal_prefix' => '54', 'transport_minor' => 50000]);
        $r = app(DeliveryResolver::class);
        $this->assertSame('Mureș', $r->zoneFor($this->sku, 'RO', '547535')->name);
        $this->assertSame('RO general', $r->zoneFor($this->sku, 'RO', '010101')->name);
        $this->assertSame('RO general', $r->zoneFor($this->sku, 'RO', null)->name);
        $this->assertNull($r->zoneFor($this->sku, 'FR', '75001'));
    }

    public function test_unknown_logistics_creates_a_crm_request_keeps_the_cart_and_never_shows_a_final_total(): void
    {
        $this->makeSellable(zone: false);
        $this->zone(['transport_minor' => null, 'crane_minor' => null]); // zonă deservită, transport necotat

        $this->post('/tiny-house-22/livrare/', ['country' => 'RO', 'locality' => 'Sat Izolat', 'postal_code' => '', 'access' => 'unknown', 'ground' => 'unknown'])
            ->assertRedirect('/tiny-house-22/livrare/#rezultat');
        $check = DeliveryCheck::first();
        $this->assertSame('needs_quote', $check->result);
        $this->assertEqualsCanonicalizing(['transport_unknown', 'crane_unknown', 'access_unknown', 'ground_unknown'], $check->reasons);
        $this->assertNull($check->transport_minor);
        $this->assertSame(0, Lead::count()); // verificarea în sine nu cere date personale și nu creează lead

        $page = $this->get('/tiny-house-22/livrare/')->assertOk()
            ->assertSee('Avem nevoie de o confirmare logistică')
            ->assertSee('Nu îți putem arăta încă un total final.')
            ->assertSee('Necesită cotare')
            ->assertSee('Cere confirmarea logistică')
            ->assertDontSee('Total la destinație')
            ->assertDontSee('Cost la destinație')
            ->assertDontSee('Comandă acum');
        $this->assertStringNotContainsString('<tfoot', $page->getContent());

        // nici checkout-ul nu e accesibil cu total incomplet
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy']);
        $this->get('/finalizare-comanda/')->assertRedirect('/tiny-house-22/livrare/');
        $cart = Cart::first();
        try {
            app(OrderPlacer::class)->place($cart, $this->checkoutData($cart), 'ro');
            $this->fail('Cu logistică necunoscută nu se creează comandă.');
        } catch (ShopException $e) {
            $this->assertSame('total_incomplete', $e->reason);
        }
        $this->assertSame(0, Order::count());

        // cererea de confirmare logistică → CRM, coșul rămâne
        $this->post('/tiny-house-22/livrare/cerere/', ['kind' => 'logistics', 'name' => 'Dan Test', 'email' => 'dan@example.test', 'phone' => '0752 111 111', 'privacy' => '1', 'idempotency_key' => 'log-12345678'])
            ->assertRedirect('/tiny-house-22/livrare/#rezultat')->assertSessionHas('shop_logistics_ref');
        $lead = Lead::first();
        $this->assertSame('logistics', $lead->source);
        $this->assertStringContainsString('Sat Izolat', $lead->message);
        $this->assertStringContainsString('Costul transportului necesită cotare', $lead->message);
        $cart->refresh();
        $this->assertSame('awaiting_logistics', $cart->status);
        $this->assertSame($lead->id, $cart->lead_id);
        $this->assertSame(1, $cart->items()->count());
        $this->assertNotNull($cart->resume_token_hash);
        $this->assertSame($lead->id, $check->fresh()->lead_id);
        $this->get('/tiny-house-22/livrare/')->assertSee('Am înregistrat cererea de confirmare logistică.')->assertSee($lead->reference);

        // vânzările nu pot introduce cotații; adminul da → link de reluare trimis clientului
        try {
            app(DeliveryResolver::class)->quote($check, $this->sales, 100000, null, null);
            $this->fail('Rolul de vânzări nu introduce cotații.');
        } catch (ShopException $e) {
            $this->assertSame('forbidden', $e->reason);
        }
        app(DeliveryResolver::class)->quote($check->fresh(), $this->admin, 250000, 90000, null, now()->addDays(10)->toDateString(), 'Macara de 40 t');
        $mail = OutboxMessage::where('type', 'order.logistics_quoted')->first();
        $this->assertSame('dan@example.test', $mail->recipient);
        $resumeUrl = app(CartService::class)->resumeUrl($cart->fresh());
        $this->assertStringContainsString('/tiny-house-22/reluare/', $resumeUrl);
        $this->assertStringContainsString($resumeUrl, (new OutboxMail($mail))->render());

        // reluare pe alt dispozitiv (fără cookie): coșul revine cu costurile confirmate și se poate comanda
        $this->forgetBrowser();
        $this->get(parse_url($resumeUrl, PHP_URL_PATH))->assertRedirect('/tiny-house-22/livrare/#rezultat');
        $cart->refresh();
        $this->assertSame('open', $cart->status);
        $t = app(SkuPricing::class)->totals($this->sku, 1, $cart->deliveryCheck);
        $this->assertTrue($t->isComplete);
        $this->assertSame(10340000, $t->gross->minor);
        $order = app(OrderPlacer::class)->place($cart, $this->checkoutData($cart), 'ro');
        $this->assertSame(10340000, $order->total_minor);
        $this->assertTrue($order->delivery_snapshot['quoted']);

        // linkul de reluare greșit nu dezvăluie nimic
        $this->get('/tiny-house-22/reluare/'.str_repeat('a', 43).'/')->assertNotFound();
    }

    public function test_i_dont_know_answers_are_accepted_and_route_to_confirmation_even_when_zone_costs_are_known(): void
    {
        $this->makeSellable();
        $this->from('/tiny-house-22/livrare/')->post('/tiny-house-22/livrare/', ['country' => 'RO', 'locality' => 'Răstolița'])
            ->assertSessionHasErrors(['access', 'ground']);
        $cart = $this->cart('unknown', 'ready');
        $this->assertSame('needs_quote', $cart->deliveryCheck->result);
        $this->assertSame(['access_unknown'], $cart->deliveryCheck->reasons);
        $this->assertFalse(app(SkuPricing::class)->totals($this->sku, 1, $cart->deliveryCheck)->isComplete);
        $this->assertNull(app(SkuPricing::class)->totals($this->sku, 1, $cart->deliveryCheck)->payable());
    }

    public function test_unknown_or_unserved_zone_and_currency_mismatch_never_produce_a_total(): void
    {
        $this->makeSellable(zone: false);
        $r = app(DeliveryResolver::class);
        $this->assertSame(['zone_unknown'], $r->check($this->sku, 'FR', 'Lyon', '69001', 'ok', 'ready')->reasons);

        $this->zone(['country' => 'BG', 'is_served' => false]);
        $c = $r->check($this->sku, 'BG', 'Sofia', '1000', 'ok', 'ready');
        $this->assertSame('not_served', $c->result);

        $this->zone(['country' => 'HU', 'currency' => 'EUR', 'transport_minor' => 10000]); // costuri în altă monedă decât prețul
        $c = $r->check($this->sku, 'HU', 'Budapesta', '1011', 'ok', 'ready');
        $this->assertSame('needs_quote', $c->result);
        $this->assertSame(['zone_currency_mismatch'], $c->reasons);
        $this->assertNull($c->transport_minor);
    }

    public function test_expired_manual_quote_is_not_usable(): void
    {
        $this->makeSellable(zone: false);
        $this->zone(['transport_minor' => null]);
        $cart = $this->cart();
        app(DeliveryResolver::class)->quote($cart->deliveryCheck, $this->admin, 100000, null, null, now()->subDay()->toDateString());
        $this->assertFalse(app(SkuPricing::class)->totals($this->sku, 1, $cart->deliveryCheck->fresh())->isComplete);
    }

    public function test_guide_pdf_is_generated(): void
    {
        $this->makeSellable();
        $res = $this->get('/tiny-house-22/ghid-amplasare.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }
}
