<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Package;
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
