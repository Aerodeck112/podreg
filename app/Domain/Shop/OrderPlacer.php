<?php

namespace App\Domain\Shop;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Outbox\Outbox;
use App\Models\Shop\Cart;
use App\Models\Shop\Order;
use App\Models\Shop\StockReservation;
use App\Models\Shop\TermsVersion;
use App\Models\User;
use App\Support\Reference;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crearea ATOMICĂ a comenzii: stoc (update condiționat — ultima unitate nu se vinde de două ori), număr unic,
 * snapshot produs+preț+livrare+termeni+cont bancar, lead (LeadIntake, sursa „checkout”), tranșe, rezervare cu
 * termen, notificări (outbox). Serverul recalculează tot; clientul trimite doar alegeri și date de identificare.
 *
 * Comanda „la comandă” (stoc 0, produs cu termen de execuție) NU consumă stoc: are o rezervare de 0 unități, numai
 * pentru termenul de plată. Prețul de lansare limitat se verifică sub blocare: al (N+1)-lea contract nu îl primește.
 * La livrarea „calculată separat” nu există verificare de livrare: transportul nu intră în totalul comenzii.
 */
class OrderPlacer
{
    public function __construct(
        private SkuReadiness $readiness,
        private SkuPricing $pricing,
        private LeadIntake $intake,
        private Outbox $outbox,
        private ShopTracker $tracker,
        private LaunchOffer $launch,
    ) {}

    /**
     * @param  array  $d  date validate: customer_type, name, email, phone, company_name, company_tax_id, company_reg_no,
     *                    billing[], site[], payment_choice, terms_version_id, price_hash
     *
     * @throws ShopException
     */
    public function place(Cart $cart, array $d, string $locale, ?string $idempotencyKey = null): Order
    {
        if ($idempotencyKey && ($existing = Order::where('idempotency_key', $idempotencyKey)->first())) {
            return $existing; // dublu click
        }
        $line = $cart->items()->with('sku.item')->first();
        if (! $line || $cart->status === 'converted') {
            throw new ShopException('cart_empty', __('Coșul este gol.'));
        }
        $sku = $line->sku;
        $qty = $line->qty;

        if ($blockers = $this->readiness->transferBlockers($sku, $locale)) {
            if (array_keys($blockers) === ['launch_exhausted']) {
                throw new ShopException('launch_exhausted', __('Contractele la preț de lansare au fost ocupate între timp. Trimite-ne o cerere și revenim cu o ofertă.'), ['blockers' => ['launch_exhausted']]);
            }
            throw new ShopException(array_key_exists('out_of_stock', $blockers) && count($blockers) === 1 ? 'out_of_stock' : 'transfer_not_available',
                array_key_exists('out_of_stock', $blockers) && count($blockers) === 1
                    ? __('Ne pare rău, produsul nu mai este disponibil. Ultima unitate a fost rezervată de altă comandă.')
                    : __('Comanda prin transfer bancar nu este disponibilă momentan. Poți trimite o cerere de informare.'),
                ['blockers' => array_keys($blockers)]);
        }
        $check = $sku->deliverySeparate() ? null : $cart->deliveryCheck;
        $totals = $this->pricing->totals($sku, $qty, $check);
        if (! $totals->isComplete || ! $totals->payable()) {
            throw new ShopException('total_incomplete', __('Costul livrării nu este încă confirmat. Fără toate costurile obligatorii nu putem emite instrucțiuni de plată.'));
        }
        if (! hash_equals($totals->priceHash, (string) ($d['price_hash'] ?? ''))) {
            throw new ShopException('price_changed', __('Prețul sau costurile s-au actualizat de când ai deschis pagina. Verifică rezumatul și confirmă din nou.'));
        }
        $terms = TermsVersion::current('shop_terms', $locale);
        if (! $terms || (int) ($d['terms_version_id'] ?? 0) !== $terms->id) {
            throw new ShopException('terms_changed', __('Termenii au fost actualizați. Citește versiunea curentă și confirmă din nou.'));
        }
        $plan = PaymentPlan::for($sku, $totals->payable());
        $dueNow = $plan->dueNow((string) $d['payment_choice']);
        $supply = $totals->supply ?? 'stock'; // fără stoc și fără „la comandă”: UPDATE-ul condiționat de mai jos refuză comanda
        $launchPrice = $totals->launchPrice;

        try {
            return DB::transaction(function () use ($cart, $d, $locale, $idempotencyKey, $sku, $qty, $check, $totals, $terms, $plan, $dueNow, $supply, $launchPrice) {
                if ($supply === 'stock') {
                    // ultima unitate: un singur UPDATE condiționat — a doua comandă simultană nu găsește rând
                    $taken = DB::table('skus')->where('id', $sku->id)->where('status', 'active')->where('stock_qty', '>=', $qty)
                        ->update(['stock_qty' => DB::raw('stock_qty - '.(int) $qty), 'updated_at' => now()]);
                    if ($taken !== 1) {
                        // stocul s-a terminat între timp: dacă produsul se face și la comandă, clientul reconfirmă noul termen
                        throw $sku->madeToOrderAvailable()
                            ? new ShopException('price_changed', __('Ultima bucată din stoc tocmai a fost rezervată. Produsul rămâne disponibil la comandă: verifică termenul de execuție și confirmă din nou.'))
                            : new ShopException('out_of_stock', __('Ne pare rău, produsul nu mai este disponibil. Ultima unitate a fost rezervată de altă comandă.'));
                    }
                } else {
                    // la comandă: nu se atinge stocul; blocăm rândul doar ca verificările de mai jos să fie seriale
                    if (! DB::table('skus')->where('id', $sku->id)->where('status', 'active')->lockForUpdate()->exists()) {
                        throw new ShopException('transfer_not_available', __('Comanda prin transfer bancar nu este disponibilă momentan. Poți trimite o cerere de informare.'));
                    }
                }
                // preț de lansare: recitit sub blocarea rândului SKU, ca două comenzi simultane să nu ia același ultim loc
                if ($launchPrice && ! $this->launch->available($sku->fresh(), $qty)) {
                    throw new ShopException('launch_exhausted', __('Contractele la preț de lansare au fost ocupate între timp. Trimite-ne o cerere și revenim cu o ofertă.'));
                }

                $number = Reference::next('order', 'CMD');
                $isCompany = $d['customer_type'] === 'company';
                $customer = array_filter([
                    'name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'],
                    'company_name' => $isCompany ? ($d['company_name'] ?? null) : null,
                    'company_tax_id' => $isCompany ? ($d['company_tax_id'] ?? null) : null,
                    'company_reg_no' => $isCompany ? ($d['company_reg_no'] ?? null) : null,
                ], fn ($v) => $v !== null && $v !== '');
                $title = $sku->c('name', $locale) ?: $sku->item?->t('title', $locale) ?: $sku->code;
                // „fără termen de rezervare”: nicio scadență; rezervarea se eliberează numai manual (anulare din admin)
                $reservedUntil = $sku->reservationOpenEnded() ? null : now()->addHours($sku->reservation_hours);
                $followUpAt = $reservedUntil ?? now()->addDays(Order::STALE_UNPAID_DAYS);

                $lead = $this->intake->submit(new LeadSubmission(
                    source: 'checkout', name: $d['name'], email: $d['email'], phone: $d['phone'],
                    location: $d['site']['locality'] ?? null, country: $d['site']['country'] ?? null,
                    message: "Comandă {$number}: {$title} × {$qty}. Plată aleasă: ".($d['payment_choice'] === 'deposit' ? 'avans' : 'integral').' prin transfer bancar.',
                    catalogItemId: $sku->catalog_item_id, landStatus: 'confirmed',
                    accessNotes: $d['site']['notes'] ?? null, locale: $locale, pageUrl: $d['page_url'] ?? null, utm: $cart->utm ?? [],
                    privacyAcknowledged: true, idempotencyKey: $idempotencyKey ? 'order:'.$idempotencyKey : null,
                    estimateTotalMinor: ($plan->balanceByContract ? $plan->totalPrice : $plan->total)->minor,
                    estimateCurrency: ($plan->balanceByContract ? $plan->totalPrice : $plan->total)->currency,
                    notifyClient: false, // clientul primește e-mailul comenzii, nu confirmarea generică
                ));
                // comanda intră la om indiferent de scor
                $lead->forceFill(['needs_human' => true, 'next_action' => 'Verifică plata comenzii '.$number, 'next_action_at' => $followUpAt])->save();
                if ($isCompany && $lead->contact && ! $lead->contact->company_name) {
                    $lead->contact->forceFill(['type' => 'company', 'company_name' => $customer['company_name'] ?? null,
                        'company_tax_id' => $customer['company_tax_id'] ?? null, 'company_reg_no' => $customer['company_reg_no'] ?? null])->save();
                }
                if ($lead->contact && ! $lead->contact->billing_address) {
                    $lead->contact->forceFill(['billing_address' => $d['billing']])->save();
                }

                $uuid = (string) Str::uuid();
                $order = Order::create([
                    'uuid' => $uuid, 'number' => $number, 'token_version' => 1,
                    'access_token_hash' => hash('sha256', Order::makeToken($uuid, 1)),
                    'sku_id' => $sku->id, 'qty' => $qty, 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id,
                    'cart_id' => $cart->id, 'delivery_check_id' => $check?->id,
                    'supply' => $supply, 'lead_time_days' => $supply === 'made_to_order' ? $sku->lead_time_days : null, 'launch_price' => $launchPrice,
                    'customer_type' => $d['customer_type'], 'customer' => $customer, 'billing' => $d['billing'], 'site' => $d['site'], 'locale' => $locale,
                    'price_currency' => $plan->totalPrice->currency, 'total_price_minor' => $plan->totalPrice->minor,
                    'currency' => $plan->total->currency, 'total_minor' => $plan->total->minor,
                    'deposit_minor' => $dueNow->minor, 'paid_minor' => 0, 'payment_choice' => $d['payment_choice'],
                    'balance_mode' => $plan->balanceByContract ? 'contract' : 'ledger',
                    'product_snapshot' => [
                        'sku_id' => $sku->id, 'sku_code' => $sku->code, 'catalog_item_id' => $sku->catalog_item_id, 'title' => $title,
                        'sheet' => $sku->content[$locale] ?? null,
                    ],
                    'price_snapshot' => $totals->toSnapshot($locale),
                    'delivery_snapshot' => $check && ! $totals->deliverySeparate ? [
                        'delivery_check_id' => $check->id, 'zone' => $check->zone?->name, 'country' => $check->country, 'locality' => $check->locality,
                        'postal_code' => $check->postal_code, 'access' => $check->access, 'ground' => $check->ground,
                        'quoted' => $check->quoted_at !== null, 'quote_note' => $check->quote_note,
                    ] : [
                        // transport și descărcare calculate separat: nu există cost în această comandă
                        'mode' => 'separate', 'delivery_check_id' => null, 'country' => $d['site']['country'] ?? null, 'locality' => $d['site']['locality'] ?? null,
                        'postal_code' => $d['site']['postal_code'] ?? null, 'placement' => $d['site']['placement'] ?? null, 'quoted' => false,
                    ],
                    'terms_snapshot' => ['terms_version_id' => $terms->id, 'code' => $terms->code, 'version' => $terms->version, 'title' => $terms->title,
                        'body_sha256' => $terms->body_sha256, 'accepted_at' => now()->toIso8601String()],
                    'bank_snapshot' => $plan->bank->snapshot(),
                    'fx_snapshot' => $plan->fx,
                    'terms_version_id' => $terms->id, 'bank_account_id' => $plan->bank->id,
                    'payment_reference' => $number,
                    'financial_status' => 'awaiting_payment', 'fulfillment_status' => 'reserved', 'reserved_until' => $reservedUntil,
                    'ab_variant' => $cart->ab_variant, 'utm' => $cart->utm, 'idempotency_key' => $idempotencyKey,
                ]);

                if ($plan->balanceByContract) {
                    // restul nu are cifră în moneda avansului: există o singură tranșă, avansul
                    $order->installments()->create(['position' => 1, 'kind' => 'deposit', 'amount_minor' => $dueNow->minor, 'currency' => $dueNow->currency, 'due_at' => $reservedUntil]);
                } elseif ($d['payment_choice'] === 'deposit') {
                    $order->installments()->create(['position' => 1, 'kind' => 'deposit', 'amount_minor' => $dueNow->minor, 'currency' => $dueNow->currency, 'due_at' => $reservedUntil]);
                    $order->installments()->create(['position' => 2, 'kind' => 'balance', 'amount_minor' => $plan->total->minus($dueNow)->minor, 'currency' => $dueNow->currency, 'due_at' => null]);
                } else {
                    $order->installments()->create(['position' => 1, 'kind' => 'full', 'amount_minor' => $dueNow->minor, 'currency' => $dueNow->currency, 'due_at' => $reservedUntil]);
                }
                // rezervarea ține termenul de plată; pentru „la comandă” are 0 unități (nu blochează și nu eliberează stoc)
                StockReservation::create(['order_id' => $order->id, 'sku_id' => $sku->id, 'qty' => $order->stockQty(), 'status' => 'active', 'expires_at' => $reservedUntil]);
                $cart->forceFill(['status' => 'converted', 'lead_id' => $lead->id])->save();

                $lead->log('order_placed', "Comandă {$number} plasată (în așteptarea plății). ".($reservedUntil ? 'Rezervare până la '.$reservedUntil->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i').'.' : 'Rezervare fără termen: se eliberează numai prin anulare manuală.'), ['order_id' => $order->id], null);
                Audit::log('shop.order.placed', $order, null, ['number' => $number, 'total_minor' => $order->total_minor, 'currency' => $order->currency, 'deposit_minor' => $order->deposit_minor,
                    'price_currency' => $order->price_currency, 'total_price_minor' => $order->total_price_minor, 'balance_mode' => $order->balance_mode]);

                $amounts = $order->fresh()->amountsSnapshot(); // sumele de la plasare călătoresc cu mesajul (QA M5)
                $this->outbox->queue('order.placed_client', $d['email'], ['order_id' => $order->id, 'reference' => $number, 'amounts' => $amounts], $order, $locale, "order:{$order->id}:placed:client");
                foreach (self::internalRecipients($lead->assigned_to) as $to) {
                    $this->outbox->queue('order.placed_internal', $to, ['order_id' => $order->id, 'reference' => $number, 'amounts' => $amounts], $order, 'ro', "order:{$order->id}:placed:internal:{$to}");
                }
                // comandă în așteptare ≠ venit
                $this->tracker->record('order_placed', ['sku_id' => $sku->id, 'order_id' => $order->id, 'cart_id' => $cart->id, 'ab_variant' => $cart->ab_variant,
                    'country' => $check?->country ?? ($d['site']['country'] ?? null), 'utm_source' => $cart->utm['utm_source'] ?? null, 'value_minor' => $order->total_minor, 'currency' => $order->currency,
                    'is_revenue' => false, 'meta' => ['payment_choice' => $order->payment_choice, 'supply' => $supply]]);

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($idempotencyKey && ($existing = Order::where('idempotency_key', $idempotencyKey)->first())) {
                return $existing;
            }
            throw $e;
        }
    }

    /** Responsabilul din setări + adresele de notificare (shop.* dacă există, altfel cele din CRM). @return string[] */
    public static function internalRecipients(?int $assigneeId = null): array
    {
        $to = array_filter((array) (Settings::get('shop.notification_emails') ?: Settings::get('crm.notification_emails', [])));
        $responsible = Settings::get('shop.responsible_user_id') ?: $assigneeId;
        if ($responsible && ($u = User::find($responsible)) && $u->is_active) {
            $to[] = $u->email;
        }

        return array_values(array_unique($to));
    }

    /** @return string[] */
    public static function financeRecipients(): array
    {
        return User::where('is_active', true)->whereIn('role', ['finance', 'admin', 'superadmin'])->pluck('email')->unique()->values()->all();
    }
}
