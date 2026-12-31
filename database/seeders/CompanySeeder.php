<?php

namespace Database\Seeders;

use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datele de identificare ale firmei, comunicate de proprietar la 2026-12-31 (informații publice de registru).
 * Idempotent și sigur în producție: scrie o cheie DOAR dacă este goală — nu suprascrie ce a editat un om
 * (Admin → Conținut → „Date firmă, îndemn și subsol” / Setări CRM).
 *
 * Ce NU a fost comunicat rămâne necompletat (vezi MISSING și docs/JURIDIC.md §2). Nimic nu se inventează:
 * fără e-mail, IBAN, conturi sociale, statut de TVA, capital social sau reprezentant legal.
 */
class CompanySeeder extends Seeder
{
    /** setting key => value. Cheile sunt cele citite deja de subsol, contact, JSON-LD, oferte și documente. */
    public const DATA = [
        'company.name' => 'PODREG',
        'company.legal_name' => 'PODREG SRL',
        'company.cui' => '6501442',                    // fără „RO”: statutul de TVA nu a fost comunicat
        'company.reg_com' => 'J1994001132262',
        'company.euid' => 'ROONRC.J1994001132262',
        'company.founding_year' => 1994,
        'company.founded_on' => '1994-11-30',
        'company.street' => 'Nr. 345/B',
        'company.locality' => 'Răstolița',
        'company.county' => 'Mureș',
        'company.postal_code' => '547480',
        // adresa completă pentru documente (CompanyProfile o preferă celei compuse din câmpuri)
        'company.address' => 'Sat Răstolița nr. 345/B, cod poștal 547480, județul Mureș, România',
        'company.phone' => '+40 752 675 675',
        'company.website' => 'https://www.podreg.ro',
    ];

    /** Date necomunicate: rămân goale până le completează proprietarul. setting key (existent sau propus) => ce este. */
    public const MISSING = [
        'company.email' => 'adresa oficială de e-mail (apare în subsol, contact, textele legale și ca adresă pentru retragere / GDPR)',
        'company.vat_code' => 'statutul de TVA și codul de înregistrare în scopuri de TVA (cu „RO” doar dacă firma este plătitoare)',
        'company.share_capital' => 'capitalul social',
        'company.legal_representative' => 'reprezentantul legal (nume și funcție), pentru contracte',
        'company.social_urls' => 'adresele reale ale conturilor sociale (Facebook, Instagram, YouTube …)',
        'company.schedule' => 'programul de lucru',
        'company.map_url' => 'linkul Google Maps al atelierului',
        'shop.bank_account' => 'banca și IBAN-ul — se introduc numai din Admin → Magazin → Conturi bancare, de rolul Financiar',
    ];

    public function run(): void
    {
        Settings::flush();
        $written = [];
        foreach (self::DATA as $key => $value) {
            if (self::blank(Settings::get($key))) {
                Settings::set($key, $value, 'company');
                $written[] = $key;
            }
        }
        $this->command?->info('Date firmă: '.($written ? count($written).' chei completate ('.implode(', ', $written).')' : 'nimic de completat (deja setate)').'.');
        foreach (self::missing() as $key => $what) {
            $this->command?->warn("De completat: {$key} — {$what}");
        }
    }

    /** @return array<string,string> ce lipsește acum din setări */
    public static function missing(): array
    {
        Settings::flush();

        $hasBank = Schema::hasTable('bank_accounts') && DB::table('bank_accounts')->where('is_active', true)->whereNotNull('approved_at')->exists();

        return array_filter(self::MISSING, fn (string $key) => $key === 'shop.bank_account' ? ! $hasBank : self::blank(Settings::get($key)), ARRAY_FILTER_USE_KEY);
    }

    private static function blank(mixed $v): bool
    {
        return $v === null || $v === [] || (is_string($v) && trim($v) === '');
    }
}
