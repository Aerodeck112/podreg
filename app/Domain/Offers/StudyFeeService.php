<?php

namespace App\Domain\Offers;

use App\Models\Contract;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\StudyFeeCredit;
use App\Support\Money;
use App\Support\Reference;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Technical & financial study (flow from /proces/): estimate → plans → study offer (500–1.000 RON by complexity)
 * → acceptance + manually verified payment → detailed offer → contract.
 * The fee is deducted from the CONTRACT advance exactly once: ledger `study_fee_credits`
 * (amount, currency, applied on contract X at date Y), limited to the advance balance,
 * second application blocked, different currencies → manual review (no implicit FX).
 * Completely separate from the Tiny House advance (shop module).
 */
class StudyFeeService
{
    public function __construct(private OfferBuilder $builder, private OfferTotals $totals, private OfferSender $sender) {}

    /** @return array{min_minor:int,max_minor:int,currency:string,confirmed:bool,vat_mode:string,vat_rate_bp:?int} */
    public static function policy(): array
    {
        return [
            'min_minor' => (int) Settings::get('crm.study_fee_min_minor', 50000),
            'max_minor' => (int) Settings::get('crm.study_fee_max_minor', 100000),
            'currency' => (string) Settings::get('crm.study_fee_currency', 'RON'),
            'confirmed' => (bool) Settings::get('crm.study_fee_confirmed', false), // „de confirmat” until the owner validates the policy
            'vat_mode' => (string) Settings::get('crm.study_fee_vat_mode', 'unknown'),
            'vat_rate_bp' => Settings::get('crm.study_fee_vat_rate_bp') !== null ? (int) Settings::get('crm.study_fee_vat_rate_bp') : null,
        ];
    }

    /** Draft study offer + its ledger row (pending payment). Sending stays blocked until the policy is confirmed. */
    public function createOffer(Lead $lead, int $amountMinor, ?int $userId = null): Offer
    {
        $p = self::policy();
        if ($amountMinor < $p['min_minor'] || $amountMinor > $p['max_minor']) {
            throw ValidationException::withMessages(['amount' => 'Taxa de studiu trebuie să fie între '.Money::of($p['min_minor'], $p['currency'])->format('ro').' și '.Money::of($p['max_minor'], $p['currency'])->format('ro').'.']);
        }

        return DB::transaction(function () use ($lead, $amountMinor, $p, $userId) {
            $locale = in_array($lead->locale, array_keys(config('podreg.locales')), true) ? $lead->locale : 'ro';
            $subject = $lead->item ? (string) $lead->item->t('title', $locale) : $lead->name;
            $offer = Offer::create([
                'lead_id' => $lead->id, 'number' => Reference::next('offer', 'OF'), 'version_no' => 1, 'type' => 'technical_study', 'status' => 'draft',
                'title' => trans('offers.study_title', ['subject' => $subject], $locale), 'catalog_item_id' => $lead->catalog_item_id,
                'currency' => $p['currency'], 'vat_mode' => $p['vat_mode'], 'vat_rate_bp' => $p['vat_rate_bp'], 'locale' => $locale,
                'valid_until' => now()->addDays((int) Settings::get('crm.offer_valid_days', 30))->toDateString(),
                'meta' => ['financial_after' => 0], 'created_by' => $userId ?? auth()->id(),
            ]);
            $offer->items()->create($this->builder->lineAttributes([
                'code' => 'STUDIU', 'description' => trans('offers.study_line', [], $locale), 'unit' => trans('offers.units.pcs', [], $locale), 'qty' => '1', 'unit_price_minor' => $amountMinor,
            ], 1));
            $this->totals->recalculate($offer);
            StudyFeeCredit::create([
                'lead_id' => $lead->id, 'offer_id' => $offer->id, 'amount_minor' => $amountMinor, 'currency' => $p['currency'], 'status' => 'pending_payment',
                'journal' => [$this->entry('created', 'Ofertă de studiu creată'.($p['confirmed'] ? '' : ' (politica taxei: de confirmat)').'.', $userId)],
            ]);
            $lead->log('study.created', "Ofertă de studiu tehnico-financiar {$offer->number}: ".Money::of($amountMinor, $p['currency'])->format('ro').'.', ['offer_id' => $offer->id], $userId);

            return $offer->fresh(['items', 'sections']);
        });
    }

    public function creditFor(Offer $offer): ?StudyFeeCredit
    {
        // the credit follows the number across versions: it is attached to the first version it was created for
        return StudyFeeCredit::whereIn('offer_id', Offer::where('number', $offer->number)->pluck('id'))->first();
    }

    /** Client accepted the study offer (staff action). Payment is verified separately. */
    public function accept(Offer $offer, ?int $userId = null): StudyFeeCredit
    {
        $credit = $this->creditFor($offer) ?? throw new StudyFeeException('Oferta nu are registru de taxă de studiu.');
        $this->sender->markAccepted($offer, $userId);
        if (! $credit->accepted_at) {
            $credit->forceFill(['accepted_at' => now(), 'journal' => array_merge($credit->journal ?? [], [$this->entry('accepted', "Oferta {$offer->number} v{$offer->version_no} acceptată.", $userId)])])->save();
        }

        return $credit;
    }

    /** Manual verification of the received payment (bank statement / receipt). Only then the credit becomes available. */
    public function verifyPayment(StudyFeeCredit $credit, ?string $note = null, ?int $userId = null): StudyFeeCredit
    {
        return DB::transaction(function () use ($credit, $note, $userId) {
            $credit = StudyFeeCredit::whereKey($credit->id)->lockForUpdate()->firstOrFail();
            if ($credit->status !== 'pending_payment') {
                throw new StudyFeeException('Plata a fost deja verificată sau registrul nu mai așteaptă o plată.');
            }
            if (! $credit->accepted_at) {
                throw new StudyFeeException('Oferta de studiu trebuie marcată ca acceptată înainte de verificarea plății.');
            }
            $credit->forceFill([
                'status' => 'available', 'paid_verified_at' => now(), 'verified_by' => $userId ?? auth()->id(), 'payment_note' => $note ? mb_substr($note, 0, 255) : null,
                'journal' => array_merge($credit->journal ?? [], [$this->entry('payment_verified', 'Plată verificată manual'.($note ? ": {$note}" : '').'.', $userId)]),
            ])->save();
            $credit->lead?->log('study.paid', 'Plata taxei de studiu ('.Money::of($credit->amount_minor, $credit->currency)->format('ro').') a fost verificată manual. Suma devine deductibilă din avansul contractului, o singură dată.', ['credit_id' => $credit->id], $userId);

            return $credit;
        });
    }

    /**
     * Deduct the study fee from the contract advance — once.
     * Different currencies: nothing is subtracted; the credit goes to manual review.
     */
    public function applyToContract(StudyFeeCredit $credit, Contract $contract, ?int $userId = null): StudyFeeCredit
    {
        return DB::transaction(function () use ($credit, $contract, $userId) {
            $credit = StudyFeeCredit::whereKey($credit->id)->lockForUpdate()->firstOrFail();
            $contract = Contract::whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if ($credit->status === 'applied') {
                $on = $credit->contract?->number ?? '#'.$credit->applied_contract_id;
                throw new StudyFeeException("Taxa de studiu a fost deja dedusă pe contractul {$on} la ".$credit->applied_at?->timezone(config('podreg.display_timezone'))->format('d.m.Y').'. Deducerea se face o singură dată.');
            }
            if (! in_array($credit->status, ['available', 'needs_review'], true)) {
                throw new StudyFeeException('Taxa de studiu nu este disponibilă pentru deducere (plata nu a fost verificată).');
            }
            if ((int) $credit->lead_id !== (int) $contract->lead_id) {
                throw new StudyFeeException('Taxa de studiu aparține altei cereri decât contractul.');
            }
            if ($contract->study_fee_deducted_minor > 0) {
                throw new StudyFeeException("Pe contractul {$contract->number} s-a dedus deja o taxă de studiu.");
            }
            if ($contract->advance_minor === null) {
                throw new StudyFeeException("Contractul {$contract->number} nu are avansul completat.");
            }
            if ($credit->currency !== $contract->currency) {
                $note = "Monede diferite: taxa este în {$credit->currency}, avansul contractului {$contract->number} în {$contract->currency}. Nu s-a dedus nimic; este necesară revizuire manuală (curs și sumă stabilite de om).";
                $credit->forceFill(['status' => 'needs_review', 'review_note' => $note, 'journal' => array_merge($credit->journal ?? [], [$this->entry('needs_review', $note, $userId)])])->save();
                $credit->lead?->log('study.review', $note, ['credit_id' => $credit->id, 'contract_id' => $contract->id], $userId);

                return $credit;
            }

            return $this->book($credit, $contract, min($credit->amount_minor, $contract->advanceBalanceMinor()), $userId, null);
        });
    }

    /** After human review (e.g. different currencies): apply an explicit amount expressed in the CONTRACT currency. Still once only. */
    public function applyReviewed(StudyFeeCredit $credit, Contract $contract, int $amountInContractCurrencyMinor, string $note, ?int $userId = null): StudyFeeCredit
    {
        return DB::transaction(function () use ($credit, $contract, $amountInContractCurrencyMinor, $note, $userId) {
            $credit = StudyFeeCredit::whereKey($credit->id)->lockForUpdate()->firstOrFail();
            $contract = Contract::whereKey($contract->id)->lockForUpdate()->firstOrFail();
            if ($credit->status !== 'needs_review') {
                throw new StudyFeeException('Registrul nu este în revizuire manuală.');
            }
            if ($contract->study_fee_deducted_minor > 0 || $contract->advance_minor === null || (int) $credit->lead_id !== (int) $contract->lead_id) {
                throw new StudyFeeException('Contractul nu poate primi această deducere.');
            }
            if (trim($note) === '' || $amountInContractCurrencyMinor <= 0) {
                throw new StudyFeeException('Revizuirea manuală cere o sumă pozitivă și o justificare (curs folosit, sursă).');
            }

            return $this->book($credit, $contract, min($amountInContractCurrencyMinor, $contract->advanceBalanceMinor()), $userId, $note);
        });
    }

    private function book(StudyFeeCredit $credit, Contract $contract, int $applied, ?int $userId, ?string $reviewNote): StudyFeeCredit
    {
        $contract->forceFill(['study_fee_deducted_minor' => $applied])->save();
        $text = 'Taxă de studiu dedusă din avansul contractului '.$contract->number.': '.Money::of($applied, $contract->currency)->format('ro')
            .($reviewNote === null && $applied < $credit->amount_minor ? ' (limitată la soldul avansului; diferența nu se reportează)' : '')
            .($reviewNote ? " — revizuire manuală: {$reviewNote}" : '').'.';
        $credit->forceFill([
            'status' => 'applied', 'applied_contract_id' => $contract->id, 'applied_minor' => $applied, 'applied_at' => now(), 'applied_by' => $userId ?? auth()->id(),
            'review_note' => $reviewNote ?? $credit->review_note,
            'journal' => array_merge($credit->journal ?? [], [$this->entry('applied', $text, $userId)]),
        ])->save();
        $credit->lead?->log('study.applied', $text, ['credit_id' => $credit->id, 'contract_id' => $contract->id, 'applied_minor' => $applied], $userId);

        return $credit;
    }

    private function entry(string $event, string $note, ?int $userId): array
    {
        return ['at' => now()->toIso8601String(), 'by' => $userId ?? auth()->id(), 'event' => $event, 'note' => $note];
    }
}
