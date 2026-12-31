<?php

namespace App\Domain\Shop;

use App\Domain\Outbox\Outbox;
use App\Models\Shop\Order;
use App\Models\Shop\PaymentProof;
use App\Models\Task;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** „Am făcut transferul”: fișier pe disk privat, status „În verificare”. NU atinge suma încasată. */
class ProofUploader
{
    public const MIMES = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public const MAX_KB = 8192;

    public const MAX_PER_ORDER = 5;

    public function __construct(private Outbox $outbox) {}

    /** Tipul real, după primii octeți ai fișierului (nu după nume sau tipul declarat). */
    public static function sniff(string $head): ?string
    {
        return match (true) {
            str_starts_with($head, '%PDF-') => 'pdf',
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };
    }

    /** @throws ShopException */
    public function store(Order $order, UploadedFile $file): PaymentProof
    {
        if (in_array($order->fulfillment_status, ['cancelled'], true) || in_array($order->financial_status, ['paid', 'deposit_paid'], true)) {
            throw new ShopException('proof_not_needed', __('Pentru această comandă nu mai este necesară o dovadă de plată.'));
        }
        if ($order->proofs()->count() >= self::MAX_PER_ORDER) {
            throw new ShopException('too_many_proofs', __('Ai încărcat deja numărul maxim de fișiere. Sună-ne dacă vrei să trimiți altă dovadă.'));
        }
        $kind = self::sniff((string) file_get_contents($file->getRealPath(), false, null, 0, 16));
        if ($kind === null) {
            throw new ShopException('proof_invalid_content', __('Fișierul nu pare a fi PDF, JPG, PNG sau WEBP. Încarcă dovada în unul dintre aceste formate.'));
        }
        $ext = $kind; // extensia vine din conținut, nu din numele trimis de client
        $path = $file->storeAs('shop/proofs/'.$order->id, Str::random(40).'.'.$ext, 'local');

        return DB::transaction(function () use ($order, $file, $path) {
            $proof = PaymentProof::create([
                'order_id' => $order->id, 'disk' => 'local', 'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
            ]);
            if ($order->financial_status === 'awaiting_payment') {
                $order->forceFill(['financial_status' => 'in_verification'])->save();
            }
            Audit::log('shop.proof.uploaded', $proof, null, ['order' => $order->number, 'sha256' => $proof->sha256, 'paid_minor_unchanged' => $order->paid_minor]);
            if ($order->lead) {
                $order->lead->log('proof_uploaded', 'Clientul a încărcat o dovadă de transfer pentru comanda '.$order->number.'. Încasarea se confirmă numai din extras.', ['proof_id' => $proof->id], null);
                Task::create(['lead_id' => $order->lead_id, 'user_id' => $order->lead->assigned_to, 'title' => 'Verifică în extras plata comenzii '.$order->number, 'type' => 'verify_payment', 'due_at' => now()->addDay()]);
            }
            foreach (array_unique(array_merge(OrderPlacer::financeRecipients(), OrderPlacer::internalRecipients($order->lead?->assigned_to))) as $to) {
                $this->outbox->queue('order.proof_received_internal', $to, ['order_id' => $order->id, 'reference' => $order->number], $order, 'ro', "order:{$order->id}:proof:{$proof->id}:{$to}");
            }

            return $proof;
        });
    }
}
