<?php

namespace Database\Seeders;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\SkuChecklist;
use App\Models\CatalogItem;
use App\Models\Package;
use App\Models\Shop\Campaign;
use App\Models\Shop\Sku;
use Illuminate\Database\Seeder;

/**
 * Tiny House 22 m² — SKU NOU, în DRAFT, gol. Sigur pentru producție, idempotent.
 * Nu copiază nimic de la „Tiny House 23”: fără preț, suprafețe, dotări, dimensiuni, stoc sau garanție.
 * Tot ce lipsește se completează de administrator prin checklistul de publicare (docs/CHECKLIST-TINY22.md).
 */
class Tiny22DraftSeeder extends Seeder
{
    public function run(): void
    {
        $item = CatalogItem::withTrashed()->firstOrCreate(['code' => Sku::TINY22], [
            'package_id' => Package::where('code', 'finished_product')->value('id'),
            'construction_type' => 'tiny_house',
            'delivery_stage' => 'finished_product',
            'template' => 'finished_product',
            'slug' => ['ro' => 'tiny-house-22'],
            'title' => ['ro' => 'Tiny House 22 m² (titlu de lucru)'],
            // suprafețe, dimensiuni, materiale: NULL până la validare (natura celor 22 m² nu este confirmată)
            'price_display' => 'none',
            'configurator_enabled' => false, // preț propriu SKU, fără estimare pe m²
            'sku' => Sku::TINY22,
            'status' => 'draft',
            'published_locales' => [],
            'source_key' => 'shop:'.Sku::TINY22,
        ]);

        $sku = Sku::firstOrCreate(['code' => Sku::TINY22], [
            'catalog_item_id' => $item->id,
            'status' => 'draft',
            'published_locales' => ['ro'],
            'content' => null,
            'allow_full_payment' => true,
        ]);
        app(SkuChecklist::class)->ensure($sku);

        Campaign::firstOrCreate(['code' => Campaign::TINY22], [
            'sku_id' => $sku->id, 'is_enabled' => false, 'locales' => ['ro'], 'pages' => [], 'sources' => [], 'device' => 'all',
        ]);
        app(CampaignGate::class)->sync();
    }
}
