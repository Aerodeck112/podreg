<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Package;
use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/** Structural data safe for production: categories (legacy slugs preserved) and package definitions. Idempotent. */
class BaselineSeeder extends Seeder
{
    public function run(): void
    {
        $cats = [
            ['cabane-case', 'cabane-case-lemn', 'Cabane și case din lemn', 1],
            ['casute', 'casute-de-lemn', 'Căsuțe de lemn', 2],
            ['scari', 'scari-interioare-lemn', 'Scări interioare din lemn', 3],
            ['terase-foisoare', 'terase-foisoare', 'Terase și foișoare', 4],
        ];
        foreach ($cats as [$code, $slug, $title, $pos]) {
            Category::firstOrCreate(['code' => $code], [
                'slug' => ['ro' => $slug], 'title' => ['ro' => $title], 'position' => $pos,
                'status' => 'draft', 'published_locales' => [], 'source_key' => 'wp:/'.$slug.'/',
            ]);
        }

        // Setări de preț confirmate de proprietar la 2026-12-31 („rămân cum sunt pe site”). Se creează o singură dată:
        // o valoare schimbată ulterior din administrare nu este suprascrisă la o nouă rulare a seederului.
        $pricing = [
            // cota standard de TVA în România; folosită doar unde regimul de TVA al prețului este cunoscut — de confirmat cu contabilul
            ['pricing.default_vat_rate_bp', 2100, false],
            // tariful generic pe m² de pe site (pagina veche /termeni-si-conditii/: „preț orientativ de … EUR/m², fără TVA”).
            // Folosit numai pe server (deviz trimis pe e-mail); NU apare în HTML/JS/API/PDF/chat.
            ['pricing.generic_rate_minor', 37500, true],
            ['pricing.generic_currency', 'EUR', false],
            ['pricing.generic_vat_mode', 'excluded', false],
            ['pricing.generic_vat_rate_bp', 2100, false],
            ['pricing.generic_confirmed', true, false],
            ['pricing.generic_source', 'confirmare proprietar 2026-12-31: valoarea de pe site (podreg.ro/termeni-si-conditii/, arhivată la import)', false],
        ];
        foreach ($pricing as [$key, $value, $secret]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'group' => 'pricing', 'is_secret' => $secret]);
        }
        Settings::flush();

        Package::firstOrCreate(['code' => 'kit_automontaj_exw'], [
            'title' => ['ro' => 'Pachet de automontaj (kit), EXW Răstolița'],
            'summary' => ['ro' => 'Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.'],
            'includes' => ['ro' => ['Elementele constructive din lemn, pregătite în atelier', 'Manopera de premontaj la sediul producătorului']],
            'excludes' => ['ro' => ['Transportul la amplasament', 'Montajul pe teren', 'Fundația și infrastructura', 'Instalațiile și racordurile']],
            'delivery_terms' => 'EXW Răstolița',
        ]);
        Package::firstOrCreate(['code' => 'finished_product'], [
            'title' => ['ro' => 'Produs finit'],
            'summary' => ['ro' => 'Produs finit cu fișă proprie. Conținutul livrării se stabilește în fișa produsului.'],
        ]);
    }
}
