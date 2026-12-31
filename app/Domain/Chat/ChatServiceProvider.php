<?php

namespace App\Domain\Chat;

use App\Domain\Chat\Knowledge\Indexer;
use App\Domain\Chat\Knowledge\KnowledgeObserver;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Faq;
use App\Models\ItemOption;
use App\Models\Package;
use App\Models\Page;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Asistent AI: observere pentru indexul de cunoștințe + limitatorul de cereri.
 * Se înregistrează din bootstrap/providers.php (recomandat) și, ca plasă de siguranță, din routes/modules/chat.php
 * și routes/schedule/chat.php (înregistrarea este idempotentă).
 */
class ChatServiceProvider extends ServiceProvider
{
    private static bool $observing = false;

    public function register(): void
    {
        $this->app->singleton(Indexer::class);
        $this->app->singleton(CostGuard::class);
    }

    public function boot(): void
    {
        RateLimiter::for('chat', function (Request $request) {
            $perMinute = max(1, (int) ChatSettings::get('limits.rate_per_minute', 12));

            return Limit::perMinute($perMinute)->by('chat:'.$request->ip())->response(function () use ($request) {
                $locale = array_key_exists((string) $request->input('locale'), (array) config('podreg.locales')) ? (string) $request->input('locale') : 'ro';

                return response()->json([
                    'text' => trans('chat.limit.rate', ['phone' => config('podreg.company.phone_display')], $locale),
                    'sources' => [], 'answered' => false, 'handoff' => null, 'limited' => true,
                ], 429);
            });
        });

        if (self::$observing && CatalogItem::getEventDispatcher()?->hasListeners('eloquent.saved: '.CatalogItem::class)) {
            return;
        }
        self::$observing = true;
        $models = [CatalogItem::class, Page::class, Category::class, Faq::class, ItemOption::class, Package::class];
        if (class_exists($sku = Indexer::TYPES['sku'])) {
            $models[] = $sku;
        }
        foreach ($models as $model) {
            $model::observe(KnowledgeObserver::class);
        }
    }
}
