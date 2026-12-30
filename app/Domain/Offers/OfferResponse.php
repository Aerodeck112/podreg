<?php

namespace App\Domain\Offers;

use App\Models\Offer;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Client feedback from the private page: "Sunt interesat" / "Cer modificări".
 * It is an expression of intent only — it never accepts the offer and never signs a contract.
 */
class OfferResponse
{
    public const INTERESTED = 'interested';

    public const CHANGES = 'changes_requested';

    public function record(Offer $offer, string $response, ?string $note = null): Offer
    {
        if (! in_array($response, [self::INTERESTED, self::CHANGES], true)) {
            throw new \InvalidArgumentException('Răspuns necunoscut.');
        }
        $note = $note !== null ? mb_substr(trim(strip_tags($note)), 0, 4000) : null;

        return DB::transaction(function () use ($offer, $response, $note) {
            $same = $offer->client_response === $response && (string) $offer->client_response_note === (string) $note;
            $offer->forceFill(['client_response' => $response, 'client_response_note' => $note ?: null, 'client_responded_at' => now()])->save();
            if ($same) {
                return $offer; // refresh / double submit: no duplicate task
            }
            $lead = $offer->lead;
            $label = $response === self::INTERESTED ? 'este interesat' : 'cere modificări';
            $lead?->log('offer.client_response', "Clientul {$label} pentru oferta {$offer->number} v{$offer->version_no} (din linkul privat; nu reprezintă semnarea contractului).".($note ? " Mesaj: {$note}" : ''),
                ['offer_id' => $offer->id, 'response' => $response], null);
            Task::create([
                'lead_id' => $offer->lead_id,
                'user_id' => $lead?->assigned_to,
                'title' => mb_substr($response === self::INTERESTED
                    ? "Sună clientul: interesat de oferta {$offer->number}"
                    : "Pregătește versiune nouă: clientul cere modificări la {$offer->number}", 0, 190),
                'type' => $response === self::INTERESTED ? 'call' : 'follow_up',
                'due_at' => now()->addDay(),
                'status' => 'open',
            ]);

            return $offer;
        });
    }
}
