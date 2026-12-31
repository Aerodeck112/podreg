<?php

namespace App\Domain\Shop;

use App\Models\Shop\Order;
use App\Models\Shop\Sku;

/**
 * Preț de lansare limitat la N contracte (ex. „primele 10 contracte”).
 *
 * Contorul numără CONTRACTE CONFIRMATE DE OM: comenzi la preț de lansare a căror încasare a fost confirmată din
 * extras (statusul „Confirmată” sau ulterior) + contractele semnate în afara site-ului, introduse manual în admin.
 * Comenzile plasate și încă neplătite NU intră în contor, dar țin temporar un loc (până la expirarea rezervării),
 * ca al (N+1)-lea client să nu primească prețul de lansare. După epuizare nu există preț public: produsul trece
 * pe „Necesită ofertă” până când un om aprobă un preț nou și scoate limita din fișa produsului.
 */
class LaunchOffer
{
    /** Statusuri care înseamnă contract confirmat (încasare confirmată de rolul financiar). */
    public const CONFIRMED = ['confirmed', 'in_production', 'ready', 'transport_scheduled', 'delivered', 'handed_over'];

    public function applies(Sku $sku): bool
    {
        return $sku->launch_limit !== null;
    }

    /** Contracte confirmate la preț de lansare (site + introduse manual). */
    public function confirmed(Sku $sku): int
    {
        return (int) $sku->launch_offline_contracts
            + Order::where('sku_id', $sku->id)->where('launch_price', true)->whereIn('fulfillment_status', self::CONFIRMED)->sum('qty');
    }

    /** Locuri ținute temporar de comenzi plasate, cu rezervare activă, încă neconfirmate. */
    public function held(Sku $sku): int
    {
        return (int) Order::where('sku_id', $sku->id)->where('launch_price', true)->where('fulfillment_status', 'reserved')->sum('qty');
    }

    /** Toate cele N contracte sunt confirmate: oferta de lansare s-a încheiat. */
    public function exhausted(Sku $sku): bool
    {
        return $this->applies($sku) && $this->confirmed($sku) >= $sku->launch_limit;
    }

    /** Se mai poate plasa ACUM o comandă de `qty` bucăți la prețul de lansare? (true și când nu există ofertă de lansare) */
    public function available(Sku $sku, int $qty = 1): bool
    {
        return ! $this->applies($sku) || $this->confirmed($sku) + $this->held($sku) + max(1, $qty) <= $sku->launch_limit;
    }

    /** Locuri rămase după contractele confirmate (pentru afișare, numai dacă proprietarul a bifat-o). */
    public function remaining(Sku $sku): ?int
    {
        return $this->applies($sku) ? max(0, $sku->launch_limit - $this->confirmed($sku)) : null;
    }

    /** Datele publice ale ofertei; NULL dacă SKU-ul nu are ofertă de lansare. Numărul rămas apare doar la cerere. */
    public function publicState(Sku $sku): ?array
    {
        if (! $this->applies($sku)) {
            return null;
        }

        return [
            'limit' => (int) $sku->launch_limit,
            'available' => $this->available($sku),
            'exhausted' => $this->exhausted($sku),
            'remaining' => $sku->launch_show_remaining ? $this->remaining($sku) : null,
        ];
    }
}
