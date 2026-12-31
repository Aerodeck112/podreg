<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Shop\CartService;
use App\Domain\Shop\DeliveryResolver;
use App\Domain\Shop\ShopTracker;
use App\Http\Requests\Shop\ContactRequest;
use App\Http\Requests\Shop\DeliveryCheckRequest;
use Illuminate\Http\Request;

class DeliveryController extends ShopController
{
    public function show(Request $request)
    {
        $sku = $this->sku();
        $mode = $this->mode($sku);
        if ($sku->deliverySeparate()) {
            return $this->separate();
        }
        $cart = $this->carts->current($request);
        $check = $cart?->deliveryCheck;
        $totals = $check ? $this->pricing->totals($sku, $cart->items->first()?->qty ?? 1, $check) : null;

        return view('shop.delivery', [
            'sku' => $sku, 'mode' => $mode, 'cart' => $cart, 'check' => $check, 'totals' => $totals,
            'price' => $this->gate->publicPrice($sku), 'name' => $sku->c('name') ?: __('Casa de 22 m²'),
            'inCart' => (bool) $cart?->items->count(), 'idem' => bin2hex(random_bytes(12)),
            'requestRef' => session('shop_logistics_ref') ?: ($cart?->status === 'awaiting_logistics' ? $cart->lead?->reference : null),
        ]);
    }

    /** Livrare „calculată separat”: nu există calculator pe zone; transportul se cere prin formularul paginii. */
    private function separate()
    {
        return redirect()->away($this->campaignUrl('#livrare'), 303);
    }

    public function check(DeliveryCheckRequest $request, DeliveryResolver $resolver, ShopTracker $tracker)
    {
        $sku = $this->sku();
        $this->mode($sku);
        if ($sku->deliverySeparate()) {
            return $this->separate();
        }
        $cart = $this->carts->getOrCreate($request);
        $check = $resolver->check($sku, $request->input('country'), $request->input('locality'), $request->input('postal_code'),
            $request->input('access'), $request->input('ground'), $cart);
        $tracker->record('delivery_check', ['sku_id' => $sku->id, 'cart_id' => $cart->id, 'ab_variant' => $cart->ab_variant, 'country' => $check->country,
            'utm_source' => $cart->utm['utm_source'] ?? null, 'meta' => ['result' => $check->result]]);

        return redirect()->away(lpath('tiny-house-22/livrare/').'#rezultat', 303);
    }

    /** Cerere de confirmare logistică: intră în CRM, coșul se păstrează, linkul de reluare se trimite după cotare. */
    public function request(ContactRequest $request, LeadIntake $intake)
    {
        $sku = $this->sku();
        $this->mode($sku);
        if ($sku->deliverySeparate()) {
            return $this->separate();
        }
        $cart = $this->carts->current($request);
        $check = $cart?->deliveryCheck;
        if (! $cart || ! $check || $check->result === 'known') {
            return redirect()->away(lpath('tiny-house-22/livrare/'), 303)->with('shop_notice', __('Completează întâi verificarea livrării.'));
        }
        $reasons = array_map(fn ($r) => '- '.(DeliveryResolver::REASONS[$r] ?? $r), $check->reasons ?? []);
        $lead = $intake->submit(new LeadSubmission(
            source: 'logistics',
            name: trim((string) $request->input('name')),
            email: $request->input('email') ?: null,
            phone: $request->input('phone') ?: null,
            location: $check->locality, country: $check->country,
            message: trim("[Cerere de confirmare logistică — casa de 22 m²]\nLocalitate: {$check->locality}, cod poștal: ".($check->postal_code ?: '—')
                ."\nAcces: ".DeliveryResolver::ACCESS[$check->access]."\nTeren: ".DeliveryResolver::GROUND[$check->ground]
                ."\nDe clarificat:\n".implode("\n", $reasons)."\n".trim((string) $request->input('message'))),
            catalogItemId: $sku->catalog_item_id,
            landStatus: $check->ground === 'unknown' ? 'unknown' : 'confirmed',
            accessNotes: DeliveryResolver::ACCESS[$check->access],
            locale: app()->getLocale(), pageUrl: url()->previous(), utm: CartService::utm($request),
            privacyAcknowledged: true, marketingConsent: $request->boolean('marketing'),
            idempotencyKey: 'shop:'.$request->input('idempotency_key'),
            suspectedSpam: $request->filled('website'),
        ));
        $check->forceFill(['lead_id' => $lead->id])->save();
        if ($this->readiness->canAcceptTransfer($sku, app()->getLocale()) && ! $cart->items()->exists()) {
            $this->carts->add($cart, $sku, 1, null); // coșul rămâne pregătit pentru reluare
        }
        $cart->forceFill(['status' => 'awaiting_logistics', 'lead_id' => $lead->id, 'last_activity_at' => now()])->save();
        $this->carts->issueResumeToken($cart);

        return redirect()->away(lpath('tiny-house-22/livrare/').'#rezultat', 303)->with('shop_logistics_ref', $lead->reference);
    }

    /** Link de reluare trimis după cotare: readuce coșul pe dispozitivul curent. */
    public function resume(string $token)
    {
        $this->mode($this->sku());
        $cart = $this->carts->resume($token);
        abort_unless($cart, 404);

        return redirect()->away(lpath('tiny-house-22/livrare/').'#rezultat', 303)->with('shop_notice', __('Am reluat comanda ta. Verifică mai jos costurile confirmate.'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
