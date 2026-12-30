<?php

namespace App\Http\Controllers\Ops;

use App\Domain\Ops\Updater\UpdateFinalizer;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /ops/update/finalize — apel INTERN făcut de actualizator către aplicația proaspăt comutată
 * (pe găzduiri fără proc_open), protejat de un token de unică folosință scris în storage/app/updates/.
 */
class UpdateFinalizeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $file = config('ops.update.workdir').'/finalize.token';
        $stored = is_file($file) ? explode('|', (string) file_get_contents($file)) : [];
        @unlink($file); // unică folosință
        $token = (string) $request->input('token');
        if (count($stored) !== 2 || (int) $stored[1] < time() || $token === '' || ! hash_equals($stored[0], hash('sha256', $token))) {
            abort(404);
        }
        @set_time_limit(600);
        $result = (new UpdateFinalizer)->run((string) $request->input('expected'), $request->input('simulate'));

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
