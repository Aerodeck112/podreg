<?php

namespace App\Domain\Shop;

use App\Models\Shop\ShopEvent;
use Illuminate\Support\Str;

/**
 * Jurnal server-side al evenimentelor de măsurare (fără date personale). `event_id` se trimite și în browser
 * (podregTrack) pentru deduplicare GA4/Meta. O comandă în așteptare NU este venit: `is_revenue` e true numai
 * pentru încasări confirmate din extras.
 */
class ShopTracker
{
    public const CLIENT_EVENTS = ['campaign_impression', 'campaign_close', 'campaign_click'];

    public function record(string $name, array $attrs = [], bool $flash = true): ShopEvent
    {
        $e = ShopEvent::create(array_merge([
            'event_id' => (string) Str::uuid(),
            'name' => $name,
            'locale' => app()->getLocale(),
            'created_at' => now(),
        ], $attrs));

        if ($flash && ! app()->runningInConsole() && request()->hasSession()) {
            $queue = session('shop_track', []);
            $queue[] = ['name' => $name, 'event_id' => $e->event_id, 'value' => $e->value_minor !== null ? $e->value_minor / 100 : null, 'currency' => $e->currency, 'variant' => $e->ab_variant];
            session()->flash('shop_track', $queue);
        }

        return $e;
    }
}
