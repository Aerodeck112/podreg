<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Shop\Audit;
use App\Http\Controllers\Controller;
use App\Models\Shop\PaymentProof;
use Illuminate\Support\Facades\Storage;

/** Dovezile de plată sunt fișiere private: se descarcă numai de către utilizatori autentificați, cu drept financiar. */
class AdminFileController extends Controller
{
    public function proof(int $proof)
    {
        $user = auth()->user();
        abort_unless($user && ($user->allows('finance.view') || $user->allows('shop.manage')), 403);
        $p = PaymentProof::findOrFail($proof);
        abort_unless(Storage::disk($p->disk)->exists($p->path), 404);
        Audit::log('shop.proof.viewed', $p, null, null, $user->id);

        return Storage::disk($p->disk)->download($p->path, $p->original_name, ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }
}
