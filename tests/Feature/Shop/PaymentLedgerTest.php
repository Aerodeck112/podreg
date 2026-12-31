<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\PaymentLedger;
use App\Domain\Shop\ProofUploader;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\ShopReport;
use App\Mail\OutboxMail;
use App\Models\AuditLog;
use App\Models\OutboxMessage;
use App\Models\Shop\Payment;
use App\Models\Shop\PaymentException;
use App\Models\Shop\ShopEvent;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Registrul de încasări. Exemplul artificial din mandat: total 100.000 RON, avans 5.000 RON. */
class PaymentLedgerTest extends ShopTestCase
{
    private function ledger(): PaymentLedger
    {
        return app(PaymentLedger::class);
    }

    private function ron(int $lei): Money
    {
        return Money::of($lei * 100, 'RON');
    }

    public function test_mandate_example_proof_does_not_change_collected_amount_confirmation_leaves_95000_full_payment_leaves_zero(): void
    {
        Storage::fake('local');
        $this->makeSellable();
        $order = $this->placeOrder();
        $this->assertSame(10000000, $order->total_minor);
        $this->assertSame(500000, $order->deposit_minor);

        // 1) dovada nu schimbă suma încasată
        app(ProofUploader::class)->store($order, UploadedFile::fake()->createWithContent('op.pdf', "%PDF-1.4\n%%EOF\n"));
        $order->refresh();
        $this->assertSame(0, $order->paid_minor);
        $this->assertSame(10000000, $order->balance()->minor);
        $this->assertSame('in_verification', $order->financial_status);
        $this->assertSame('reserved', $order->fulfillment_status);
        $this->assertSame(0, Payment::count());

        // 2) confirmarea avansului din extras lasă sold 95.000
        $this->ledger()->record($order, $this->finance, $this->ron(5000), '2027-01-10', 'BT-EXTRAS-0001');
        $order->refresh();
        $this->assertSame(500000, $order->paid_minor);
        $this->assertSame(9500000, $order->balance()->minor);
        $this->assertSame('partially_paid', $order->financial_status);
        $this->assertSame('confirmed', $order->fulfillment_status);
        $this->assertSame('converted', $order->reservation->status);
        $this->assertSame(['paid', 'due'], $order->installments()->pluck('status')->all());
        $this->assertSame('reviewed', $order->proofs()->first()->status);

        // 3) plata integrală confirmată lasă zero
        $this->ledger()->record($order, $this->finance, $this->ron(95000), '2027-01-20', 'BT-EXTRAS-0002');
        $order->refresh();
        $this->assertSame(10000000, $order->paid_minor);
        $this->assertSame(0, $order->balance()->minor);
        $this->assertSame('paid', $order->financial_status);
        $this->assertSame(['paid', 'paid'], $order->installments()->pluck('status')->all());

        // avansul și totalul NU sunt două vânzări: o singură comandă, venit = încasări confirmate
        $report = app(ShopReport::class)->summary();
        $this->assertSame(1, $report['sales_confirmed']);
        $this->assertSame(['RON' => 10000000], $report['revenue_confirmed_minor']);
        $this->assertSame([], $report['pending_value_minor']);
        $this->assertSame(1, ShopEvent::where('name', 'order_placed')->count());
        $this->assertSame(1, ShopEvent::where('name', 'deposit_verified')->count());
        $this->assertSame(10000000, (int) ShopEvent::where('is_revenue', true)->sum('value_minor'));
        $this->assertFalse(ShopEvent::where('name', 'order_placed')->first()->is_revenue);

        // audit + notificare client
        $this->assertSame(2, AuditLog::where('action', 'shop.payment.payment')->count());
        $this->assertSame(2, OutboxMessage::where('type', 'order.payment_confirmed')->count());
    }

    /** QA M5: coada întârzie (SMTP/cron) — e-mailurile arată sumele din clipa evenimentului, nu pe cele de la trimitere. */
    public function test_order_emails_use_the_amounts_frozen_in_the_outbox_payload_not_the_state_at_send_time(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $text = fn (OutboxMessage $m) => preg_replace('/[\x{00A0}\x{202F}\s]+/u', ' ', trim(html_entity_decode(strip_tags(str_replace('<', ' <', (new OutboxMail($m))->render())))));

        $placed = OutboxMessage::where('type', 'order.placed_client')->firstOrFail();
        $this->assertSame(['total_minor' => 10000000, 'deposit_minor' => 500000, 'paid_minor' => 0, 'due_now_minor' => 500000, 'balance_after_minor' => 9500000],
            array_intersect_key($placed->payload['amounts'], array_flip(['total_minor', 'deposit_minor', 'paid_minor', 'due_now_minor', 'balance_after_minor'])));
        $before = $text($placed);

        // nimic nu a plecat încă; între timp se confirmă avansul, apoi restul
        $this->ledger()->record($order, $this->finance, $this->ron(5000), '2027-01-10', 'M5-EXTRAS-1');
        $first = OutboxMessage::where('type', 'order.payment_confirmed')->latest('id')->firstOrFail();
        $this->ledger()->record($order->fresh(), $this->finance, $this->ron(95000), '2027-01-20', 'M5-EXTRAS-2');
        $this->assertSame(0, $order->fresh()->balance()->minor);

        $late = $text($placed->fresh());
        $this->assertSame($before, $late, 'e-mailul de plasare nu se schimbă după încasări');
        $this->assertStringContainsString('Suma de virat acum 5.000,00 lei', $late);
        $this->assertStringContainsString('Sold după această plată 95.000,00 lei', $late);
        $this->assertStringContainsString('Scadența', $late);
        $this->assertStringNotContainsString('Suma de virat acum 95.000,00', $late);
        $this->assertStringNotContainsString('Sold după această plată 0,00', $late);

        $internal = $text(OutboxMessage::where('type', 'order.placed_internal')->firstOrFail());
        $this->assertMatchesRegularExpression('/de virat acum \\(avans\\): 5\\.000(,00)? lei/u', $internal);
        $this->assertMatchesRegularExpression('/Total: 100\\.000(,00)? lei/u', $internal);

        // prima confirmare (avansul), trimisă după a doua încasare, vorbește tot despre avans
        $confirm = $text($first->fresh());
        $this->assertMatchesRegularExpression('/încasarea de 5\\.000(,00)? lei/u', $confirm);
        $this->assertMatchesRegularExpression('/Încasat confirmat: 5\\.000(,00)? lei/u', $confirm);
        $this->assertMatchesRegularExpression('/Sold: 95\\.000(,00)? lei/u', $confirm);

        // un mesaj vechi, fără snapshot în payload, se redă în continuare (din starea curentă)
        $legacy = $placed->fresh();
        $legacy->payload = array_diff_key($legacy->payload, ['amounts' => 1]);
        $this->assertStringContainsString($order->number, $text($legacy));
    }

    public function test_pending_order_is_not_revenue(): void
    {
        $this->makeSellable();
        $this->placeOrder();
        $report = app(ShopReport::class)->summary();
        $this->assertSame(1, $report['orders_pending']);
        $this->assertSame(0, $report['sales_confirmed']);
        $this->assertSame([], $report['revenue_confirmed_minor']);
        $this->assertSame(['RON' => 10000000], $report['pending_value_minor']);
    }

    public function test_full_payment_in_one_transfer(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder(['payment_choice' => 'full']);
        $this->ledger()->record($order, $this->finance, $this->ron(100000), now(), 'REF-FULL-1');
        $order->refresh();
        $this->assertSame('paid', $order->financial_status);
        $this->assertSame('confirmed', $order->fulfillment_status);
        $this->assertSame(0, $order->balance()->minor);
    }

    public function test_partial_payment_below_deposit_keeps_reservation_temporary(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $this->ledger()->record($order, $this->finance, $this->ron(3000), now(), 'REF-PART-1');
        $order->refresh();
        $this->assertSame(300000, $order->paid_minor);
        $this->assertSame('partially_paid', $order->financial_status);
        $this->assertSame('reserved', $order->fulfillment_status); // avansul nu e acoperit
        $this->assertSame('active', $order->reservation->status);
        $this->assertSame('partial', $order->installments()->first()->status);
        $this->assertSame(200000, $order->dueNow()->minor);
        $this->assertSame(9700000, $order->balance()->minor);

        // diferența sosește → confirmare
        $this->ledger()->record($order, $this->finance, $this->ron(2000), now(), 'REF-PART-2');
        $order->refresh();
        $this->assertSame('confirmed', $order->fulfillment_status);
        $this->assertSame(9500000, $order->balance()->minor);
    }

    public function test_duplicate_bank_reference_is_rejected(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 2]);
        $a = $this->placeOrder();
        $b = $this->placeOrder();
        $this->ledger()->record($a, $this->finance, $this->ron(5000), now(), 'BT 2027 000123');

        foreach ([[$a, 'BT 2027 000123'], [$a, '  bt 2027   000123 '], [$b, 'BT 2027 000123']] as [$order, $ref]) {
            try {
                $this->ledger()->record($order, $this->finance, $this->ron(5000), now(), $ref);
                $this->fail('Aceeași tranzacție nu se înregistrează de două ori.');
            } catch (ShopException $e) {
                $this->assertSame('duplicate_bank_reference', $e->reason);
            }
        }
        $this->assertSame(1, Payment::count());
        $this->assertSame(500000, $a->fresh()->paid_minor);
        $this->assertSame(0, $b->fresh()->paid_minor);

        // constrângerea există și la nivel de bază de date
        $this->expectException(UniqueConstraintViolationException::class);
        Payment::create(['order_id' => $b->id, 'type' => 'payment', 'amount_minor' => 1, 'currency' => 'RON', 'booked_on' => now(), 'bank_reference' => 'BT 2027 000123', 'confirmed_by' => $this->finance->id]);
    }

    public function test_only_authorized_finance_role_confirms_payments(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        foreach ([$this->sales, User::factory()->create(['role' => 'editor'])->fresh()] as $user) {
            try {
                $this->ledger()->record($order, $user, $this->ron(5000), now(), 'REF-X-'.$user->id);
                $this->fail('Doar financiarul confirmă încasări.');
            } catch (ShopException $e) {
                $this->assertSame('forbidden', $e->reason);
            }
        }
        $this->assertSame(0, $order->fresh()->paid_minor);
        $this->ledger()->record($order, $this->finance, $this->ron(5000), now(), 'REF-OK');
        $this->assertSame($this->finance->id, Payment::first()->confirmed_by);
    }

    public function test_different_currency_without_fx_rule_is_refused(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        try {
            $this->ledger()->record($order, $this->finance, Money::of(100000, 'EUR'), now(), 'REF-EUR-1');
            $this->fail('Nu se înregistrează sume în altă monedă decât a comenzii.');
        } catch (ShopException $e) {
            $this->assertSame('currency_mismatch', $e->reason);
        }
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, $order->fresh()->paid_minor);

        // și la nivelul Money: nu se scad monede diferite
        $this->expectException(\InvalidArgumentException::class);
        $order->total()->minus(Money::of(100000, 'EUR'));
    }

    public function test_reversal_and_refund_are_audited_and_recomputed_from_the_ledger(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $p = $this->ledger()->record($order, $this->finance, $this->ron(5000), now(), 'REF-A');
        $this->ledger()->record($order, $this->finance, $this->ron(20000), now(), 'REF-B');
        $this->assertSame(2500000, $order->fresh()->paid_minor);

        // storno al unei înregistrări greșite
        $this->ledger()->reverse(Payment::where('bank_reference', 'REF-B')->first(), $this->finance, 'Sumă introdusă greșit');
        $order->refresh();
        $this->assertSame(500000, $order->paid_minor);
        $this->assertSame(9500000, $order->balance()->minor);
        try {
            $this->ledger()->reverse(Payment::where('bank_reference', 'REF-B')->first(), $this->finance, 'din nou');
            $this->fail('Un rând se stornează o singură dată.');
        } catch (ShopException $e) {
            $this->assertSame('already_reversed', $e->reason);
        }

        // restituire parțială, apoi peste suma încasată → refuz
        $this->ledger()->refund($order, $this->finance, $this->ron(1000), now(), 'REF-REFUND-1', 'Restituire parțială');
        $this->assertSame(400000, $order->fresh()->paid_minor);
        try {
            $this->ledger()->refund($order, $this->finance, $this->ron(9000), now(), 'REF-REFUND-2');
            $this->fail('Restituirea nu poate depăși încasările.');
        } catch (ShopException $e) {
            $this->assertSame('refund_exceeds_paid', $e->reason);
        }
        $this->ledger()->refund($order, $this->finance, $this->ron(4000), now(), 'REF-REFUND-3');
        $order->refresh();
        $this->assertSame(0, $order->paid_minor);
        $this->assertSame('refunded', $order->financial_status);

        $this->assertSame(1, AuditLog::where('action', 'shop.payment.reversal')->count());
        $this->assertSame(2, AuditLog::where('action', 'shop.payment.refund')->count());
        $this->assertSame(['RON' => 0], app(ShopReport::class)->summary()['revenue_confirmed_minor']);
        $this->assertNotNull($p);
    }

    public function test_overpayment_is_flagged_as_a_difference(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder(['payment_choice' => 'full']);
        $this->ledger()->record($order, $this->finance, $this->ron(100500), now(), 'REF-OVER');
        $order->refresh();
        $this->assertSame('paid', $order->financial_status);
        $this->assertSame(0, $order->balance()->minor);
        $this->assertSame(50000, $order->overpaid()->minor);
        $ex = PaymentException::first();
        $this->assertSame('overpayment', $ex->kind);
        $this->assertSame('open', $ex->status);
        // restituirea diferenței închide excepția
        $this->ledger()->refund($order, $this->finance, $this->ron(500), now(), 'REF-OVER-BACK');
        $this->assertSame('resolved', $ex->fresh()->status);
        $this->assertSame('paid', $order->fresh()->financial_status);
    }

    /** QA m4: „Ce urmează” urmează starea comenzii — nu cere transfer pentru o comandă plătită sau expirată. */
    public function test_order_page_next_steps_follow_the_order_state(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder(['payment_choice' => 'full']);
        $url = '/comanda/'.$order->accessToken().'/';
        $this->get($url)->assertOk()->assertSee('data-next="pay"', false)->assertSee('Faci transferul cu referința comenzii.');

        $this->ledger()->record($order, $this->finance, $this->ron(100000), now(), 'REF-M4-1');
        $this->get($url)->assertOk()->assertSee('data-next="paid"', false)->assertSee('nu mai ai nimic de virat')
            ->assertDontSee('Faci transferul cu referința comenzii.');
    }

    public function test_order_page_does_not_ask_for_a_transfer_after_the_reservation_expired(): void
    {
        $this->makeSellable();
        $second = $this->placeOrder();
        $this->travel(73)->hours();
        $this->artisan('shop:expire-reservations')->assertSuccessful();
        $this->assertSame('expired', $second->fresh()->fulfillment_status);
        $this->get('/comanda/'.$second->accessToken().'/')->assertOk()->assertSee('data-next="closed"', false)
            ->assertDontSee('Faci transferul cu referința comenzii.');
    }
}
