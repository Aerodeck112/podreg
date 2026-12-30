<?php

namespace Database\Seeders;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\SkuChecklist;
use App\Domain\Shop\SkuReadiness;
use App\Models\Price;
use App\Models\Shop\BankAccount;
use App\Models\Shop\Campaign;
use App\Models\Shop\DeliveryZone;
use App\Models\Shop\Sku;
use App\Models\Shop\TermsVersion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * NUMAI LOCAL / STAGING — DATE DE TEST, marcate vizibil „TEST”. Refuză producția.
 * Completează SKU-ul Tiny 22 cu valori ARTIFICIALE (exemplul din mandat: total 100.000 RON, avans 5.000 RON)
 * ca să poată fi parcurs fluxul verificare livrare → coș → checkout → pagina comenzii → confirmare financiară.
 * Nicio valoare de aici nu descrie produsul real.
 */
class Tiny22LocalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Tiny22LocalDemoSeeder conține DATE DE TEST și nu rulează în producție.');

            return;
        }
        $this->call(Tiny22DraftSeeder::class);

        $admin = User::firstOrCreate(['email' => 'admin@podreg.test'], ['name' => 'Admin local', 'password' => Hash::make('parola-locala-de-test'), 'role' => 'superadmin']);
        User::firstOrCreate(['email' => 'financiar@podreg.test'], ['name' => 'Financiar local', 'password' => Hash::make('parola-locala-de-test'), 'role' => 'finance']);

        $sku = Sku::tiny22();
        $sku->forceFill([
            'published_locales' => ['ro'],
            'content' => ['ro' => [
                'name' => 'Casa de 22 m² [TEST]',
                'intro' => '[TEST] Text demonstrativ. Descrierea reală se scrie după validarea fișei produsului.',
                'availability' => '[TEST] 2 unități în stoc demonstrativ',
                'first_stage' => '[TEST] Avans, apoi programarea verificării terenului',
                'plan' => '[TEST] Descrierea planului se adaugă din fișa reală.',
                'sleeping' => '[TEST] Locul pentru dormit — conform fișei reale.',
                'kitchen' => '[TEST] Bucătăria — conform fișei reale.',
                'bathroom' => '[TEST] Baia — conform fișei reale.',
                'comes_with' => ['[TEST] Element inclus 1', '[TEST] Element inclus 2'],
                'you_prepare' => ['[TEST] Suportul casei', '[TEST] Racordurile de apă, curent și evacuare'],
                'confirm_together' => ['[TEST] Accesul camionului', '[TEST] Data livrării'],
            ]],
            'stock_qty' => 2, 'capacity_note' => '[TEST]',
            'deposit_type' => 'fixed', 'deposit_fixed_minor' => 500000, 'allow_full_payment' => true,
            'payment_currency' => 'RON', 'reservation_hours' => 72,
        ])->save();

        Price::updateOrCreate(['priceable_type' => $sku->getMorphClass(), 'priceable_id' => $sku->id, 'kind' => 'base', 'version' => 1], [
            'amount_minor' => 10000000, 'currency' => 'RON', 'basis' => 'fixed', 'vat_mode' => 'included', 'vat_rate_bp' => null,
            'is_from' => false, 'is_public' => true, 'approval_status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(), 'author_id' => $admin->id,
            'raw_source_value' => 'TEST 100.000 RON', 'source' => 'DATĂ DE TEST (exemplul artificial din mandat §7) — NU este prețul produsului',
        ]);

        if (! BankAccount::where('currency', 'RON')->exists()) {
            BankAccount::create([
                'version' => 1, 'beneficiary' => 'TEST — BENEFICIAR DEMONSTRATIV', 'bank_name' => 'BANCA DE TEST',
                'iban' => 'RO49AAAA1B31007593840000', // IBAN-ul de exemplu din standard, nu un cont real
                'currency' => 'RON', 'is_active' => true, 'created_by' => $admin->id, 'approved_by' => $admin->id, 'approved_at' => now(),
            ]);
        }
        TermsVersion::firstOrCreate(['code' => 'shop_terms', 'locale' => 'ro', 'version' => 1], [
            'title' => 'TEST — Termeni și condiții demonstrative',
            'body' => "[TEST] Acest text este demonstrativ și nu produce efecte juridice.\n\nTermenii reali (avans, rezervare, anulare, restituire, livrare, garanție) se redactează și se aprobă de proprietar înainte de activarea vânzării.",
            'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
        ]);
        // zonă cu toate costurile cunoscute (0 = cost cunoscut, inclus în exemplul de 100.000 RON) și una care cere cotare
        DeliveryZone::firstOrCreate(['name' => '[TEST] România — coduri 5xxxxx', 'country' => 'RO', 'postal_prefix' => '5'], [
            'sku_id' => $sku->id, 'transport_minor' => 0, 'crane_minor' => 0, 'assembly_minor' => 0, 'currency' => 'RON', 'vat_mode' => 'included', 'vat_rate_bp' => null,
            'is_active' => true, 'approved_by' => $admin->id, 'approved_at' => now(), 'notes' => 'DATE DE TEST',
        ]);
        DeliveryZone::firstOrCreate(['name' => '[TEST] România — restul țării (transport necotat)', 'country' => 'RO', 'postal_prefix' => null], [
            'sku_id' => $sku->id, 'transport_minor' => null, 'crane_minor' => null, 'assembly_minor' => null, 'currency' => 'RON', 'vat_mode' => 'included',
            'is_active' => true, 'approved_by' => $admin->id, 'approved_at' => now(), 'notes' => 'DATE DE TEST',
        ]);

        $checklist = app(SkuChecklist::class);
        foreach ($sku->checklist()->get() as $item) {
            if (! $item->validated_at) {
                $checklist->complete($item, $admin, 'TEST — completat de seederul local');
                $checklist->validate($item, $admin);
            }
        }
        $readiness = app(SkuReadiness::class);
        $readiness->setInfoCampaign($sku, $admin, true);
        if ($sku->fresh()->status !== 'active') {
            $readiness->activate($sku->fresh(), $admin);
        }

        Campaign::where('code', Campaign::TINY22)->update([
            'is_enabled' => true, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(30), 'ab_test_enabled' => false,
            'texts' => json_encode(['ro' => ['benefit' => '[TEST] Beneficiu demonstrativ — se înlocuiește cu unul verificat.']]),
        ]);
        app(CampaignGate::class)->sync();
        $this->command?->warn('Tiny 22: DATE DE TEST încărcate (preț, cont bancar, termeni, zone). Nu folosi în producție.');
    }
}
