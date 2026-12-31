<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Wp\SpecExtractor;
use PHPUnit\Framework\TestCase;

class SpecExtractorTest extends TestCase
{
    public function test_fills_only_explicitly_labelled_unambiguous_values(): void
    {
        $r = SpecExtractor::fromText("Suprafață construită: 57,75 m²\nSuprafață utilă: 51,25 m²\nRegim de înălțime: parter, un singur nivel\nDimensiuni exterioare: 7,52 × 7,84 m\nTerasă acoperită opțională: 16,50 m², neinclusă în prețul afișat");
        $this->assertSame(['area_built_m2' => '57.75', 'area_useful_m2' => '51.25', 'dimensions' => '7,52 × 7,84 m', 'levels' => 1, 'area_terrace_m2' => '16.50', 'terrace_is_optional' => true], $r['values']);
        $this->assertSame('Suprafață construită: 57,75 m²', $r['sources']['area_built_m2']);
        $this->assertSame('Terasă acoperită opțională: 16,50 m², neinclusă în prețul afișat', $r['sources']['area_terrace_m2']);

        $this->assertSame(['area_built_m2' => '110.16', 'levels' => 2], SpecExtractor::fromText("Suprafata construita: 110,16 m2\nEtaje: parter + etaj")['values']);
    }

    public function test_ambiguous_or_unlabelled_values_stay_null(): void
    {
        foreach ([
            'Cabană cu amprenta la sol de 7,00 × 7,00 m și 50 m² construiți.',      // fără etichetă
            'Suprafață utilă: aproximativ 18,70 m².',                                // aproximativ
            'Suprafață construită: 1.250 m²',                                        // separator ambiguu
            'Suprafață construită (cu baie si magazie): 32 m²',                      // etichetă cu calificativ
            'Suprafață totală: 14 m²',                                               // nu spune care suprafață
            "Suprafață construită: 92 m²\nSuprafață construită: 98 m²",              // valori contradictorii
            'Etaje: parter + etaj + mezanin compact',                                // nu e un număr clar de niveluri
            "Regim de înălțime: un singur nivel\nEtaje: cu etaj, vide-sejour deasupra camerei de zi",
            "Terasă acoperită: 8 m²\nTerasă opțională: 20 m²",                       // inclusă sau opțională?
            'Mezanin: aproximativ 40 m²',
        ] as $text) {
            $this->assertSame([], SpecExtractor::fromText($text)['values'], $text);
        }
    }
}
