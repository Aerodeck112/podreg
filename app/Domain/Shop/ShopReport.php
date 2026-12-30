<?php

namespace App\Domain\Shop;

use App\Models\Shop\Cart;
use App\Models\Shop\DeliveryCheck;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use App\Models\Shop\PaymentException;
use App\Models\Shop\ShopEvent;
use App\Models\Shop\StockReservation;

/**
 * Cifre pentru dashboard. O comandă se numără O SINGURĂ dată ca vânzare (indiferent câte tranșe are);
 * venitul = numai încasări confirmate din registru. Comenzile în așteptare sunt raportate separat.
 */
class ShopReport
{
    public function summary(): array
    {
        $revenue = [];
        foreach (Payment::query()->get(['type', 'amount_minor', 'currency']) as $p) {
            $revenue[$p->currency] = ($revenue[$p->currency] ?? 0) + $p->signedMinor();
        }
        $pendingValue = [];
        foreach (Order::whereIn('financial_status', ['awaiting_payment', 'in_verification'])->where('fulfillment_status', 'reserved')->get(['total_minor', 'currency']) as $o) {
            $pendingValue[$o->currency] = ($pendingValue[$o->currency] ?? 0) + $o->total_minor;
        }

        return [
            'orders_pending' => Order::where('fulfillment_status', 'reserved')->count(),
            'orders_in_verification' => Order::where('financial_status', 'in_verification')->count(),
            'sales_confirmed' => Order::whereNotIn('fulfillment_status', ['reserved', 'expired', 'cancelled'])->count(),
            'orders_expired' => Order::where('fulfillment_status', 'expired')->count(),
            'orders_cancelled' => Order::where('fulfillment_status', 'cancelled')->count(),
            'revenue_confirmed_minor' => $revenue,
            'pending_value_minor' => $pendingValue, // NU este venit
            'exceptions_open' => PaymentException::where('status', 'open')->count(),
            'reservations_expiring_24h' => StockReservation::where('status', 'active')->whereBetween('expires_at', [now(), now()->addDay()])->count(),
            'logistics_requests_open' => DeliveryCheck::where('result', 'needs_quote')->whereNotNull('lead_id')->count(),
        ];
    }

    /** A/B pop-up vs. card: măsurat pe comenzi confirmate și abandon, nu doar pe clickuri. */
    public function abTest(): array
    {
        $out = [];
        foreach (['popup', 'card'] as $v) {
            $carts = Cart::where('ab_variant', $v)->count();
            $out[$v] = [
                'impressions' => ShopEvent::where('name', 'campaign_impression')->where('ab_variant', $v)->count(),
                'clicks' => ShopEvent::where('name', 'campaign_click')->where('ab_variant', $v)->count(),
                'closes' => ShopEvent::where('name', 'campaign_close')->where('ab_variant', $v)->count(),
                'carts' => $carts,
                'abandoned' => Cart::where('ab_variant', $v)->where('status', 'abandoned')->count(),
                'orders_placed' => Order::where('ab_variant', $v)->count(),
                'orders_confirmed' => Order::where('ab_variant', $v)->whereNotIn('fulfillment_status', ['reserved', 'expired', 'cancelled'])->count(),
            ];
        }

        return $out;
    }
}
