<?php

namespace App\Domain\Shop;

use App\Domain\Outbox\Outbox;
use App\Models\Shop\Cart;
use App\Models\Shop\DeliveryCheck;
use App\Models\Shop\DeliveryZone;
use App\Models\Shop\Sku;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Verificarea livrării. Rezultat „known” numai când TOATE costurile obligatorii sunt cunoscute și răspunsurile
 * despre acces și teren nu cer verificare; altfel „needs_quote” (cerere de confirmare logistică), niciodată un total parțial.
 * Costurile din delivery_checks sunt exprimate în moneda și regimul TVA al prețului produsului.
 */
class DeliveryResolver
{
    public const ACCESS = ['ok' => 'Da, un camion cu macara poate ajunge lângă locul casei', 'limited' => 'Accesul este îngust, în pantă sau cu obstacole', 'unknown' => 'Nu știu'];

    public const GROUND = ['ready' => 'Terenul este pregătit și există suportul pentru casă', 'not_ready' => 'Terenul nu este încă pregătit', 'unknown' => 'Nu știu'];

    public const REASONS = [
        'zone_unknown' => 'Pentru această zonă costul de livrare se stabilește prin cotare.',
        'not_served' => 'Momentan nu livrăm în această zonă.',
        'access_limited' => 'Accesul descris trebuie verificat de echipa de transport.',
        'access_unknown' => 'Accesul camionului trebuie verificat împreună (fotografii ale drumului).',
        'ground_not_ready' => 'Terenul și suportul trebuie pregătite înainte de programarea livrării.',
        'ground_unknown' => 'Starea terenului trebuie verificată împreună.',
        'transport_unknown' => 'Costul transportului necesită cotare.',
        'crane_unknown' => 'Costul macaralei necesită cotare.',
        'assembly_unknown' => 'Costul amplasării/montajului necesită cotare.',
        'price_unavailable' => 'Prețul produsului nu este încă publicat.',
        'zone_currency_mismatch' => 'Costurile zonei trebuie reconfirmate (monedă sau TVA diferite de ale produsului).',
    ];

    public function __construct(private SkuPricing $pricing, private Outbox $outbox) {}

    public function zoneFor(Sku $sku, string $country, ?string $postal): ?DeliveryZone
    {
        $postal = strtoupper(preg_replace('/\s+/', '', (string) $postal));

        return DeliveryZone::query()
            ->where('country', strtoupper($country))->where('is_active', true)->whereNotNull('approved_at')
            ->where(fn ($q) => $q->where('sku_id', $sku->id)->orWhereNull('sku_id'))
            ->get()
            ->filter(fn (DeliveryZone $z) => $z->postal_prefix === null || $z->postal_prefix === '' || ($postal !== '' && str_starts_with($postal, strtoupper($z->postal_prefix))))
            ->sortByDesc(fn (DeliveryZone $z) => [strlen((string) $z->postal_prefix), $z->sku_id ? 1 : 0])
            ->first();
    }

    public function check(Sku $sku, string $country, ?string $locality, ?string $postal, string $access, string $ground, ?Cart $cart = null): DeliveryCheck
    {
        $zone = $this->zoneFor($sku, $country, $postal);
        $price = $this->pricing->confirmedPrice($sku);
        $reasons = [];
        $result = 'known';
        $t = $c = $a = null;

        if (! $zone) {
            $reasons[] = 'zone_unknown';
        } elseif (! $zone->is_served) {
            $reasons[] = 'not_served';
            $result = 'not_served';
        } else {
            if (! $price) {
                $reasons[] = 'price_unavailable';
            } elseif ($zone->currency !== $price->currency || $zone->vat_mode !== $price->vat_mode || $zone->vat_rate_bp !== $price->vat_rate_bp) {
                $reasons[] = 'zone_currency_mismatch';
            } else {
                $t = $zone->transport_minor;
                $c = $zone->crane_required ? $zone->crane_minor : null;
                $a = $zone->assembly_required ? $zone->assembly_minor : null;
                if ($t === null) {
                    $reasons[] = 'transport_unknown';
                }
                if ($zone->crane_required && $c === null) {
                    $reasons[] = 'crane_unknown';
                }
                if ($zone->assembly_required && $a === null) {
                    $reasons[] = 'assembly_unknown';
                }
            }
        }
        if ($access !== 'ok') {
            $reasons[] = $access === 'limited' ? 'access_limited' : 'access_unknown';
        }
        if ($ground !== 'ready') {
            $reasons[] = $ground === 'not_ready' ? 'ground_not_ready' : 'ground_unknown';
        }
        if ($result !== 'not_served' && $reasons !== []) {
            $result = 'needs_quote';
        }
        $known = $result === 'known';

        $check = DeliveryCheck::create([
            'cart_id' => $cart?->id, 'sku_id' => $sku->id, 'delivery_zone_id' => $zone?->id,
            'country' => strtoupper($country), 'locality' => $locality, 'postal_code' => $postal,
            'access' => $access, 'ground' => $ground, 'result' => $result, 'reasons' => $reasons ?: null,
            // costurile parțiale NU se păstrează pe o verificare incompletă: nu există total parțial
            'transport_minor' => $known ? $t : null, 'crane_minor' => $known ? $c : null, 'assembly_minor' => $known ? $a : null,
            'currency' => $known ? $price->currency : null,
        ]);
        if ($cart) {
            $cart->forceFill(['delivery_check_id' => $check->id, 'last_activity_at' => now()])->save();
        }

        return $check;
    }

    /**
     * Cotație manuală după cererea de confirmare logistică: completează costurile, generează linkul de reluare
     * și îl trimite clientului (dacă cererea are e-mail).
     *
     * @throws ShopException
     */
    public function quote(DeliveryCheck $check, User $user, int $transportMinor, ?int $craneMinor, ?int $assemblyMinor, ?string $validUntil = null, ?string $note = null): DeliveryCheck
    {
        if (! $user->allows('shop.manage')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să introduci cotații logistice.'));
        }
        $price = $this->pricing->confirmedPrice($check->sku);
        if (! $price) {
            throw new ShopException('price_not_confirmed', __('Cotația se exprimă în moneda prețului aprobat; produsul nu are încă preț aprobat.'));
        }
        if ($transportMinor < 0 || ($craneMinor ?? 0) < 0 || ($assemblyMinor ?? 0) < 0) {
            throw new ShopException('invalid_amount', __('Sumele nu pot fi negative.'));
        }

        return DB::transaction(function () use ($check, $user, $transportMinor, $craneMinor, $assemblyMinor, $validUntil, $note, $price) {
            $before = $check->only(['result', 'transport_minor', 'crane_minor', 'assembly_minor', 'currency']);
            $check->forceFill([
                'result' => 'known', 'transport_minor' => $transportMinor, 'crane_minor' => $craneMinor, 'assembly_minor' => $assemblyMinor,
                'currency' => $price->currency, 'quoted_by' => $user->id, 'quoted_at' => now(), 'quote_valid_until' => $validUntil, 'quote_note' => $note,
            ])->save();
            Audit::log('shop.delivery.quoted', $check, $before, $check->only(array_keys($before)), $user->id);

            $cart = $check->cart;
            if ($cart && in_array($cart->status, ['open', 'awaiting_logistics', 'abandoned'], true)) {
                $carts = app(CartService::class);
                $carts->issueResumeToken($cart);
                $lead = $check->lead;
                if ($lead?->email) {
                    $this->outbox->queue('order.logistics_quoted', $lead->email, ['lead_id' => $lead->id, 'cart_id' => $cart->id, 'delivery_check_id' => $check->id, 'reference' => $lead->reference],
                        $lead, $cart->locale, "shop:quote:{$check->id}:".$check->quoted_at->timestamp);
                    $lead->log('logistics_quoted', 'Cotație logistică introdusă; link de reluare a comenzii trimis clientului.', ['delivery_check_id' => $check->id], $user->id);
                }
            }

            return $check;
        });
    }
}
