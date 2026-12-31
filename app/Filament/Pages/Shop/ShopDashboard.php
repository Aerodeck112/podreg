<?php

namespace App\Filament\Pages\Shop;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\ShopReport;
use App\Domain\Shop\SkuReadiness;
use App\Filament\Resources\Shop\Support\Shop;
use App\Models\Shop\Order;
use App\Models\Shop\ShopEvent;
use App\Models\Shop\Sku;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

/** Situația magazinului: comenzi în așteptare (nu sunt venit), vânzări confirmate, încasări din registru, alerte, pâlnie și test A/B. */
class ShopDashboard extends Page
{
    protected static ?string $slug = 'magazin';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Situație magazin';

    protected static ?string $title = 'Situație magazin';

    protected static ?int $navigationSort = 1;

    protected string $view = 'shop.filament.dashboard';

    public static function canAccess(): bool
    {
        return Gate::allows('shop.view') || Gate::allows('finance.view');
    }

    protected function getViewData(): array
    {
        $sku = Sku::tiny22();
        $funnel = [];
        foreach (['campaign_impression' => 'Afișări campanie', 'campaign_click' => 'Clickuri campanie', 'delivery_check' => 'Verificări de livrare', 'add_to_cart' => 'Adăugări în coș',
            'begin_checkout' => 'Checkout început', 'order_placed' => 'Comenzi plasate', 'deposit_verified' => 'Avansuri confirmate'] as $name => $label) {
            $funnel[$label] = ShopEvent::where('name', $name)->count();
        }

        return [
            'summary' => app(ShopReport::class)->summary(),
            'ab' => app(ShopReport::class)->abTest(),
            'funnel' => $funnel,
            'sku' => $sku,
            'mode' => $sku ? app(SkuReadiness::class)->mode($sku, 'ro') : 'off',
            'campaignLive' => app(CampaignGate::class)->isLive('ro'),
            'expiring' => Order::where('fulfillment_status', 'reserved')->whereNotNull('reserved_until')->where('reserved_until', '<=', now()->addDay())->orderBy('reserved_until')->limit(10)->get(),
            'stale' => Order::staleUnpaid()->orderBy('created_at')->limit(10)->get(),
            'staleCount' => Order::staleUnpaid()->count(),
            'toVerify' => Order::where('financial_status', 'in_verification')->orderBy('updated_at')->limit(10)->get(),
        ];
    }
}
