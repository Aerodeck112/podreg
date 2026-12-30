<?php

namespace App\Http\Controllers\Ops;

use App\Domain\Ops\Health\HealthChecker;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /ops/health — fără token: doar ok/eșec; cu token (OPS_HEALTH_TOKEN): detalii pentru monitorizare. */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthChecker $checker): JsonResponse
    {
        $checks = $checker->run();
        $ok = HealthChecker::passes($checks);
        $token = (string) config('ops.health.token');
        $detailed = $token !== '' && hash_equals($token, (string) ($request->header('X-Ops-Token') ?? $request->query('token', '')));

        $body = ['ok' => $ok, 'time' => now()->toIso8601String()];
        if ($detailed) {
            $body['version'] = config('podreg.version');
            $body['checks'] = $checks;
        }

        return response()->json($body, $ok ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
