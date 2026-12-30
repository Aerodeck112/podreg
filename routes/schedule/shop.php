<?php

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\OrderLifecycle;
use App\Models\Shop\Cart;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

/*
 | Magazin — joburi scurte pentru cron-ul cPanel (schedule:run), fără worker permanent.
 */
Artisan::command('shop:expire-reservations', function (OrderLifecycle $lifecycle) {
    $n = $lifecycle->expireDue();
    $this->info("Rezervări expirate și stoc eliberat: {$n}");
})->purpose('Expiră rezervările temporare neplătite și eliberează stocul');

Artisan::command('shop:housekeeping', function (CampaignGate $gate) {
    if (! Schema::hasTable('shop_campaigns')) {
        return;
    }
    $live = $gate->sync();
    // coș abandonat = statistică anonimă, NU lead
    $abandoned = Cart::where('status', 'open')->where('last_activity_at', '<', now()->subDays(7))->update(['status' => 'abandoned']);
    $this->info('Campanie Tiny 22: '.($live ? 'activă' : 'inactivă')."; coșuri marcate abandonate: {$abandoned}");
})->purpose('Sincronizează starea campaniei Tiny 22 și marchează coșurile abandonate');

Schedule::command('shop:expire-reservations')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('shop:housekeeping')->everyFiveMinutes()->withoutOverlapping(10);
