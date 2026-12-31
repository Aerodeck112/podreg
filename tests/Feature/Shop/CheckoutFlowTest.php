<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\ShopException;
use App\Mail\OutboxMail;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Price;
use App\Models\Shop\Campaign;
use App\Models\Shop\Cart;
use App\Models\Shop\Order;
use App\Models\Shop\ShopEvent;
use App\Models\Shop\StockReservation;
use App\Models\Shop\TermsVersion;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;

/** Coș + checkout fără cont, ambele moduri de plată, recalcul pe server, creare atomică, idempotență. */
class CheckoutFlowTest extends ShopTestCase
{
    private function form(array $over = []): array
    {
        return array_replace_recursive([
            'customer_type' => 'person', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0752 000 000',
            'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'country' => 'RO'],
            'site' => ['address' => 'Teren test nr. 5'],
            'payment_choice' => 'deposit', 'terms_accepted' => '1', 'idempotency_key' => 'idem-12345678',
        ], $over);
    }

    /** Parcurge prin HTTP: pagina → verificare livrare → coș → checkout; întoarce câmpurile ascunse generate de server. */
    private function browseToCheckout(): array
    {
        $this->get('/tiny-house-22/')->assertOk()->assertSee('Comandă acum')->assertSee('100.000 lei')->assertSee('TVA inclus');
        $this->post('/tiny-house-22/livrare/', ['country' => 'RO', 'locality' => 'Răstolița', 'postal_code' => '547535', 'access' => 'ok', 'ground' => 'ready'])
            ->assertRedirect('/tiny-house-22/livrare/#rezultat');
        $this->get('/tiny-house-22/livrare/')->assertOk()->assertSee('Cost la destinație')->assertSee('Transport')->assertSee('Macara')->assertSee('Total');
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/finalizare-comanda/');
        $html = $this->get('/finalizare-comanda/')->assertOk()->assertSee('Comandă cu obligație de plată')->assertSee('Avans')->assertSee('5.000 lei')->assertSee('Integral')->getContent();
        preg_match('/name="price_hash" value="([a-f0-9]{64})"/', $html, $h);
        preg_match('/name="terms_version_id" value="(\d+)"/', $html, $t);

        return ['price_hash' => $h[1], 'terms_version_id' => $t[1]];
    }

    public function test_deposit_order_is_created_atomically_with_snapshot_lead_installments_and_notifications(): void
    {
        $this->makeSellable();
        $hidden = $this->browseToCheckout();

        $res = $this->post('/finalizare-comanda/', $this->form($hidden));
        $order = Order::first();
        $this->assertNotNull($order);
        $res->assertRedirect($order->accessPath());
        $this->assertSame($order->accessPath(), $res->headers->get('Location')); // cu bara finală, fără salt suplimentar

        $this->assertMatchesRegularExpression('/^CMD-\d{4}-00001$/', $order->number);
        $this->assertSame($order->number, $order->payment_reference);
        $this->assertSame(10000000, $order->total_minor);
        $this->assertSame(500000, $order->deposit_minor);
        $this->assertSame(0, $order->paid_minor);
        $this->assertSame('RON', $order->currency);
        $this->assertSame('awaiting_payment', $order->financial_status);
        $this->assertSame('reserved', $order->fulfillment_status);
        $this->assertEqualsWithDelta(72 * 3600, now()->diffInSeconds($order->reserved_until), 5);

        // snapshot complet: produs + preț + livrare + termeni + cont bancar
        $this->assertSame('tiny-house-22', $order->product_snapshot['sku_code']);
        $this->assertSame(10000000, $order->price_snapshot['gross_minor']);
        $this->assertSame('included', $order->price_snapshot['vat_mode']);
        $this->assertSame('Răstolița', $order->delivery_snapshot['locality']);
        $this->assertSame(1, $order->terms_snapshot['version']);
        $this->assertSame('RO49AAAA1B31007593840000', $order->bank_snapshot['iban']);
        $this->assertSame('TEST BENEFICIAR SRL', $order->bank_snapshot['beneficiary']);
        $this->assertSame('Răstolița', $order->site['locality']); // din verificarea livrării, nu din formular

        // tranșe: avans + rest
        $inst = $order->installments;
        $this->assertSame(['deposit', 'balance'], $inst->pluck('kind')->all());
        $this->assertSame([500000, 9500000], $inst->pluck('amount_minor')->all());

        // stoc rezervat
        $this->assertSame(0, $this->sku->fresh()->stock_qty);
        $this->assertSame('active', StockReservation::first()->status);

        // lead în CRM, cu sursa checkout, la om indiferent de scor
        $lead = $order->lead;
        $this->assertSame('checkout', $lead->source);
        $this->assertTrue($lead->needs_human);
        $this->assertSame(10000000, $lead->estimate_total_minor);
        $this->assertSame(1, Lead::count());

        // notificări prin outbox: client + responsabil
        $client = OutboxMessage::where('type', 'order.placed_client')->get();
        $this->assertCount(1, $client);
        $this->assertSame('ana@example.test', $client[0]->recipient);
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'order.placed_internal')->count());
        $this->assertSame(0, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        $html = (new OutboxMail($client[0]))->render();
        foreach (['TEST BENEFICIAR SRL', 'BANCA TEST', 'RO49 AAAA 1B31 0075 9384 0000', '5.000,00 lei', $order->number, '95.000,00 lei', $order->accessToken()] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString($order->number, (new OutboxMail($client[0]))->envelope()->subject);

        // evenimente server-side, fără date personale; comandă în așteptare ≠ venit
        $this->assertSame(['delivery_check', 'add_to_cart', 'begin_checkout', 'order_placed'], ShopEvent::orderBy('id')->pluck('name')->all());
        $placed = ShopEvent::where('name', 'order_placed')->first();
        $this->assertFalse($placed->is_revenue);
        $this->assertStringNotContainsString('ana@example.test', json_encode(ShopEvent::all()->toArray()));
        $this->assertSame(ShopEvent::count(), ShopEvent::distinct('event_id')->count());
    }

    public function test_full_payment_order(): void
    {
        $this->makeSellable();
        $hidden = $this->browseToCheckout();
        $this->post('/finalizare-comanda/', $this->form($hidden + ['payment_choice' => 'full', 'customer_type' => 'company', 'company_name' => 'Firma Test SRL', 'company_tax_id' => 'RO123']));
        $order = Order::first();

        $this->assertSame('full', $order->payment_choice);
        $this->assertSame(10000000, $order->deposit_minor);
        $this->assertSame(['full'], $order->installments->pluck('kind')->all());
        $this->assertSame('company', $order->customer_type);
        $this->assertSame('Firma Test SRL', $order->customer['company_name']);
        $this->assertSame('company', $order->contact->type);
    }

    public function test_percent_deposit_and_full_only_rules(): void
    {
        $this->makeSellable(sku: ['deposit_type' => 'percent', 'deposit_fixed_minor' => null, 'deposit_percent_bp' => 2000]);
        $o = $this->placeOrder();
        $this->assertSame(2000000, $o->deposit_minor);
        $this->assertSame([2000000, 8000000], $o->installments->pluck('amount_minor')->all());

        $this->sku = $this->sku->fresh();
        $this->sku->forceFill(['deposit_type' => 'none', 'stock_qty' => 1])->save();
        $cart = $this->cart();
        try {
            app(OrderPlacer::class)->place($cart, $this->checkoutData($cart, ['payment_choice' => 'deposit']), 'ro');
            $this->fail('Avansul nu e disponibil când regula este „doar integral”.');
        } catch (ShopException $e) {
            $this->assertSame('payment_choice_invalid', $e->reason);
        }
        $this->assertSame(1, $this->sku->fresh()->stock_qty); // refuzul nu consumă stoc
    }

    public function test_validation_requires_terms_and_company_fields_and_keeps_state(): void
    {
        $this->makeSellable();
        $hidden = $this->browseToCheckout();
        $this->from('/finalizare-comanda/')->post('/finalizare-comanda/', $this->form($hidden + ['terms_accepted' => '', 'customer_type' => 'company', 'email' => 'nu-e-email']))
            ->assertRedirect('/finalizare-comanda/'); // (fără aserțiuni pe sesiune aici: ar reporni sesiunea de test înaintea paginii următoare)
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $this->sku->fresh()->stock_qty);
        $this->get('/finalizare-comanda/')->assertOk()->assertSee('value="Ana Test"', false)->assertSee('Pentru a plasa comanda trebuie să accepți termenii')
            ->assertSee('aria-describedby=company_name-e', false)->assertSee('aria-describedby=company_tax_id-e', false)->assertSee('aria-describedby=email-e', false)
            ->assertSee('name="terms_accepted" value="1" required  aria-invalid="true" aria-describedby="err-terms-accepted"', false) // QA m10
            ->assertSee('<p class="shop-err" id="err-terms-accepted">', false)
            ->assertDontSee('validation.');
    }

    public function test_client_cannot_send_prices_and_changed_price_requires_reconfirmation(): void
    {
        $this->makeSellable();
        $hidden = $this->browseToCheckout();

        // prețul se schimbă (versiune nouă aprobată) după ce clientul a văzut rezumatul
        Price::where('priceable_type', $this->sku->getMorphClass())->update(['approval_status' => 'retired']);
        $this->price(['version' => 2, 'amount_minor' => 11000000]);

        $this->post('/finalizare-comanda/', $this->form($hidden + ['total_minor' => 1, 'deposit_minor' => 1, 'amount' => '1']))
            ->assertRedirect('/finalizare-comanda/#rezumat')->assertSessionHas('shop_reconfirm');
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $this->sku->fresh()->stock_qty);

        // după reconfirmare (hash nou), comanda se creează cu prețul serverului
        $html = $this->get('/finalizare-comanda/')->assertOk()->assertSee('110.000 lei')->assertSee('value="Ana Test"', false)->getContent();
        preg_match('/name="price_hash" value="([a-f0-9]{64})"/', $html, $h);
        $this->post('/finalizare-comanda/', $this->form(['price_hash' => $h[1], 'terms_version_id' => $hidden['terms_version_id'], 'idempotency_key' => 'idem-87654321', 'total_minor' => 1]));
        $this->assertSame(11000000, Order::first()->total_minor);
    }

    public function test_new_terms_version_requires_reconfirmation_and_accepted_version_is_saved(): void
    {
        $this->makeSellable();
        $hidden = $this->browseToCheckout();
        $v2 = TermsVersion::create(['code' => 'shop_terms', 'version' => 2, 'locale' => 'ro', 'title' => 'Termeni TEST v2', 'body' => 'Text nou.', 'status' => 'approved', 'approved_at' => now()]);
        $this->post('/finalizare-comanda/', $this->form($hidden))->assertSessionHas('shop_reconfirm');
        $this->assertSame(0, Order::count());

        $this->post('/finalizare-comanda/', $this->form(['terms_version_id' => $v2->id] + $hidden));
        $order = Order::first();
        $this->assertSame($v2->id, $order->terms_version_id);
        $this->assertSame(2, $order->terms_snapshot['version']);
        $this->assertSame(hash('sha256', 'Text nou.'), $order->terms_snapshot['body_sha256']);
    }

    public function test_double_click_creates_a_single_order(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 3]);
        $hidden = $this->browseToCheckout();
        $first = $this->post('/finalizare-comanda/', $this->form($hidden));
        $second = $this->post('/finalizare-comanda/', $this->form($hidden));

        $this->assertSame(1, Order::count());
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $this->assertSame(2, $this->sku->fresh()->stock_qty);
        $this->assertSame(1, Lead::where('source', 'checkout')->count());
        $this->assertSame(1, OutboxMessage::where('type', 'order.placed_client')->count());
        $this->assertSame(1, ShopEvent::where('name', 'order_placed')->count());
    }

    public function test_abandoned_anonymous_cart_is_not_a_lead(): void
    {
        $this->makeSellable();
        $this->browseToCheckout();
        $this->assertSame(0, Lead::count());
        $cart = Cart::first();
        $this->assertNull($cart->lead_id);
        $this->assertStringNotContainsString('@', json_encode($cart->toArray()));

        $cart->forceFill(['last_activity_at' => now()->subDays(8)])->save();
        $this->artisan('shop:housekeeping')->assertSuccessful();
        $this->assertSame('abandoned', $cart->fresh()->status);
        $this->assertSame(0, Lead::count());
    }

    public function test_campaign_popup_is_never_rendered_on_checkout_cart_order_or_product_pages(): void
    {
        $this->makeSellable();
        Campaign::where('code', 'tiny22')->update(['is_enabled' => true, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        // pe o pagină obișnuită apare
        $req = Request::create('/o-pagina-oarecare/');
        $req->setRouteResolver(fn () => (new RoutingRoute('GET', '/{path}', []))->name('ro.catchall'));
        $this->app->instance('request', $req);
        $html = view('shop.partials.campaign')->render();
        $this->assertStringContainsString('id="t22-campaign"', $html);
        $this->assertStringContainsString('data-t22-dialog', $html);
        $this->assertStringContainsString('data-t22-close', $html);
        $this->assertStringContainsString('Vezi casa de 22 m²', $html);
        $this->assertStringContainsString('100.000 lei', $html); // preț publicabil
        $this->assertStringNotContainsString('data-t22-card', $html); // A/B oprit → fără varianta „card”

        // la checkout, coș, livrare, produs și pe pagina comenzii NU apare
        $hidden = $this->browseToCheckout();
        foreach (['/finalizare-comanda/', '/cos/', '/tiny-house-22/', '/tiny-house-22/livrare/'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('t22-campaign', false)->assertDontSee('data-t22-dialog', false);
        }
        $this->post('/finalizare-comanda/', $this->form($hidden));
        $this->get(Order::first()->accessPath())->assertOk()->assertDontSee('t22-campaign', false);

        // și decizia de server, independent de layout
        $gate = app(CampaignGate::class);
        foreach (['ro.shop.checkout', 'ro.shop.cart', 'ro.shop.order', 'ro.shop.campaign', 'en.shop.checkout', 'filament.admin.pages.dashboard'] as $name) {
            $req = Request::create('/x');
            $req->setRouteResolver(fn () => (new RoutingRoute('GET', '/x', []))->name($name));
            $this->assertNull($gate->surface($req), $name);
        }
    }

    /**
     * QA M7 (partea verificabilă fără browser; comportamentul la 390 px este acoperit de `tests/qa/popup.js`, cu aserțiuni):
     * închidere cu buton de 44 px și Escape, închiderea reținută în sessionStorage, nimic persistent fără acord,
     * retragere din fața formularelor și a câmpului activ, butonul de chat ridicat deasupra panoului.
     */
    public function test_campaign_popup_assets_close_remember_and_keep_clear_of_forms_and_chat(): void
    {
        $js = file_get_contents(public_path('shop-assets/campaign.js'));
        $css = file_get_contents(public_path('shop-assets/shop.css'));
        $this->assertStringContainsString("SS_CLOSED = 'podreg_t22_closed'", $js);
        $this->assertMatchesRegularExpression('/sessionStorage\.setItem\(SS_CLOSED/', $js);
        $this->assertStringContainsString("if (window.PodregConsent && window.PodregConsent.has('preferences')) ls(LS_CLOSED", $js); // 7 zile numai cu acord
        $this->assertStringContainsString("document.addEventListener('keydown', onKey, true)", $js); // Escape și cu focusul în pagină
        $this->assertStringContainsString("e.key === 'Escape'", $js);
        $this->assertStringContainsString('[data-lead-form]', $js);
        $this->assertStringContainsString('formDirty', $js);
        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString('html.t22-open .pchat .pchat__fab', $css);
        $this->assertSame(1, preg_match('/document\.cookie\s*=/', $js, $m, PREG_OFFSET_CAPTURE)); // singurul cookie: varianta A/B…
        $this->assertStringContainsString("consent('", substr($js, max(0, $m[0][1] - 400), 400)); // …și numai cu acord
    }
}
