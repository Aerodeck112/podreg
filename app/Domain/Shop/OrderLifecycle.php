<?php

namespace App\Domain\Shop;

use App\Domain\Outbox\Outbox;
use App\Models\Shop\Order;
use App\Models\Shop\PaymentException;
use App\Models\Shop\StockReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Producție/livrare, anulare, expirarea rezervărilor și rezolvarea excepțiilor — separat de registrul financiar. */
class OrderLifecycle
{
    public function __construct(private Outbox $outbox) {}

    /** @throws ShopException */
    public function transition(Order $order, User $user, string $to): void
    {
        if (! $user->allows('shop.manage')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să schimbi statusul comenzii.'));
        }
        if (! in_array($to, Order::TRANSITIONS[$order->fulfillment_status] ?? [], true)) {
            throw new ShopException('invalid_transition', __('Tranziția :from → :to nu este permisă.', ['from' => $order->fulfillmentLabel(), 'to' => __(Order::FULFILLMENT[$to] ?? $to)]));
        }
        $before = $order->only(['fulfillment_status']);
        $order->forceFill(['fulfillment_status' => $to])->save();
        Audit::log('shop.order.fulfillment', $order, $before, ['fulfillment_status' => $to], $user->id);
        $order->lead?->log('order_status', 'Comanda '.$order->number.': '.Order::FULFILLMENT[$to].'.', ['order_id' => $order->id], $user->id);
        if ($email = $order->customer['email'] ?? null) {
            $this->outbox->queue('order.status_changed', $email, ['order_id' => $order->id, 'status' => $to, 'reference' => $order->number], $order, $order->locale, "order:{$order->id}:status:{$to}");
        }
    }

    /** Anulare: eliberează stocul (dacă era rezervat sau confirmat și nelivrat). Banii încasați rămân în registru, de restituit. @throws ShopException */
    public function cancel(Order $order, ?User $user, string $reason): void
    {
        if ($user && ! $user->allows('shop.manage')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să anulezi comanda.'));
        }
        if (in_array($order->fulfillment_status, ['delivered', 'handed_over', 'cancelled'], true)) {
            throw new ShopException('invalid_transition', __('Comanda nu mai poate fi anulată din acest status.'));
        }
        DB::transaction(function () use ($order, $user, $reason) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();
            $before = $order->only(['fulfillment_status', 'financial_status']);
            $this->releaseStock($order, 'cancelled');
            $order->forceFill([
                'fulfillment_status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 255), 'reserved_until' => null,
                'financial_status' => $order->paid_minor > 0 ? $order->financial_status : 'cancelled',
            ])->save();
            if ($order->paid_minor > 0) {
                PaymentException::create(['order_id' => $order->id, 'kind' => 'other', 'status' => 'open', 'resolution' => null,
                    'note' => 'Comandă anulată cu încasări confirmate ('.$order->paid()->format('ro').'). Decide restituirea conform termenilor.']);
            }
            Audit::log('shop.order.cancelled', $order, $before, $order->only(array_keys($before)) + ['reason' => $reason], $user?->id);
            $order->lead?->log('order_cancelled', 'Comanda '.$order->number.' a fost anulată: '.$reason, ['order_id' => $order->id], $user?->id);
            if ($email = $order->customer['email'] ?? null) {
                $this->outbox->queue('order.cancelled', $email, ['order_id' => $order->id, 'reference' => $order->number, 'amounts' => $order->amountsSnapshot()], $order, $order->locale, "order:{$order->id}:cancelled");
            }
        });
    }

    /** Jobul `shop:expire-reservations`. Returnează numărul de rezervări expirate. Sigur la rulări concurente. */
    public function expireDue(): int
    {
        $n = 0;
        $ids = StockReservation::where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now())->pluck('id');
        foreach ($ids as $id) {
            $n += DB::transaction(function () use ($id) {
                // revendicare prin update condiționat: o rezervare se eliberează o singură dată
                $claimed = DB::table('stock_reservations')->where('id', $id)->where('status', 'active')
                    ->update(['status' => 'expired', 'released_at' => now(), 'release_reason' => 'expired', 'updated_at' => now()]);
                if (! $claimed) {
                    return 0;
                }
                $res = StockReservation::find($id);
                DB::table('skus')->where('id', $res->sku_id)->update(['stock_qty' => DB::raw('stock_qty + '.(int) $res->qty), 'updated_at' => now()]);
                $order = $res->order;
                $before = $order->only(['fulfillment_status']);
                $order->forceFill(['fulfillment_status' => 'expired'])->save();
                Audit::log('shop.reservation.expired', $order, $before, ['fulfillment_status' => 'expired', 'stock_released' => $res->qty]);
                $order->lead?->log('reservation_expired', 'Rezervarea comenzii '.$order->number.' a expirat fără încasare confirmată; stocul a fost eliberat.', ['order_id' => $order->id], null);
                if ($email = $order->customer['email'] ?? null) {
                    $this->outbox->queue('order.reservation_expired', $email, ['order_id' => $order->id, 'reference' => $order->number], $order, $order->locale, "order:{$order->id}:expired");
                }
                foreach (OrderPlacer::internalRecipients($order->lead?->assigned_to) as $to) {
                    $this->outbox->queue('order.reservation_expired_internal', $to, ['order_id' => $order->id, 'reference' => $order->number], $order, 'ro', "order:{$order->id}:expired:{$to}");
                }

                return 1;
            });
        }

        return $n;
    }

    /**
     * Rezolvă o excepție „plată după expirare”: `reassign` = se realocă stoc (dacă mai există) și comanda se confirmă;
     * `refund_due` = nu mai există stoc / clientul renunță, urmează restituirea prin registru.
     *
     * @throws ShopException
     */
    public function resolveException(PaymentException $ex, User $user, string $resolution, ?string $note = null): void
    {
        if (! $user->allows('finance.confirm_payment') && ! $user->allows('shop.manage')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să rezolvi excepții.'));
        }
        DB::transaction(function () use ($ex, $user, $resolution, $note) {
            $order = Order::whereKey($ex->order_id)->lockForUpdate()->first();
            if ($resolution === 'reassign') {
                if ($order->fulfillment_status !== 'expired') {
                    throw new ShopException('invalid_transition', __('Realocarea stocului se aplică numai rezervărilor expirate.'));
                }
                if ($order->paid_minor < $order->deposit_minor) {
                    throw new ShopException('deposit_not_covered', __('Suma încasată nu acoperă suma de confirmare.'));
                }
                // comenzile „la comandă” nu iau din stoc: se reconfirmă direct
                $taken = $order->stockQty() === 0 ? 1 : DB::table('skus')->where('id', $order->sku_id)->where('stock_qty', '>=', $order->qty)
                    ->update(['stock_qty' => DB::raw('stock_qty - '.(int) $order->qty), 'updated_at' => now()]);
                if ($taken !== 1) {
                    throw new ShopException('out_of_stock', __('Nu mai există stoc pentru această comandă. Alege restituirea sau reprogramarea.'));
                }
                StockReservation::create(['order_id' => $order->id, 'sku_id' => $order->sku_id, 'qty' => $order->stockQty(), 'status' => 'converted']);
                $order->forceFill(['fulfillment_status' => 'confirmed'])->save();
            }
            $ex->forceFill(['status' => 'resolved', 'resolution' => $resolution === 'reassign' ? 'stock_reassigned' : $resolution, 'note' => trim($ex->note."\n".$note), 'resolved_by' => $user->id, 'resolved_at' => now()])->save();
            Audit::log('shop.exception.resolved', $ex, null, ['resolution' => $ex->resolution, 'order' => $order->number], $user->id);
            $order->lead?->log('exception_resolved', 'Excepție rezolvată pentru comanda '.$order->number.': '.$ex->resolution.'.', ['exception_id' => $ex->id], $user->id);
        });
    }

    private function releaseStock(Order $order, string $reason): void
    {
        $claimed = DB::table('stock_reservations')->where('order_id', $order->id)->whereIn('status', ['active', 'converted'])
            ->update(['status' => 'released', 'released_at' => now(), 'release_reason' => $reason, 'updated_at' => now()]);
        if ($claimed && $order->stockQty() > 0) {
            DB::table('skus')->where('id', $order->sku_id)->update(['stock_qty' => DB::raw('stock_qty + '.(int) $order->stockQty()), 'updated_at' => now()]);
        }
    }
}
