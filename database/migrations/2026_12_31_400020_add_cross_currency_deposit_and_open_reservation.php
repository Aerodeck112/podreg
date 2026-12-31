<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Magazin — două reguli de plată explicite (decizia proprietarului pentru Tiny House 22 m²: „avans 5.000 RON, fără
 * termen de rezervare”):
 *  - `skus.deposit_currency`: avans FIX într-o altă monedă decât prețul, FĂRĂ conversie valutară. Comanda cere doar
 *    avansul (în moneda lui, pe contul din acea monedă); totalul rămâne în moneda prețului, iar restul se achită
 *    conform contractului, fără o cifră calculată în altă monedă (`orders.balance_mode = contract`);
 *  - `skus.reservation_no_expiry`: rezervarea nu expiră automat (se eliberează numai manual). `reservation_hours` NULL
 *    fără acest câmp rămâne „neconfigurat” și blochează comanda.
 * Valorile implicite păstrează comportamentul existent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skus', function (Blueprint $t) {
            $t->char('deposit_currency', 3)->nullable(); // NULL = avansul este în moneda de plată
            $t->boolean('reservation_no_expiry')->default(false);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->string('balance_mode', 20)->default('ledger'); // ledger = restul e în registru | contract = restul se achită conform contractului
        });
    }

    public function down(): void
    {
        Schema::table('skus', fn (Blueprint $t) => $t->dropColumn(['deposit_currency', 'reservation_no_expiry']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('balance_mode'));
    }
};
