<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Magazin — reguli comerciale editabile din admin (Tiny House 22 m², oferta de lansare 2027):
 *  - preț de lansare limitat la N contracte confirmate (după epuizare: „Necesită ofertă”, fără preț inventat);
 *  - disponibilitate „la comandă” cu termen de execuție când stocul este 0 (nu consumă stoc);
 *  - livrare „calculată separat” (transportul nu intră în totalul comenzii).
 * Valorile implicite păstrează comportamentul existent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skus', function (Blueprint $t) {
            $t->unsignedInteger('launch_limit')->nullable(); // NULL = fără ofertă de lansare
            $t->unsignedInteger('launch_offline_contracts')->default(0); // contracte semnate în afara site-ului, introduse de om
            $t->boolean('launch_show_remaining')->default(false); // afișarea publică a locurilor rămase (implicit ascuns)
            $t->boolean('backorder_enabled')->default(false); // comandabil „la comandă” când stocul e 0
            $t->unsignedInteger('lead_time_days')->nullable(); // termen de execuție pentru „la comandă”
            $t->string('delivery_mode', 20)->default('zones'); // zones = cost pe zonă în total | separate = calculat separat
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->string('supply', 20)->default('stock'); // stock | made_to_order
            $t->unsignedInteger('lead_time_days')->nullable(); // termenul de execuție văzut la plasare
            $t->boolean('launch_price')->default(false)->index(); // comandă plasată la prețul de lansare
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['launch_price']);
            $t->dropColumn(['supply', 'lead_time_days', 'launch_price']);
        });
        Schema::table('skus', function (Blueprint $t) {
            $t->dropColumn(['launch_limit', 'launch_offline_contracts', 'launch_show_remaining', 'backorder_enabled', 'lead_time_days', 'delivery_mode']);
        });
    }
};
