<?php

namespace App\Http\Controllers\Public\Api;

use App\Domain\Pricing\PricingService;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\Request;

/** Instant quote for a model: the client sends ids only; the answer is exactly QuoteResult::toPublicArray(). Nothing is stored here. */
class QuoteController extends Controller
{
    public function store(Request $request, PricingService $pricing)
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'option_ids' => ['nullable', 'array', 'max:40'],
            'option_ids.*' => ['integer'],
            'locale' => ['nullable', 'string', 'max:5'],
        ]);
        $locale = array_key_exists($data['locale'] ?? '', config('podreg.locales')) ? $data['locale'] : config('podreg.default_locale');
        app()->setLocale($locale);

        $item = CatalogItem::query()->publishedIn($locale)->find($data['item_id']);
        abort_unless($item && $item->isPublishedIn($locale) && $item->configurator_enabled, 404);

        $valid = $item->options()->where('is_active', true)->where('kind', '!=', 'included')->pluck('id')->all();
        $ids = array_values(array_intersect(array_map('intval', $data['option_ids'] ?? []), $valid));

        return response()->json($pricing->quoteForItem($item, $ids, null, $locale)->toPublicArray($locale))
            ->header('Cache-Control', 'no-store');
    }
}
