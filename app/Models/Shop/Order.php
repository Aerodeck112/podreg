<?php

namespace App\Models\Shop;

use App\Domain\Shop\ShopUrl;
use App\Models\Contact;
use App\Models\Lead;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Comandă cu snapshot complet. Statusul financiar e separat de cel de producție/livrare.
 * `paid_minor` se schimbă NUMAI prin PaymentLedger (încasări confirmate din extras).
 */
class Order extends Model
{
    public const FINANCIAL = [
        'awaiting_payment' => 'În așteptarea plății',
        'in_verification' => 'În verificare',
        'partially_paid' => 'Plătită parțial',
        'paid' => 'Plătită integral',
        'deposit_paid' => 'Avans încasat',
        'refunded' => 'Restituită',
        'cancelled' => 'Anulată',
    ];

    public const FULFILLMENT = [
        'reserved' => 'Rezervare temporară',
        'expired' => 'Rezervare expirată',
        'confirmed' => 'Confirmată',
        'in_production' => 'În producție',
        'ready' => 'Pregătită',
        'transport_scheduled' => 'Transport programat',
        'delivered' => 'Livrată',
        'handed_over' => 'Predată',
        'cancelled' => 'Anulată',
    ];

    /** Tranziții manuale permise (rezervarea→confirmată se face doar prin încasare confirmată). */
    public const TRANSITIONS = [
        'confirmed' => ['in_production', 'ready'],
        'in_production' => ['ready'],
        'ready' => ['transport_scheduled'],
        'transport_scheduled' => ['delivered'],
        'delivered' => ['handed_over'],
    ];

    /** O comandă neplătită mai veche de atâtea zile este evidențiată în admin (rezervările fără termen nu expiră singure). */
    public const STALE_UNPAID_DAYS = 7;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'customer' => 'array', 'billing' => 'array', 'site' => 'array', 'utm' => 'array',
            'product_snapshot' => 'array', 'price_snapshot' => 'array', 'delivery_snapshot' => 'array',
            'terms_snapshot' => 'array', 'bank_snapshot' => 'array', 'fx_snapshot' => 'array',
            'total_price_minor' => 'integer', 'total_minor' => 'integer', 'deposit_minor' => 'integer', 'paid_minor' => 'integer',
            'qty' => 'integer', 'lead_time_days' => 'integer', 'launch_price' => 'boolean', 'reserved_until' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function sku()
    {
        return $this->belongsTo(Sku::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function installments()
    {
        return $this->hasMany(OrderInstallment::class)->orderBy('position');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    public function proofs()
    {
        return $this->hasMany(PaymentProof::class)->latest();
    }

    public function reservation()
    {
        return $this->hasOne(StockReservation::class)->latestOfMany();
    }

    public function exceptions()
    {
        return $this->hasMany(PaymentException::class);
    }

    /** Unități luate efectiv din stoc (0 pentru comenzile „la comandă”). */
    /** Neplătită, încă rezervată, mai veche de STALE_UNPAID_DAYS: cere o decizie manuală (contactare / anulare). */
    public function isStaleUnpaid(): bool
    {
        return $this->fulfillment_status === 'reserved' && $this->paid_minor < $this->deposit_minor
            && $this->created_at && $this->created_at->lt(now()->subDays(self::STALE_UNPAID_DAYS));
    }

    public function scopeStaleUnpaid($q)
    {
        return $q->where('fulfillment_status', 'reserved')->whereColumn('paid_minor', '<', 'deposit_minor')
            ->where('created_at', '<', now()->subDays(self::STALE_UNPAID_DAYS));
    }

    public function stockQty(): int
    {
        return $this->supply === 'made_to_order' ? 0 : (int) $this->qty;
    }

    /** Restul se achită conform contractului: registrul comenzii ține numai avansul, în moneda lui. */
    public function balanceByContract(): bool
    {
        return $this->balance_mode === 'contract';
    }

    /** Totalul produsului în moneda prețului (cu TVA), așa cum a fost la plasare. */
    public function totalPrice(): Money
    {
        return Money::of($this->total_price_minor, $this->price_currency);
    }

    /** Suma urmărită în registru; la „rest conform contractului” este avansul, nu prețul casei. */
    public function total(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    public function paid(): Money
    {
        return Money::of($this->paid_minor, $this->currency);
    }

    public function deposit(): Money
    {
        return Money::of($this->deposit_minor, $this->currency);
    }

    /** Sold rămas după încasările confirmate (niciodată negativ; surplusul apare ca diferență). */
    public function balance(): Money
    {
        return Money::of(max(0, $this->total_minor - $this->paid_minor), $this->currency);
    }

    /** Cât mai e de virat acum pentru etapa curentă. */
    public function dueNow(): Money
    {
        return Money::of(max(0, $this->deposit_minor - $this->paid_minor), $this->currency);
    }

    /**
     * Sumele comenzii așa cum sunt ACUM, pentru payloadul unui e-mail din outbox (QA M5): mesajul se redă mai târziu
     * (coadă, cron, reîncercări) și trebuie să arate starea din clipa evenimentului, nu pe cea de la trimitere.
     *
     * @return array<string,mixed>
     */
    public function amountsSnapshot(): array
    {
        $due = $this->dueNow()->minor > 0 ? $this->dueNow()->minor : $this->balance()->minor;

        return [
            'currency' => $this->currency,
            'balance_mode' => $this->balance_mode ?: 'ledger',
            'price_currency' => $this->price_currency,
            'total_price_minor' => (int) $this->total_price_minor,
            'net_price_minor' => $this->price_snapshot['net_minor'] ?? null,
            'vat_price_minor' => $this->price_snapshot['vat_minor'] ?? null,
            'vat_rate_bp' => $this->price_snapshot['vat_rate_bp'] ?? null,
            'total_minor' => (int) $this->total_minor,
            'deposit_minor' => (int) $this->deposit_minor,
            'paid_minor' => (int) $this->paid_minor,
            'balance_minor' => $this->balance()->minor,
            'due_now_minor' => $due,
            'balance_after_minor' => max(0, $this->balance()->minor - $due),
            'payment_choice' => $this->payment_choice,
            'fulfillment_status' => $this->fulfillment_status,
            'reserved_until' => $this->reserved_until?->toIso8601String(),
            'taken_at' => now()->toIso8601String(),
        ];
    }

    /** Snapshotul din payload, completat (pentru mesajele vechi, fără snapshot) cu starea curentă. */
    public function amountsFor(array $payload): array
    {
        $a = $payload['amounts'] ?? null;

        return is_array($a) && isset($a['total_minor'], $a['currency']) ? $a + $this->amountsSnapshot() : $this->amountsSnapshot();
    }

    public function overpaid(): Money
    {
        return Money::of(max(0, $this->paid_minor - $this->total_minor), $this->currency);
    }

    public function financialLabel(): string
    {
        return __(self::FINANCIAL[$this->financial_status] ?? $this->financial_status);
    }

    public function fulfillmentLabel(): string
    {
        return __(self::FULFILLMENT[$this->fulfillment_status] ?? $this->fulfillment_status);
    }

    /** Token determinist (HMAC cu cheia aplicației); în DB stă doar hash-ul. */
    public function accessToken(): string
    {
        return self::makeToken($this->uuid, $this->token_version);
    }

    public static function makeToken(string $uuid, int $version): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'order|'.$uuid.'|'.$version, (string) config('app.key'), true)), '+/', '-_'), '=');
    }

    public static function findByToken(string $token): ?self
    {
        if (! preg_match('/^[A-Za-z0-9_-]{30,64}$/', $token)) {
            return null;
        }

        return static::where('access_token_hash', hash('sha256', $token))->first();
    }

    /** Cale relativă (pentru redirecționări și linkuri în pagină). */
    public function accessPath(?string $suffix = null): string
    {
        return lpath('comanda/'.$this->accessToken().'/'.($suffix ?? ''), $this->locale);
    }

    /** URL absolut (pentru e-mailuri). */
    public function accessUrl(?string $suffix = null): string
    {
        return ShopUrl::abs('comanda/'.$this->accessToken().'/'.($suffix ?? ''), $this->locale);
    }
}
