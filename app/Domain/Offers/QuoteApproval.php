<?php

namespace App\Domain\Offers;

use App\Models\Lead;
use App\Models\Offer;
use App\Models\OutboxMessage;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Trimite-mi devizul": the quote is prepared automatically, but it is NEVER sent without a person.
 *
 *  request (intent = send_quote, price computable) → draft quick quote, approval_status = pending
 *  „Aprob trimiterea"  → OfferSender::send (PDF frozen, one e-mail through the Outbox, double-click safe)
 *  „Nu trimite"        → declined with a reason; nothing is sent
 *
 * The draft carries exactly the figures of the recorded quote snapshot; if they cannot be reproduced,
 * no automatic draft is created and the request is handled manually.
 */
final class QuoteApproval
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const LABELS = [self::PENDING => 'Așteaptă aprobarea trimiterii', self::APPROVED => 'Trimitere aprobată', self::DECLINED => 'Netrimis (decizie)'];

    public const SETTING = 'crm.auto_quote_enabled';

    private static array $registered = [];

    public function __construct(private OfferBuilder $builder, private OfferSender $sender) {}

    public static function enabled(): bool
    {
        return (bool) Settings::get(self::SETTING, true);
    }

    /** Prepare the draft right after the request is committed. A failure here must never lose the request. */
    public static function register(): void
    {
        $dispatcher = Lead::getEventDispatcher();
        if ($dispatcher === null || isset(self::$registered[$key = spl_object_id($dispatcher)])) {
            return;
        }
        self::$registered = [$key => true];
        Lead::created(function (Lead $lead) {
            if ($lead->intent !== 'send_quote') {
                return;
            }
            DB::afterCommit(function () use ($lead) {
                try {
                    app(self::class)->prepareFor($lead->fresh() ?? $lead);
                } catch (\Throwable $e) {
                    report($e); // picked up again by prepareMissing()
                }
            });
        });
    }

    /** Why no automatic draft can be prepared for this request (null = it can). */
    public function blocker(Lead $lead): ?string
    {
        $quote = $lead->quote;

        return match (true) {
            ! self::enabled() => 'pregătirea automată este oprită din Setări CRM',
            $lead->intent !== 'send_quote' => 'clientul nu a cerut devizul pe e-mail',
            $lead->quarantine !== null => 'cererea este în carantina spam',
            ! filter_var((string) $lead->email, FILTER_VALIDATE_EMAIL) => 'cererea nu are o adresă de e-mail validă',
            ! $quote => 'cererea nu are un deviz înregistrat',
            (bool) $quote->requires_offer || $quote->total_minor === null || $quote->total_minor <= 0 => 'prețul nu este calculabil automat (necesită ofertă)',
            default => null,
        };
    }

    /** Idempotent: returns the existing automatic draft, creates it once, or returns null when it cannot be prepared. */
    public function prepareFor(Lead $lead): ?Offer
    {
        if ($existing = Offer::where('auto_for_lead_id', $lead->id)->first()) {
            return $existing;
        }
        if ($this->blocker($lead) !== null) {
            return null;
        }
        $quote = $lead->quote;

        try {
            return DB::transaction(function () use ($lead, $quote) {
                $offer = $this->builder->createFromLead($lead, null, 'quick_quote', null, false);
                // same figures as the recorded snapshot, or no automatic draft at all
                if ($offer->subtotal_minor !== (int) $quote->total_minor || strtoupper((string) $offer->currency) !== strtoupper((string) $quote->currency)) {
                    throw new QuoteMismatch("subtotal {$offer->subtotal_minor} {$offer->currency} ≠ deviz {$quote->total_minor} {$quote->currency}");
                }
                $offer->forceFill(['approval_status' => self::PENDING, 'approval_requested_at' => now(), 'auto_for_lead_id' => $lead->id])->save();
                $lead->log('quote.prepared', "Devizul {$offer->number} a fost pregătit automat din estimarea cererii și așteaptă aprobarea trimiterii. Nimic nu a fost trimis clientului.", ['offer_id' => $offer->id], null);

                return $offer;
            });
        } catch (UniqueConstraintViolationException) {
            return Offer::where('auto_for_lead_id', $lead->id)->first(); // prepared concurrently
        } catch (QuoteMismatch $e) {
            if (! $lead->activities()->where('type', 'quote.not_prepared')->exists()) {
                $lead->log('quote.not_prepared', 'Devizul nu a fost pregătit automat: cifrele ofertei nu reproduc exact estimarea înregistrată ('.$e->getMessage().'). Pregătește oferta manual.', [], null);
            }

            return null;
        }
    }

    /** Catch-up for requests whose draft could not be prepared at intake (error, quarantine released later, setting turned on). */
    public function prepareMissing(int $limit = 25): int
    {
        if (! self::enabled()) {
            return 0;
        }
        $n = 0;
        Lead::query()->where('intent', 'send_quote')->whereNull('quarantine')->whereNotNull('quote_id')
            ->whereIn('status', ['new', 'to_contact'])->where('created_at', '>=', now()->subDays(30))
            ->whereNotIn('id', Offer::query()->whereNotNull('auto_for_lead_id')->select('auto_for_lead_id'))
            ->whereNotIn('id', DB::table('activities')->where('type', 'quote.not_prepared')->select('lead_id'))
            ->orderBy('id')->limit($limit)->get()
            ->each(function (Lead $lead) use (&$n) {
                try {
                    $n += $this->prepareFor($lead) ? 1 : 0;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        return $n;
    }

    /** Drafts waiting for a decision, oldest first. */
    public static function pending(): Builder
    {
        return Offer::query()->where('approval_status', self::PENDING)->where('status', 'draft')->orderBy('approval_requested_at')->orderBy('id');
    }

    public static function isPending(Offer $offer): bool
    {
        return $offer->approval_status === self::PENDING && $offer->status === 'draft' && ! $offer->isLocked();
    }

    /** „Aprob trimiterea": one click = one e-mail (OfferSender is idempotent per offer). */
    public function approve(Offer $offer, ?string $recipient = null, ?int $userId = null): OutboxMessage
    {
        $userId ??= auth()->id();

        return DB::transaction(function () use ($offer, $recipient, $userId) {
            $fresh = Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($fresh->approval_status === self::DECLINED) {
                throw ValidationException::withMessages(['offer' => 'Pentru acest deviz s-a decis „Nu trimite”. Dacă s-a schimbat situația, trimite oferta din fișa ei, cu „Trimite clientului”.']);
            }
            if (self::isPending($fresh)) {
                $fresh->forceFill(['approval_status' => self::APPROVED, 'approval_decided_at' => now(), 'approval_decided_by' => $userId])->save();
                $fresh->lead?->log('quote.approved', "Trimiterea devizului {$fresh->number} a fost aprobată.", ['offer_id' => $fresh->id], $userId);
            }

            return $this->sender->send($fresh, $recipient, $userId); // second click returns the same outbox row
        });
    }

    /** „Nu trimite": the draft stays in the file for reference, nothing is sent. */
    public function decline(Offer $offer, string $reason, ?int $userId = null): Offer
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Scrie motivul pentru care devizul nu se trimite.']);
        }
        $userId ??= auth()->id();

        return DB::transaction(function () use ($offer, $reason, $userId) {
            $fresh = Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if (! self::isPending($fresh)) {
                throw ValidationException::withMessages(['offer' => 'Devizul nu mai așteaptă aprobare.']);
            }
            $fresh->forceFill(['approval_status' => self::DECLINED, 'approval_decided_at' => now(), 'approval_decided_by' => $userId, 'approval_note' => mb_substr($reason, 0, 255)])->save();
            $fresh->lead?->log('quote.declined', "Devizul {$fresh->number} NU se trimite. Motiv: {$fresh->approval_note}", ['offer_id' => $fresh->id], $userId);

            return $fresh;
        });
    }
}
