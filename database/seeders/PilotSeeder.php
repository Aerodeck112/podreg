<?php

namespace Database\Seeders;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\ItemOption;
use App\Models\Package;
use App\Models\Price;
use App\Models\User;
use App\Support\LegacyPriceParser;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * LOCAL / STAGING ONLY. Pilot data from the mandate's regression list (§5) — every figure
 * carries its source and must be revalidated against the owner's documents before publication.
 * Refuses to run in production.
 */
class PilotSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('PilotSeeder nu rulează în producție.');

            return;
        }
        $this->call(BaselineSeeder::class);
        $src = 'Mandat VITIM 30.12.2026 §5 (test de regresie); de revalidat cu proprietarul înainte de publicare';

        $admin = User::firstOrCreate(['email' => 'admin@podreg.test'], [
            'name' => 'Admin local', 'password' => Hash::make('parola-locala-de-test'), 'role' => 'superadmin',
        ]);
        Settings::set('crm.default_assignee_id', $admin->id, 'crm');
        Settings::set('crm.notification_emails', ['vanzari@podreg.test'], 'crm');

        $kit = Package::where('code', 'kit_automontaj_exw')->first();
        $cab = Category::where('code', 'cabane-case')->first();
        $cas = Category::where('code', 'casute')->first();
        Category::whereIn('code', ['cabane-case', 'casute', 'scari', 'terase-foisoare'])->update(['status' => 'published', 'published_locales' => json_encode(['ro'])]);

        // 1) Poiana Mărului — approved public "from" price
        $pm = CatalogItem::updateOrCreate(['code' => 'poiana-marului'], [
            'category_id' => $cab->id, 'package_id' => $kit->id,
            'construction_type' => 'cabin', 'delivery_stage' => 'kit', 'template' => 'premium_project',
            'slug' => ['ro' => 'poiana-marului'], 'path_ro' => 'cabane-case-lemn/poiana-marului',
            'title' => ['ro' => 'Cabana Poiana Mărului'],
            'summary' => ['ro' => 'Cabană din lemn masiv, 114 m² construiți, cu terasă opțională de 30 m².'],
            'area_built_m2' => '114.00', 'area_terrace_m2' => '30.00', 'terrace_is_optional' => true,
            'project_country' => 'RO', 'project_location' => 'Poiana Mărului',
            'spec_sources' => ['area_built_m2' => ['source' => $src], 'area_terrace_m2' => ['source' => $src]],
            'price_display' => 'public', 'configurator_enabled' => true,
            'status' => 'published', 'published_locales' => ['ro'], 'source_key' => 'wp:/cabane-case-lemn/poiana-marului/',
        ]);
        Price::updateOrCreate(['priceable_type' => $pm->getMorphClass(), 'priceable_id' => $pm->id, 'kind' => 'base', 'version' => 1], [
            'amount_minor' => 5696000, 'currency' => 'EUR', 'basis' => 'fixed', 'vat_mode' => 'excluded', 'vat_rate_bp' => null,
            'is_from' => true, 'is_public' => true, 'delivery_terms' => 'EXW Răstolița',
            'approval_status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(), 'author_id' => $admin->id,
            'raw_source_value' => '56.960 EUR', 'source' => $src,
        ]);
        // terrace: optional, NO pricing rule => must never be charged, only quoted
        ItemOption::updateOrCreate(['catalog_item_id' => $pm->id, 'code' => 'terasa-30'], [
            'title' => ['ro' => 'Terasă 30 m²'], 'kind' => 'optional', 'is_structural' => false, 'position' => 1,
            'description' => ['ro' => 'Terasa este opțională. Costul se stabilește prin ofertă.'],
        ]);
        ItemOption::updateOrCreate(['catalog_item_id' => $pm->id, 'code' => 'modificare-plan'], [
            'title' => ['ro' => 'Vreau să modific planul'], 'kind' => 'quote_required', 'is_structural' => true, 'position' => 2,
        ]);

        // 2) Garden house kit 14 m² — 4.100 EUR + TVA
        $gh = CatalogItem::updateOrCreate(['code' => 'casuta-de-gradina-din-lemn-profilat'], [
            'category_id' => $cas->id, 'package_id' => $kit->id,
            'construction_type' => 'garden_house', 'delivery_stage' => 'kit', 'template' => 'kit',
            'slug' => ['ro' => 'casuta-de-gradina-din-lemn-profilat'], 'path_ro' => 'casute-de-lemn/casuta-de-gradina-din-lemn-profilat',
            'title' => ['ro' => 'Căsuță de grădină din lemn profilat'],
            'area_built_m2' => '14.00', 'spec_sources' => ['area_built_m2' => ['source' => $src.' — natura suprafeței (construită/utilă) de confirmat']],
            'price_display' => 'public', 'configurator_enabled' => true,
            'status' => 'published', 'published_locales' => ['ro'], 'source_key' => 'wp:/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/',
        ]);
        Price::updateOrCreate(['priceable_type' => $gh->getMorphClass(), 'priceable_id' => $gh->id, 'kind' => 'base', 'version' => 1], [
            'amount_minor' => 410000, 'currency' => 'EUR', 'vat_mode' => 'excluded', 'is_from' => false, 'is_public' => true,
            'delivery_terms' => 'EXW Răstolița', 'approval_status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
            'raw_source_value' => '4.100 EUR + TVA', 'source' => $src,
        ]);

        // 3) Tiny House 23 — existing model, NOT the new 22 m² SKU. Root-level legacy URL kept.
        $t23 = CatalogItem::updateOrCreate(['code' => 'tiny-house-23'], [
            'category_id' => $cas->id, 'package_id' => $kit->id,
            'construction_type' => 'tiny_house', 'delivery_stage' => 'executed_project', 'template' => 'premium_project',
            'slug' => ['ro' => 'tiny-house-23'], 'path_ro' => 'tiny-house-23',
            'title' => ['ro' => 'Tiny House 23'],
            'area_built_m2' => '23.00', 'spec_sources' => ['area_built_m2' => ['source' => $src]],
            'price_display' => 'public', 'configurator_enabled' => true,
            'status' => 'published', 'published_locales' => ['ro'], 'source_key' => 'wp:/tiny-house-23/',
        ]);
        Price::updateOrCreate(['priceable_type' => $t23->getMorphClass(), 'priceable_id' => $t23->id, 'kind' => 'base', 'version' => 1], [
            'amount_minor' => 1170000, 'currency' => 'EUR', 'vat_mode' => 'excluded', 'is_from' => true, 'is_public' => true,
            'delivery_terms' => 'EXW Răstolița', 'approval_status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
            'raw_source_value' => '11.700 EUR', 'source' => $src,
        ]);

        // 4) Saint-Denis — ambiguous legacy value "44,875 EUR": stored unconfirmed, blocks automatic calculation
        $sd = CatalogItem::updateOrCreate(['code' => 'cabana-saint-denis'], [
            'category_id' => $cab->id, 'package_id' => $kit->id,
            'construction_type' => 'cabin', 'delivery_stage' => 'executed_project', 'template' => 'premium_project',
            'slug' => ['ro' => 'cabana-saint-denis'], 'path_ro' => 'cabane-case-lemn/cabana-saint-denis',
            'title' => ['ro' => 'Cabana Saint-Denis'], 'project_country' => 'FR',
            'price_display' => 'public', 'configurator_enabled' => true,
            'status' => 'published', 'published_locales' => ['ro'], 'source_key' => 'wp:/cabane-case-lemn/cabana-saint-denis/',
        ]);
        $parsed = LegacyPriceParser::parse('44,875 EUR');
        Price::updateOrCreate(['priceable_type' => $sd->getMorphClass(), 'priceable_id' => $sd->id, 'kind' => 'base', 'version' => 1], [
            'amount_minor' => null, 'currency' => 'EUR', 'vat_mode' => 'unknown', 'is_public' => false,
            'approval_status' => 'draft', 'raw_source_value' => $parsed['raw'], 'ambiguity' => $parsed['ambiguity'],
            'source' => 'URL-uri-Podreg.csv (semnal de preț de verificat)',
        ]);
    }
}
