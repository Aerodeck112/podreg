<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Shop\ShopTracker;
use App\Http\Controllers\Controller;
use App\Models\Shop\Sku;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Evenimente de campanie din browser (impresie / închidere / click) pentru testul pop-up vs. card. Fără date personale. */
class TrackController extends Controller
{
    public function store(Request $request, ShopTracker $tracker)
    {
        $d = $request->validate([
            'name' => ['required', Rule::in(ShopTracker::CLIENT_EVENTS)],
            'variant' => ['nullable', Rule::in(['popup', 'card'])],
            'locale' => ['nullable', Rule::in(array_keys(config('podreg.locales')))],
            'surface' => ['nullable', Rule::in(['popup', 'card', 'mobile_cta', 'home_card'])],
        ]);
        $tracker->record($d['name'], ['sku_id' => Sku::tiny22()?->id, 'ab_variant' => $d['variant'] ?? null, 'locale' => $d['locale'] ?? 'ro',
            'meta' => ['surface' => $d['surface'] ?? null]], false);

        return response()->noContent();
    }
}
