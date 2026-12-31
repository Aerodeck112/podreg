<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\PaymentPlan;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\ShopTracker;
use App\Http\Requests\Shop\CheckoutRequest;
use App\Http\Requests\Shop\DeliveryCheckRequest;
use App\Models\Shop\Order;
use App\Models\Shop\ShopEvent;
use App\Models\Shop\Sku;
use App\Models\Shop\TermsVersion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutController extends ShopController
{
    public function show(Request $request, ShopTracker $tracker)
    {
        $sku = $this->sku();
        $mode = $this->mode($sku);
        if ($mode !== 'sales') {
            return redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', __('Comanda online nu este deschisă încă. Poți trimite o cerere de informare.'));
        }
        $cart = $this->carts->current($request);
        $line = $cart?->items()->first();
        if (! $line) {
            return redirect()->away(lpath('cos/'), 303);
        }
        $check = $sku->deliverySeparate() ? null : $cart->deliveryCheck;
        $totals = $this->pricing->totals($sku, $line->qty, $check);
        if ($totals->blockedReason !== null) {
            return redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', __('Comanda online nu este deschisă încă. Poți trimite o cerere de informare.'));
        }
        if (! $totals->isComplete) {
            // fără toate costurile obligatorii nu există total final și nici instrucțiuni de plată
            return redirect()->away(lpath('tiny-house-22/livrare/'), 303)->with('shop_notice', __('Înainte de comandă verificăm livrarea la amplasamentul tău.'));
        }
        try {
            $plan = PaymentPlan::for($sku, $totals->payable());
        } catch (ShopException $e) {
            return redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', $e->getMessage());
        }
        if (! ShopEvent::where('name', 'begin_checkout')->where('cart_id', $cart->id)->exists()) {
            $tracker->record('begin_checkout', ['sku_id' => $sku->id, 'cart_id' => $cart->id, 'ab_variant' => $cart->ab_variant, 'country' => $check?->country,
                'utm_source' => $cart->utm['utm_source'] ?? null, 'value_minor' => $plan->total->minor, 'currency' => $plan->total->currency]);
        }

        return response()->view('shop.checkout', [
            'sku' => $sku, 'cart' => $cart, 'line' => $line, 'check' => $check, 'totals' => $totals, 'plan' => $plan,
            'terms' => TermsVersion::current('shop_terms'), 'name' => $sku->c('name') ?: __('Casa de 22 m²'),
            'idem' => old('idempotency_key') ?: bin2hex(random_bytes(12)),
            'availability' => $sku->availabilityLabel(),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    public function store(CheckoutRequest $request, OrderPlacer $placer)
    {
        $sku = $this->sku();
        $this->mode($sku);
        $key = 'checkout:'.$request->input('idempotency_key');
        if ($existing = Order::where('idempotency_key', $key)->first()) {
            return redirect()->away($existing->accessPath(), 303); // dublu click / reîncărcare
        }
        $cart = $this->carts->current($request);
        if (! $cart) {
            return redirect()->away(lpath('cos/'), 303);
        }
        $data = $request->validated();
        if ($sku->deliverySeparate()) {
            // transport calculat separat: amplasamentul și soluția de amplasare se declară aici (fără niciun cost)
            $site = $request->validate([
                'site.locality' => ['required', 'string', 'min:2', 'max:120'],
                'site.postal_code' => ['nullable', 'string', 'max:12'],
                'site.country' => ['required', Rule::in(array_keys(DeliveryCheckRequest::COUNTRIES))],
                'site.placement' => ['required', Rule::in(array_keys(Sku::PLACEMENTS))],
            ], [
                'site.locality.required' => __('Scrie localitatea în care va fi amplasată casa.'),
                'site.placement.required' => __('Alege soluția de amplasare. Dacă nu ești sigur, alege „Nu știu încă”.'),
                'site.placement.in' => __('Alege soluția de amplasare. Dacă nu ești sigur, alege „Nu știu încă”.'),
            ])['site'];
            $data['site'] = array_merge($data['site'], $site);
        } else {
            $check = $cart->deliveryCheck;
            // amplasamentul vine din verificarea de livrare (pe ea s-au calculat costurile)
            $data['site'] = array_merge($data['site'], ['locality' => $check?->locality, 'postal_code' => $check?->postal_code, 'country' => $check?->country]);
        }
        $data['page_url'] = url()->previous();

        try {
            $order = $placer->place($cart, $data, app()->getLocale(), $key);
        } catch (ShopException $e) {
            $input = $request->except(['price_hash', 'terms_accepted', 'idempotency_key']);

            return match ($e->reason) {
                'launch_exhausted' => redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', $e->getMessage()),
                'price_changed', 'terms_changed' => redirect()->away(lpath('finalizare-comanda/').'#rezumat', 303)->withInput($input)->with('shop_reconfirm', $e->getMessage()),
                'out_of_stock' => redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', $e->getMessage()),
                'total_incomplete' => redirect()->away(lpath('tiny-house-22/livrare/'), 303)->with('shop_notice', $e->getMessage()),
                default => redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', $e->getMessage()),
            };
        }

        return redirect()->away($order->accessPath(), 303)->with('order_just_placed', true);
    }
}
