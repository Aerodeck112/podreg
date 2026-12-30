<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Shop\ProofUploader;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\ShopPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\ProofRequest;
use App\Models\Shop\Order;

/** Pagina privată a comenzii: accesul cere tokenul (hash în DB). Noindex, fără cache, fără referrer. */
class OrderController extends Controller
{
    private const HEADERS = ['X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'];

    public function show(string $token)
    {
        $order = $this->order($token);

        return response()->view('shop.order', ['order' => $order, 'token' => $token, 'justPlaced' => (bool) session('order_just_placed')])->withHeaders(self::HEADERS);
    }

    public function pdf(string $token, ShopPdf $pdf)
    {
        $order = $this->order($token);
        abort_if($order->fulfillment_status === 'cancelled' || $order->fulfillment_status === 'expired', 410);
        $bytes = $pdf->render('pdf.order.payment_instructions', ['order' => $order], __('Instrucțiuni de plată').' '.$order->number);

        return response($bytes, 200, self::HEADERS + ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="PODREG-instructiuni-plata-'.$order->number.'.pdf"']);
    }

    public function proof(ProofRequest $request, string $token, ProofUploader $uploader)
    {
        $order = $this->order($token);
        try {
            $uploader->store($order, $request->file('proof'));
        } catch (ShopException $e) {
            return redirect()->away($order->accessPath().'#dovada', 303)->withErrors(['proof' => $e->getMessage()]);
        }

        return redirect()->away($order->accessPath().'#dovada', 303)->with('proof_uploaded', true);
    }

    private function order(string $token): Order
    {
        $order = Order::findByToken($token);
        abort_unless($order, 404);

        return $order->load(['installments', 'payments', 'proofs', 'sku']);
    }
}
