<?php

namespace App\Domain\Crm;

use App\Domain\Outbox\Outbox;
use App\Models\CatalogItem;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use App\Support\Reference;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Single entry point for every request (contact, model form, configurator, chat, checkout, legacy API).
 * One transaction: contact + lead + configuration + source + consents + assignee + notification events (outbox).
 * The caller confirms to the visitor with the reference only AFTER this returns — and never claims e-mail delivery.
 */
class LeadIntake
{
    public function __construct(private LeadScorer $scorer, private Outbox $outbox) {}

    public function submit(LeadSubmission $s): Lead
    {
        if ($s->idempotencyKey && ($existing = Lead::where('idempotency_key', $s->idempotencyKey)->first())) {
            return $existing; // double click / retry
        }

        try {
            return DB::transaction(fn () => $this->create($s));
        } catch (UniqueConstraintViolationException $e) {
            if ($s->idempotencyKey && ($existing = Lead::where('idempotency_key', $s->idempotencyKey)->first())) {
                return $existing; // concurrent duplicate
            }
            throw $e;
        }
    }

    private function create(LeadSubmission $s): Lead
    {
        $contact = $this->resolveContact($s);
        $quote = $s->quoteId ? Quote::find($s->quoteId) : null;

        $lead = new Lead([
            'reference' => Reference::next('lead'),
            'contact_id' => $contact->id,
            'source' => $s->source,
            'status' => 'new',
            'catalog_item_id' => $s->catalogItemId,
            'quote_id' => $quote?->id,
            'name' => $s->name,
            'phone' => $s->phone,
            'email' => $s->email,
            'location' => $s->location,
            'country' => $s->country,
            'preferred_channel' => $s->preferredChannel,
            'sqm' => $s->sqm,
            'project_stage' => $s->projectStage,
            'levels' => $s->levels,
            'structure_type' => $s->structureType,
            'message' => $s->message,
            'budget_min_minor' => $s->budgetMinMinor,
            'budget_max_minor' => $s->budgetMaxMinor,
            'budget_currency' => $s->budgetCurrency,
            'budget_unknown' => $s->budgetUnknown,
            'timeline' => $s->timeline,
            'land_status' => $s->landStatus,
            'access_notes' => $s->accessNotes,
            'utilities' => $s->utilities,
            'wants_call' => $s->wantsCall,
            'estimate_total_minor' => $s->estimateTotalMinor ?? $quote?->total_minor,
            'estimate_currency' => $s->estimateCurrency ?? ($quote?->total_minor !== null ? $quote?->currency : null),
            'locale' => $s->locale,
            'page_url' => $s->pageUrl ? mb_substr($s->pageUrl, 0, 1000) : null,
            'utm' => LeadSubmission::cleanUtm($s->utm) ?: null,
            'consents' => [
                'privacy' => $s->privacyAcknowledged ? ['at' => now()->toIso8601String(), 'version' => Settings::get('legal.privacy_version')] : null,
                'marketing' => $s->marketingConsent ? ['at' => now()->toIso8601String()] : null,
            ],
            'idempotency_key' => $s->idempotencyKey,
            'quarantine' => $s->suspectedSpam ? 'spam_suspected' : null,
            'intent' => in_array($s->intent, LeadSubmission::INTENTS, true) ? $s->intent : null,
        ]);

        $comparable = $quote?->total_minor;
        $this->scorer->apply($lead, $comparable, $quote?->currency);
        $lead->assigned_to = $this->defaultAssignee();
        $lead->save();

        if ($s->marketingConsent && ! $contact->marketing_consent_at) {
            $contact->forceFill(['marketing_consent_at' => now(), 'marketing_consent_revoked_at' => null])->save();
        }

        $itemTitle = $s->catalogItemId ? CatalogItem::find($s->catalogItemId)?->t('title', 'ro') : null;
        $lead->log('created', 'Cerere primită din '.$s->source.($itemTitle ? ' pentru '.$itemTitle : ''), ['source' => $s->source], null);
        $other = $contact->leads()->where('id', '!=', $lead->id)->count();
        if ($other > 0) {
            $lead->log('linked', "Același contact are încă {$other} cerere/cereri. Istoricul rămâne separat pe fiecare cerere.", [], null);
        }
        if (! $lead->assigned_to) {
            $lead->log('alert', 'Cererea nu are responsabil. Setează responsabilul implicit în Setări.', [], null);
        }

        if (! $s->suspectedSpam) {
            if ($s->notifyClient && $s->email) {
                $this->outbox->queue('lead.client_confirmation', $s->email, ['lead_id' => $lead->id], $lead, $s->locale, "lead:{$lead->id}:client");
            }
            foreach ($this->internalRecipients($lead) as $to) {
                $this->outbox->queue('lead.internal_notification', $to, ['lead_id' => $lead->id], $lead, 'ro', "lead:{$lead->id}:internal:{$to}");
            }
            foreach ($s->extraOutbox as $i => $x) {
                $this->outbox->queue($x['type'], $x['recipient'], ($x['payload'] ?? []) + ['lead_id' => $lead->id], $lead, $x['locale'] ?? $s->locale, "lead:{$lead->id}:extra:{$i}");
            }
        }

        return $lead;
    }

    /** Same person may ask for several models: one contact, distinct requests. Match by e-mail first, then phone. */
    private function resolveContact(LeadSubmission $s): Contact
    {
        $email = Contact::normalizeEmail($s->email);
        $phone = Contact::normalizePhone($s->phone);
        $contact = null;
        if ($email) {
            $contact = Contact::where('email_normalized', $email)->whereNull('anonymized_at')->first();
        }
        if (! $contact && $phone && ! $email) {
            $contact = Contact::where('phone_normalized', $phone)->whereNull('anonymized_at')->first();
        }
        if ($contact) {
            // enrich blanks only; never overwrite what the team may have edited
            $contact->fill(array_filter([
                'phone' => $contact->phone ? null : $s->phone,
                'phone_normalized' => $contact->phone_normalized ? null : $phone,
                'locality' => $contact->locality ? null : $s->location,
                'country' => $contact->country ? null : $s->country,
                'preferred_channel' => $contact->preferred_channel ? null : $s->preferredChannel,
            ]))->save();

            return $contact;
        }

        return Contact::create([
            'name' => $s->name, 'email' => $s->email, 'email_normalized' => $email,
            'phone' => $s->phone, 'phone_normalized' => $phone, 'preferred_channel' => $s->preferredChannel,
            'locality' => $s->location, 'country' => $s->country, 'locale' => $s->locale,
        ]);
    }

    private function defaultAssignee(): ?int
    {
        $id = Settings::get('crm.default_assignee_id');

        return $id && User::whereKey($id)->where('is_active', true)->exists() ? (int) $id : null;
    }

    /** @return string[] */
    private function internalRecipients(Lead $lead): array
    {
        $to = array_filter((array) Settings::get('crm.notification_emails', []));
        if ($lead->assigned_to && ($u = User::find($lead->assigned_to))) {
            $to[] = $u->email;
        }

        return array_values(array_unique($to));
    }
}
