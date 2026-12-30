<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Shop\ShopTracker;
use Illuminate\Http\Request;

class CartController extends ShopController
{
    public function show(Request $request)
    {
        $sku = $this->sku();
        $mode = $this->mode($sku);
        $cart = $this->carts->current($request);
        $line = $cart?->items()->with('sku')->first();
        $check = $cart?->deliveryCheck;

        return response()->view('shop.cart', [
            'sku' => $sku, 'mode' => $mode, 'cart' => $cart, 'line' => $line, 'check' => $check,
            'totals' => $line ? $this->pricing->totals($sku, $line->qty, $check) : null,
            'name' => $sku->c('name') ?: __('Casa de 22 m²'),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function add(Request $request, ShopTracker $tracker)
    {
        $sku = $this->sku();
        $mode = $this->mode($sku);
        if ($mode !== 'sales') {
            // fără preț/IBAN/termeni confirmați nu există coș: rămâne cererea de informare
            return redirect()->away($this->campaignUrl('#informare'), 303)->with('shop_notice', __('Comanda online nu este deschisă încă. Poți trimite o cerere de informare.'));
        }
        $data = $request->validate(['qty' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('podreg.shop.max_qty', 1)], 'intent' => ['nullable', 'in:cart,buy']]);
        $cart = $this->carts->getOrCreate($request);
        $totals = $this->pricing->totals($sku, (int) ($data['qty'] ?? 1), $cart->deliveryCheck);
        $this->carts->add($cart, $sku, (int) ($data['qty'] ?? 1), $totals->priceHash);
        $tracker->record('add_to_cart', ['sku_id' => $sku->id, 'cart_id' => $cart->id, 'ab_variant' => $cart->ab_variant,
            'utm_source' => $cart->utm['utm_source'] ?? null, 'value_minor' => $totals->product?->minor, 'currency' => $totals->product?->currency]);

        return redirect()->away(lpath(($data['intent'] ?? 'cart') === 'buy' ? 'finalizare-comanda/' : 'cos/'), 303);
    }

    public function clear(Request $request)
    {
        if ($cart = $this->carts->current($request)) {
            $this->carts->clear($cart);
        }

        return redirect()->away(lpath('cos/'), 303);
    }
}
