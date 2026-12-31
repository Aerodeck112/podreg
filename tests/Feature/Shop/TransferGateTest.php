<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\PaymentPlan;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\SkuChecklist;
use App\Domain\Shop\SkuReadiness;
use App\Models\Lead;
use App\Models\Shop\BankAccount;
use App\Models\Shop\FxRule;
use App\Models\Shop\Order;
use App\Models\Shop\TermsVersion;
use App\Support\Money;
use App\Support\Settings;
use PHPUnit\Framework\Attributes\DataProvider;

/** Fără IBAN sau preț confirmat nu se acceptă transfer: pagina funcționează ca o campanie informativă, fără încasare. */
class TransferGateTest extends ShopTestCase
{
    private function readiness(): SkuReadiness
    {
        return app(SkuReadiness::class);
    }

    public function test_activation_is_blocked_until_mandatory_checklist_points_are_validated(): void
    {
        $this->sku->forceFill(['stock_qty' => 1, 'deposit_type' => 'fixed', 'deposit_fixed_minor' => 500000, 'reservation_hours' => 72, 'content' => ['ro' => ['name' => 'TEST']]])->save();
        $this->price();
        BankAccount::create(['beneficiary' => 'TEST', 'bank_name' => 'TEST', 'iban' => 'RO49AAAA1B31007593840000', 'currency' => 'RON', 'is_active' => true, 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        TermsVersion::create(['code' => 'shop_terms', 'version' => 1, 'locale' => 'ro', 'title' => 'T', 'body' => 'x', 'status' => 'approved', 'approved_at' => now()]);

        try {
            $this->readiness()->activate($this->sku, $this->admin);
            $this->fail('Activarea trebuia blocată.');
        } catch (ShopException $e) {
            $this->assertSame('not_ready', $e->reason);
            $this->assertContains('checklist_incomplete', $e->context['blockers']);
        }
        $this->assertSame('draft', $this->sku->fresh()->status);

        $this->validateChecklist();
        $this->readiness()->activate($this->sku->fresh(), $this->admin);
        $this->assertSame('active', $this->sku->fresh()->status);

        // vânzările nu pot valida și nici activa
        $this->expectException(ShopException::class);
        $this->readiness()->activate($this->sku->fresh(), $this->sales);
    }

    public function test_informative_campaign_is_allowed_with_presentation_data_only(): void
    {
        $r = $this->readiness();
        try {
            $r->setInfoCampaign($this->sku, $this->admin, true);
            $this->fail('Campania informativă cere datele de prezentare validate.');
        } catch (ShopException $e) {
            $this->assertSame('presentation_incomplete', $e->reason);
        }
        $this->validateChecklist('presentation');
        $r->setInfoCampaign($this->sku, $this->admin, true);
        $sku = $this->sku->fresh();

        $this->assertSame('draft', $sku->status);
        $this->assertSame('info', $r->mode($sku, 'ro'));
        $this->assertFalse($r->canAcceptTransfer($sku, 'ro'));

        $this->get('/tiny-house-22/')->assertOk()
            ->assertSee('Cere informații despre casa de 22 m²')
            ->assertSee('Prețul nu este încă publicat.')
            ->assertSee('Verifică livrarea')
            ->assertDontSee('Comandă acum')
            ->assertDontSee('Adaugă în coș')
            ->assertDontSee('IBAN')
            ->assertDontSee('application/ld+json', false);

        // nicio cale spre comandă / instrucțiuni de plată
        $this->post('/cos/adauga/', ['qty' => 1, 'intent' => 'buy'])->assertRedirect('/tiny-house-22/#informare');
        $this->get('/finalizare-comanda/')->assertRedirect('/tiny-house-22/#informare');
        $this->assertSame(0, Order::count());

        // cererea de informare intră în CRM, fără încasare
        $this->post('/tiny-house-22/informare/', ['kind' => 'info', 'name' => 'Ion Test', 'email' => 'ion@example.test', 'privacy' => '1', 'idempotency_key' => 'abcdef123456'])
            ->assertRedirect('/tiny-house-22/#informare')->assertSessionHas('shop_inquiry_ref');
        $lead = Lead::first();
        $this->assertSame('tiny22_info', $lead->source);
        $this->assertSame($sku->catalog_item_id, $lead->catalog_item_id);
        $this->assertSame(0, Order::count());

        // în altă limbă pagina nu există până nu e publicată acolo
        $this->get('/en/tiny-house-22/')->assertNotFound();
    }

    public function test_b2b_route_creates_a_dedicated_request_with_its_own_source(): void
    {
        $this->makeSellable();
        $this->get('/tiny-house-22/pensiuni-comenzi-multiple/')->assertOk()->assertSee('Mai multe case, o singură discuție')
            ->assertSee('<meta name="description" content="Pentru pensiuni, campinguri', false); // QA m13
        $this->post('/tiny-house-22/informare/', ['kind' => 'b2b', 'name' => 'Pensiunea Test', 'phone' => '0752 000 000', 'units' => 4, 'privacy' => '1', 'idempotency_key' => 'b2b-12345678'])
            ->assertRedirect('/tiny-house-22/pensiuni-comenzi-multiple/#cerere');
        $lead = Lead::first();
        $this->assertSame('tiny22_b2b', $lead->source);
        $this->assertStringContainsString('Unități dorite: 4', $lead->message);
        // dublu click: aceeași cerere
        $this->post('/tiny-house-22/informare/', ['kind' => 'b2b', 'name' => 'Pensiunea Test', 'phone' => '0752 000 000', 'units' => 4, 'privacy' => '1', 'idempotency_key' => 'b2b-12345678']);
        $this->assertSame(1, Lead::count());
    }

    /** @return array<string,array{0:string,1:\Closure}> */
    public static function missingConditions(): array
    {
        return [
            'fără cont bancar (IBAN)' => ['bank_account_missing', fn (self $t) => $t->makeSellable(bank: false)],
            'fără niciun preț' => ['price_not_confirmed', fn (self $t) => $t->makeSellable(price: ['none' => true])],
            'preț neaprobat' => ['price_not_confirmed', fn (self $t) => $t->makeSellable(price: ['approval_status' => 'draft'])],
            'preț expirat' => ['price_not_confirmed', fn (self $t) => $t->makeSellable(price: ['valid_until' => now()->subDay()->toDateString()])],
            'preț ambiguu' => ['price_not_confirmed', fn (self $t) => $t->makeSellable(price: ['ambiguity' => '44,875?'])],
            'TVA necunoscut' => ['vat_unknown', fn (self $t) => $t->makeSellable(price: ['vat_mode' => 'unknown'])],
            // prețul „fără TVA” fără cotă proprie folosește cota implicită din setări; blochează numai dacă lipsește și aceea
            'TVA exclus fără cotă' => ['vat_rate_missing', function (self $t) {
                Settings::set('pricing.default_vat_rate_bp', null, 'pricing');

                return $t->makeSellable(price: ['vat_mode' => 'excluded', 'vat_rate_bp' => null]);
            }],
            'fără termeni aprobați' => ['terms_missing', fn (self $t) => $t->makeSellable(terms: false)],
            'fără stoc' => ['out_of_stock', fn (self $t) => $t->makeSellable(sku: ['stock_qty' => 0])],
            'stoc neconfirmat' => ['out_of_stock', fn (self $t) => $t->makeSellable(sku: ['stock_qty' => null])],
            'fără regulă de avans' => ['deposit_rule_missing', fn (self $t) => $t->makeSellable(sku: ['deposit_type' => null])],
            'avans peste total' => ['deposit_invalid', fn (self $t) => $t->makeSellable(sku: ['deposit_fixed_minor' => 10000000])],
            'fără termen de rezervare' => ['reservation_hours_missing', fn (self $t) => $t->makeSellable(sku: ['reservation_hours' => null])],
            'monede diferite fără regulă de curs' => ['fx_rule_missing', fn (self $t) => $t->makeSellable(sku: ['payment_currency' => 'RON'], price: ['currency' => 'EUR', 'amount_minor' => 2000000])],
        ];
    }

    #[DataProvider('missingConditions')]
    public function test_each_missing_condition_alone_blocks_transfer_and_falls_back_to_information(string $blocker, \Closure $arrange): void
    {
        $arrange($this);
        $sku = $this->sku->fresh();
        $r = $this->readiness();

        $this->assertArrayHasKey($blocker, $r->transferBlockers($sku, 'ro'));
        $this->assertSame('info', $r->mode($sku, 'ro'));

        // UI: pagină informativă
        $this->get('/tiny-house-22/')->assertOk()->assertDontSee('Comandă acum')->assertSee('Cere informații');
        $this->get('/finalizare-comanda/')->assertRedirect('/tiny-house-22/#informare');

        // domeniu: nici apelat direct, serviciul nu creează comandă / instrucțiuni de plată
        $cart = $this->cart();
        try {
            app(OrderPlacer::class)->place($cart, $this->checkoutData($cart), 'ro', 'k-'.$blocker);
            $this->fail('Comanda nu trebuia creată: '.$blocker);
        } catch (ShopException $e) {
            $this->assertContains($e->reason, ['transfer_not_available', 'out_of_stock']);
        }
        $this->assertSame(0, Order::count());
        $this->assertSame(0, Lead::where('source', 'checkout')->count());
    }

    public function test_bank_account_must_be_active_approved_and_in_the_payment_currency(): void
    {
        $this->makeSellable(bank: false);
        $r = $this->readiness();
        // cont în altă monedă
        $eur = BankAccount::create(['beneficiary' => 'T', 'bank_name' => 'T', 'iban' => 'RO49AAAA1B31007593840000', 'currency' => 'EUR', 'is_active' => true, 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        $this->assertArrayHasKey('bank_account_missing', $r->transferBlockers($this->sku, 'ro'));
        // cont RON neaprobat
        $ron = BankAccount::create(['beneficiary' => 'T', 'bank_name' => 'T', 'iban' => 'RO49AAAA1B31007593840000', 'currency' => 'RON', 'is_active' => true]);
        $this->assertArrayHasKey('bank_account_missing', $r->transferBlockers($this->sku, 'ro'));
        // aprobat, dar inactiv
        $ron->forceFill(['approved_by' => $this->admin->id, 'approved_at' => now(), 'is_active' => false])->save();
        $this->assertArrayHasKey('bank_account_missing', $r->transferBlockers($this->sku, 'ro'));
        $ron->forceFill(['is_active' => true])->save();
        $this->assertSame([], $r->transferBlockers($this->sku->fresh(), 'ro'));
        $this->assertNotNull($eur);
    }

    public function test_eur_price_paid_in_ron_requires_an_approved_valid_fx_rule_stored_in_the_snapshot(): void
    {
        $this->makeSellable(sku: ['payment_currency' => 'RON', 'deposit_fixed_minor' => 500000], price: ['currency' => 'EUR', 'amount_minor' => 2000000]);
        $this->zone(['currency' => 'EUR', 'name' => 'TEST EUR', 'postal_prefix' => '5']);
        $gross = Money::of(2000000, 'EUR');

        // fără regulă → refuz
        try {
            PaymentPlan::for($this->sku, $gross);
            $this->fail('Fără regulă de curs conversia trebuie refuzată.');
        } catch (ShopException $e) {
            $this->assertSame('fx_rule_missing', $e->reason);
        }
        // regulă neaprobată sau expirată → tot refuz
        $rule = FxRule::create(['from_currency' => 'EUR', 'to_currency' => 'RON', 'rate' => '5.0000', 'source' => 'TEST curs fix', 'rate_date' => now()->toDateString(),
            'valid_from' => now()->subDay(), 'valid_until' => now()->addDays(5), 'status' => 'draft']);
        $this->assertArrayHasKey('fx_rule_missing', $this->readiness()->transferBlockers($this->sku, 'ro'));
        $rule->update(['status' => 'approved', 'valid_until' => now()->subHour()]);
        $this->assertArrayHasKey('fx_rule_missing', $this->readiness()->transferBlockers($this->sku, 'ro'));

        // regulă aprobată și valabilă → conversie explicită, păstrată în snapshot
        $rule->update(['valid_until' => now()->addDays(5), 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        $this->assertSame([], $this->readiness()->transferBlockers($this->sku->fresh(), 'ro'));
        $plan = PaymentPlan::for($this->sku, $gross);
        $this->assertSame(10000000, $plan->total->minor);
        $this->assertSame('RON', $plan->total->currency);

        $order = $this->placeOrder();
        $this->assertSame('EUR', $order->price_currency);
        $this->assertSame(2000000, $order->total_price_minor);
        $this->assertSame('RON', $order->currency);
        $this->assertSame(10000000, $order->total_minor);
        $this->assertSame('5.0000', $order->fx_snapshot['rate']);
        $this->assertSame('TEST curs fix', $order->fx_snapshot['source']);
        $this->assertSame('RON', $order->bank_snapshot['currency']);
    }

    public function test_without_payment_currency_the_payment_is_requested_in_the_price_currency(): void
    {
        $this->makeSellable(sku: ['payment_currency' => null, 'deposit_type' => 'percent', 'deposit_fixed_minor' => null, 'deposit_percent_bp' => 1000], price: ['currency' => 'EUR', 'amount_minor' => 2000000]);
        $this->assertSame([], $this->readiness()->transferBlockers($this->sku, 'ro'));
        $plan = PaymentPlan::for($this->sku, Money::of(2000000, 'EUR'));
        $this->assertSame('EUR', $plan->total->currency);
        $this->assertNull($plan->fx);
        $this->assertSame(200000, $plan->deposit->minor); // 10%
        $this->assertSame('EUR', $plan->bank->currency);
    }

    public function test_invalidating_a_checklist_point_pauses_an_active_sku(): void
    {
        $this->makeSellable();
        $this->assertSame('sales', $this->readiness()->mode($this->sku, 'ro'));
        app(SkuChecklist::class)->invalidate($this->sku->checklist()->where('key', 'iban')->first(), $this->admin);
        $sku = $this->sku->fresh();
        $this->assertSame('paused', $sku->status);
        $this->assertSame('info', $this->readiness()->mode($sku, 'ro'));
    }
}
