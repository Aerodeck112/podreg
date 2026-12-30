<?php

namespace App\Domain\Offers;

use App\Domain\Offers\Documents\OfferPdf;
use App\Domain\Outbox\Outbox;
use App\Enums\LeadStatus;
use App\Models\LeadDocument;
use App\Models\Offer;
use App\Models\OutboxMessage;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * "Trimite oferta": one transaction that freezes the version (snapshot + locked_at), stores the PDF on the
 * private disk, issues the private link and writes ONE outbox row. The e-mail itself leaves later through
 * the outbox, so an SMTP outage never loses the offer and never blocks the sales person.
 * Double click / retry: the idempotency key `offer:{id}:sent` guarantees a single message.
 */
class OfferSender
{
    public function __construct(
        private OfferTotals $totals,
        private OfferDocumentData $data,
        private OfferPdf $pdf,
        private OfferLink $link,
        private Outbox $outbox,
    ) {}

    public static function idempotencyKey(Offer $offer): string
    {
        return "offer:{$offer->id}:sent";
    }

    public function send(Offer $offer, ?string $recipient = null, ?int $userId = null): OutboxMessage
    {
        return DB::transaction(function () use ($offer, $recipient, $userId) {
            $offer = Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($existing = OutboxMessage::where('idempotency_key', self::idempotencyKey($offer))->first()) {
                return $existing; // double click / repeated request
            }
            if ($offer->isLocked() || $offer->status !== 'draft') {
                throw OfferLockedException::for((string) $offer->number, (int) $offer->version_no);
            }
            $lead = $offer->lead;
            $recipient = trim((string) ($recipient ?: $lead?->email));
            if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['recipient' => 'Clientul nu are o adresă de e-mail validă. Completeaz-o în fișa cererii sau introdu destinatarul.']);
            }
            if ($offer->items()->count() === 0) {
                throw ValidationException::withMessages(['items' => 'Oferta nu are nicio linie. Adaugă cel puțin un articol înainte de trimitere.']);
            }
            if (! empty($offer->meta['import']['needs_validation'])) {
                throw ValidationException::withMessages(['items' => 'Liniile importate sunt marcate „de validat”. Verifică-le și confirmă validarea înainte de trimitere.']);
            }
            if ($offer->type === 'technical_study' && ! Settings::get('crm.study_fee_confirmed', false)) {
                throw ValidationException::withMessages(['type' => 'Politica taxei de studiu (500–1.000 RON, deductibilă din avans) nu este confirmată în Setări CRM. Confirm-o înainte de a trimite oferte de studiu.']);
            }

            $this->totals->recalculate($offer);
            $now = now();
            $offer->sent_at = $now; // the document date is the send date
            $doc = $this->data->build($offer);
            $bytes = $this->pdf->renderDocument($doc);
            $path = 'offers/'.$offer->id.'/'.OfferPdf::filename($doc);
            Storage::disk('local')->put($path, $bytes);
            $document = LeadDocument::create([
                'lead_id' => $offer->lead_id, 'user_id' => $userId ?? auth()->id(), 'kind' => 'offer_pdf',
                'original_name' => OfferPdf::filename($doc), 'disk' => 'local', 'path' => $path,
                'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            ]);

            $offer->forceFill([
                'status' => 'sent',
                'sent_at' => $now,
                'locked_at' => $now,
                'snapshot' => ['document' => $doc, 'pdf' => ['disk' => 'local', 'path' => $path, 'sha256' => $document->sha256, 'document_id' => $document->id], 'frozen_at' => $now->toIso8601String()],
            ])->save();
            $token = $this->link->issue($offer);

            $subjectKey = ['technical_study' => 'offers.mail.subject_study', 'quick_quote' => 'offers.mail.subject_quick'][$offer->type] ?? 'offers.mail.subject';
            $message = $this->outbox->queue('offer.sent', $recipient, [
                'lead_id' => $offer->lead_id,
                'offer_id' => $offer->id,
                'reference' => $offer->number,
                'subject' => trans($subjectKey, ['number' => $offer->number], $offer->locale),
                'link_token' => Crypt::encryptString($token), // never stored in clear; DB keeps only the hash on the offer
                'attachments' => [['disk' => 'local', 'path' => $path, 'name' => OfferPdf::filename($doc), 'mime' => 'application/pdf']],
            ], $offer, $offer->locale, self::idempotencyKey($offer));

            if ($lead) {
                $lead->log('offer.sent', "Oferta {$offer->number} v{$offer->version_no} a fost pusă în coada de trimitere către {$recipient}. Versiunea este blocată.", ['offer_id' => $offer->id, 'outbox_id' => $message->id], $userId);
                $movable = [LeadStatus::New, LeadStatus::ToContact, LeadStatus::Contacted, LeadStatus::Qualified, LeadStatus::OfferDraft];
                if (in_array($lead->status, $movable, true)) {
                    $from = $lead->status;
                    $lead->forceFill(['status' => LeadStatus::OfferSent, 'first_response_at' => $lead->first_response_at ?? $now])->save();
                    $lead->log('status', "Status: {$from->label()} → ".LeadStatus::OfferSent->label().'.', ['from' => $from->value, 'to' => LeadStatus::OfferSent->value], $userId);
                }
            }

            return $message;
        });
    }

    /** New private link for an already sent version, delivered by a fresh e-mail (the old link stops working). */
    public function resendLink(Offer $offer, ?string $recipient = null, ?int $userId = null): OutboxMessage
    {
        if (! $offer->isLocked()) {
            throw new \LogicException('Oferta nu a fost trimisă încă.');
        }
        $recipient = trim((string) ($recipient ?: $offer->lead?->email));
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['recipient' => 'Adresă de e-mail invalidă.']);
        }

        return DB::transaction(function () use ($offer, $recipient, $userId) {
            $token = $this->link->issue($offer);
            $pdf = $offer->snapshot['pdf'] ?? null;
            $subjectKey = ['technical_study' => 'offers.mail.subject_study', 'quick_quote' => 'offers.mail.subject_quick'][$offer->type] ?? 'offers.mail.subject';
            $message = $this->outbox->queue('offer.sent', $recipient, [
                'lead_id' => $offer->lead_id, 'offer_id' => $offer->id, 'reference' => $offer->number,
                'subject' => trans($subjectKey, ['number' => $offer->number], $offer->locale),
                'link_token' => Crypt::encryptString($token),
                'attachments' => $pdf ? [['disk' => $pdf['disk'], 'path' => $pdf['path'], 'name' => basename($pdf['path']), 'mime' => 'application/pdf']] : [],
            ], $offer, $offer->locale, 'offer:'.$offer->id.':link:'.substr(OfferLink::hash($token), 0, 16));
            $offer->lead?->log('offer.link_reissued', "Link privat nou pentru oferta {$offer->number} v{$offer->version_no}, trimis către {$recipient}. Linkul vechi nu mai funcționează.", ['offer_id' => $offer->id], $userId);

            return $message;
        });
    }

    /** Staff marks the client's formal acceptance (needed before a contract can be generated). */
    public function markAccepted(Offer $offer, ?int $userId = null): Offer
    {
        if (! $offer->isLocked() || ! in_array($offer->status, ['sent', 'accepted'], true)) {
            throw new \LogicException('Doar o versiune trimisă și nesuprascrisă poate fi marcată ca acceptată.');
        }
        if ($offer->status !== 'accepted') {
            $offer->forceFill(['status' => 'accepted'])->save();
            $offer->lead?->log('offer.accepted', "Oferta {$offer->number} v{$offer->version_no} a fost marcată ca acceptată de client.", ['offer_id' => $offer->id], $userId);
        }

        return $offer;
    }

    public function markRejected(Offer $offer, ?string $reason = null, ?int $userId = null): Offer
    {
        if (! $offer->isLocked()) {
            throw new \LogicException('Doar o versiune trimisă poate fi marcată ca respinsă.');
        }
        $offer->forceFill(['status' => 'rejected'])->save();
        $offer->lead?->log('offer.rejected', "Oferta {$offer->number} v{$offer->version_no} a fost respinsă".($reason ? ": {$reason}" : '.'), ['offer_id' => $offer->id], $userId);

        return $offer;
    }
}
