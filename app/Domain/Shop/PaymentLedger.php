<?php

namespace App\Domain\Shop;

use App\Domain\Outbox\Outbox;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use App\Models\Shop\PaymentException;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Registrul de încasări. Numai aici se schimbă `orders.paid_minor`, numai de către un utilizator cu
 * `finance.confirm_payment`, numai pe baza unei tranzacții din extras cu referință bancară unică.
 * O dovadă încărcată de client nu ajunge niciodată aici automat.
 */
class PaymentLedger
{
    public function __construct(private Outbox $outbox, private ShopTracker $tracker) {}

    public static function normalizeReference(string $ref): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim($ref)));
    }

    /** @throws ShopException */
    public function record(Order $order, User $user, Money $amount, CarbonInterface|string $bookedOn, string $bankReference, ?string $note = null): Payment
    {
        return $this->write($order, $user, 'payment', $amount, $bookedOn, $bankReference, $note);
    }

    /** Restituire către client (bani ieșiți din cont, cu referința din extras). @throws ShopException */
    public function refund(Order $order, User $user, Money $amount, CarbonInterface|string $bookedOn, string $bankReference, ?string $note = null): Payment
    {
        return $this->write($order, $user, 'refund', $amount, $bookedOn, $bankReference, $note);
    }

    /** Storno al unei înregistrări greșite (suma integrală a rândului). @throws ShopException */
    public function reverse(Payment $payment, User $user, string $note, ?string $reference = null): Payment
    {
        if ($payment->type !== 'payment') {
            throw new ShopException('not_reversible', __('Se pot storna numai încasări.'));
        }
        if ($payment->reversal()->exists()) {
            throw new ShopException('already_reversed', __('Încasarea a fost deja stornată.'));
        }
        if (trim($note) === '') {
            throw new ShopException('note_required', __('Motivul stornării este obligatoriu.'));
        }

        return $this->write($payment->order, $user, 'reversal', $payment->money(), now(), $reference ?: 'STORNO '.$payment->bank_reference, $note, $payment);
    }

    private function write(Order $order, User $user, string $type, Money $amount, CarbonInterface|string $bookedOn, string $bankReference, ?string $note, ?Payment $reverses = null): Payment
    {
        if (! $user->allows('finance.confirm_payment')) {
            throw new ShopException('forbidden', __('Numai rolul financiar autorizat poate înregistra încasări.'));
        }
        if ($amount->minor <= 0) {
            throw new ShopException('invalid_amount', __('Suma trebuie să fie mai mare decât zero.'));
        }
        if ($amount->currency !== $order->currency) {
            // nu se scad monede diferite; conversia se face numai prin regula de curs din snapshot-ul comenzii
            throw new ShopException('currency_mismatch', __('Comanda este în :order, iar suma introdusă este în :given. Fără regulă de curs aprobată nu se înregistrează sume în altă monedă.', ['order' => $order->currency, 'given' => $amount->currency]));
        }
        $ref = self::normalizeReference($bankReference);
        if ($ref === '') {
            throw new ShopException('reference_required', __('Referința bancară din extras este obligatorie.'));
        }
        if (Payment::where('bank_reference', $ref)->exists()) {
            throw new ShopException('duplicate_bank_reference', __('Tranzacția cu referința :ref este deja înregistrată. Aceeași tranzacție nu se înregistrează de două ori.', ['ref' => $ref]));
        }

        try {
            return DB::transaction(function () use ($order, $user, $type, $amount, $bookedOn, $ref, $note, $reverses) {
                $order = Order::whereKey($order->id)->lockForUpdate()->first();
                if ($type === 'refund' && $amount->minor > $order->paid_minor) {
                    throw new ShopException('refund_exceeds_paid', __('Restituirea depășește suma încasată.'));
                }
                $before = $order->only(['paid_minor', 'financial_status', 'fulfillment_status']);
                $payment = Payment::create([
                    'order_id' => $order->id, 'type' => $type, 'amount_minor' => $amount->minor, 'currency' => $amount->currency,
                    'booked_on' => $bookedOn, 'bank_reference' => $ref, 'reverses_payment_id' => $reverses?->id,
                    'confirmed_by' => $user->id, 'note' => $note,
                ]);
                $this->recompute($order, $payment, $user);
                Audit::log('shop.payment.'.$type, $payment, $before, $order->only(array_keys($before)) + ['amount_minor' => $amount->minor, 'currency' => $amount->currency, 'bank_reference' => $ref], $user->id);
                $order->lead?->log('payment_'.$type, Payment::TYPES[$type].' '.$amount->format('ro').' (ref. '.$ref.') pentru comanda '.$order->number.'. Sold: '.$order->balance()->format('ro').'.', ['payment_id' => $payment->id], $user->id);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ShopException('duplicate_bank_reference', __('Tranzacția cu referința :ref este deja înregistrată. Aceeași tranzacție nu se înregistrează de două ori.', ['ref' => $ref]));
        }
    }

    /** Recalculează totul din registru (sursa de adevăr), niciodată incremental. */
    public function recompute(Order $order, ?Payment $trigger = null, ?User $user = null): void
    {
        $payments = $order->payments()->get();
        $paid = (int) $payments->sum(fn (Payment $p) => $p->signedMinor());
        $wasPaid = $order->paid_minor;
        $order->paid_minor = $paid;

        // alocare pe tranșe, în ordine
        $left = max(0, $paid);
        foreach ($order->installments as $inst) {
            $take = min($left, $inst->amount_minor);
            $left -= $take;
            $inst->forceFill(['paid_minor' => $take, 'status' => $take >= $inst->amount_minor ? 'paid' : ($take > 0 ? 'partial' : 'due')])->save();
        }

        $cancelled = $order->fulfillment_status === 'cancelled';
        $order->financial_status = match (true) {
            $paid >= $order->total_minor && $paid > 0 => $order->balanceByContract() ? 'deposit_paid' : 'paid',
            $paid > 0 => 'partially_paid',
            $payments->where('type', 'refund')->isNotEmpty() => 'refunded',
            $cancelled => 'cancelled',
            $order->proofs()->where('status', 'pending')->exists() => 'in_verification',
            default => 'awaiting_payment',
        };

        if ($trigger?->type === 'payment') {
            $order->proofs()->where('status', 'pending')->update(['status' => 'reviewed', 'reviewed_by' => $user?->id, 'reviewed_at' => now()]);
            $reservation = $order->reservation;
            $depositCovered = $paid >= $order->deposit_minor;
            if ($order->fulfillment_status === 'reserved' && $reservation?->status === 'active' && $depositCovered) {
                $reservation->forceFill(['status' => 'converted', 'expires_at' => null])->save();
                $order->fulfillment_status = 'confirmed';
                $this->tracker->record('deposit_verified', ['sku_id' => $order->sku_id, 'order_id' => $order->id, 'ab_variant' => $order->ab_variant,
                    'country' => $order->site['country'] ?? null, 'utm_source' => $order->utm['utm_source'] ?? null, 'locale' => $order->locale,
                    'value_minor' => $paid, 'currency' => $order->currency, 'is_revenue' => true], false);
            } elseif (in_array($order->fulfillment_status, ['expired', 'cancelled'], true)) {
                // banii au sosit după expirarea/anularea rezervării: nu se confirmă nimic automat
                PaymentException::create(['order_id' => $order->id, 'payment_id' => $trigger->id, 'kind' => 'late_payment', 'status' => 'open',
                    'note' => 'Plată înregistrată după '.($order->fulfillment_status === 'expired' ? 'expirarea rezervării' : 'anularea comenzii').'. Verifică stocul înainte de confirmare.']);
                foreach (OrderPlacer::internalRecipients($order->lead?->assigned_to) as $to) {
                    $this->outbox->queue('order.exception_internal', $to, ['order_id' => $order->id, 'reference' => $order->number], $order, 'ro', "order:{$order->id}:exception:{$trigger->id}:{$to}");
                }
            } elseif ($wasPaid !== $paid && $order->fulfillment_status !== 'reserved') {
                $this->tracker->record('payment_confirmed', ['sku_id' => $order->sku_id, 'order_id' => $order->id, 'ab_variant' => $order->ab_variant, 'locale' => $order->locale,
                    'value_minor' => $trigger->amount_minor, 'currency' => $order->currency, 'is_revenue' => true], false);
            }
            if ($paid > $order->total_minor && ! $order->exceptions()->where('kind', 'overpayment')->where('status', 'open')->exists()) {
                PaymentException::create(['order_id' => $order->id, 'payment_id' => $trigger->id, 'kind' => 'overpayment', 'status' => 'open',
                    'note' => 'Suma încasată depășește totalul comenzii cu '.$order->overpaid()->format('ro').'.']);
            }
            $email = $order->customer['email'] ?? null;
            if ($email) {
                $this->outbox->queue('order.payment_confirmed', $email, ['order_id' => $order->id, 'payment_id' => $trigger->id, 'reference' => $order->number,
                    'amounts' => ['payment_minor' => (int) $trigger->amount_minor] + $order->amountsSnapshot()], $order, $order->locale, "order:{$order->id}:payment:{$trigger->id}");
            }
        } elseif ($trigger && in_array($trigger->type, ['reversal', 'refund'], true)) {
            if ($trigger->type === 'reversal' && $order->fulfillment_status !== 'reserved' && $order->fulfillment_status !== 'cancelled' && $paid < $order->deposit_minor) {
                PaymentException::create(['order_id' => $order->id, 'payment_id' => $trigger->id, 'kind' => 'other', 'status' => 'open',
                    'note' => 'Storno după confirmare: suma încasată a scăzut sub suma de confirmare. Verifică rezervarea și statusul comenzii.']);
            }
            $order->exceptions()->where('kind', 'overpayment')->where('status', 'open')->when($paid <= $order->total_minor, fn ($q) => $q->update(['status' => 'resolved', 'resolution' => 'other', 'resolved_by' => $user?->id, 'resolved_at' => now()]));
        }
        $order->save();
    }
}
