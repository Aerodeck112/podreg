<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Alternativă la cron când găzduirea îl limitează: GET /ops/web-cron/{token}
 * (apelat de un serviciu extern de monitorizare sau de cron-ul cPanel cu curl, o dată pe minut).
 * Dezactivat implicit: OPS_WEB_CRON_ENABLED=true + OPS_WEB_CRON_TOKEN (minim 32 de caractere).
 */
class WebCronController extends Controller
{
    public function __invoke(string $token): JsonResponse
    {
        $expected = (string) config('ops.cron.web_cron_token');
        if (! config('ops.cron.web_cron_enabled') || strlen($expected) < 32 || ! hash_equals($expected, $token)) {
            abort(404);
        }

        // cel mult o rulare la 55 de secunde, oricâte apeluri ar veni
        $lock = Cache::lock('ops:web-cron', 55);
        if (! $lock->get()) {
            return response()->json(['ok' => true, 'ran' => false, 'reason' => 'deja rulat în acest minut'])->header('Cache-Control', 'no-store');
        }
        @set_time_limit(120);
        Artisan::call('schedule:run');

        return response()->json(['ok' => true, 'ran' => true])->header('Cache-Control', 'no-store');
    }
}
