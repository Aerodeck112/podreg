<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\CartService;
use App\Domain\Shop\SkuPricing;
use App\Domain\Shop\SkuReadiness;
use App\Http\Controllers\Controller;
use App\Models\Shop\Sku;

abstract class ShopController extends Controller
{
    public function __construct(
        protected SkuReadiness $readiness,
        protected SkuPricing $pricing,
        protected CartService $carts,
        protected CampaignGate $gate,
    ) {}

    protected function sku(): Sku
    {
        return Sku::with('item.media')->where('code', Sku::TINY22)->first() ?? abort(404);
    }

    /** Modul paginii (info|sales) sau 404 dacă produsul nu este prezentabil în limba curentă. */
    protected function mode(Sku $sku): string
    {
        $mode = $this->readiness->mode($sku, app()->getLocale());
        abort_if($mode === 'off', 404);

        return $mode;
    }

    protected function displayName(Sku $sku): string
    {
        return $sku->c('name') ?: __('Casa de 22 m²');
    }

    protected function campaignUrl(string $anchor = ''): string
    {
        return lpath('tiny-house-22/').$anchor;
    }
}
