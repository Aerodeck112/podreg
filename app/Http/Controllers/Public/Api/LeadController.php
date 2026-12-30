<?php

namespace App\Http\Controllers\Public\Api;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\LeadRequest;
use App\Models\CatalogItem;
use App\Models\Lead;
use App\Models\LeadDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * One handler for the model form, contact form and generic configurator (JSON for the enhanced forms, classic POST + redirect without JS).
 * The server recalculates the quote from ids; totals of e-mail-only quotes never appear in the response.
 */
class LeadController extends Controller
{
    public function store(LeadRequest $request, PricingService $pricing, QuoteRecorder $recorder, LeadIntake $intake)
    {
        $locale = $this->locale($request);
        $form = $request->input('form');
        $json = $request->expectsJson() || $request->is('api/*');

        // double click / retry: answer with the same reference without recalculating or re-attaching anything
        if ($existing = Lead::where('idempotency_key', $request->input('idempotency_key'))->first()) {
            return $this->done($request, $existing, $json, true);
        }

        $item = null;
        $quote = null;
        $result = null;
        if ($form === 'model') {
            $item = CatalogItem::query()->publishedIn($locale)->find($request->integer('item_id'));
            if (! $item || ! $item->isPublishedIn($locale)) {
                throw ValidationException::withMessages(['item_id' => __('Modelul nu mai este disponibil. Reîncarcă pagina.')]);
            }
            $valid = $item->options()->where('is_active', true)->where('kind', '!=', 'included')->pluck('id')->all();
            $optionIds = array_values(array_intersect($request->input('option_ids', []), $valid));
            $result = $pricing->quoteForItem($item, $optionIds, null, $locale);

            if ($request->filled('price_hash') && ! hash_equals($result->priceHash, (string) $request->input('price_hash'))) {
                $message = __('Prețul sau configurația s-au schimbat de când ai deschis pagina. Verifică devizul actualizat și trimite din nou.');
                if ($json) {
                    return response()->json(['ok' => false, 'error' => 'price_changed', 'message' => $message, 'quote' => $result->toPublicArray($locale)], 409);
                }

                return redirect()->away($this->backUrl($request))->withInput($request->except(['attachment', 'price_hash']))->with('lead_price_changed', $message);
            }
        } elseif ($form === 'configurator') {
            $result = $pricing->quoteGeneric((string) $request->input('sqm'), $locale); // throws 422 outside 10–300 m²
        }
        if ($result) {
            $quote = $recorder->record($result, $item?->id, $locale);
        }

        [$bMin, $bMax, $bCur] = $request->budget();
        $message = trim((string) $request->input('message'));
        if ($form === 'model' && $request->input('intent')) {
            $tag = $request->input('intent') === 'modify' ? '[Vrea să modifice proiectul]' : '[Cere devizul rapid pe e-mail]';
            $message = trim($tag."\n".$message);
        }

        $lead = $intake->submit(new LeadSubmission(
            source: ['model' => 'model_form', 'contact' => 'contact', 'configurator' => 'configurator'][$form],
            name: trim((string) $request->input('name')),
            email: $request->input('email') ?: null,
            phone: $request->input('phone') ?: null,
            preferredChannel: $request->input('preferred_channel'),
            location: $request->input('location'),
            country: $request->input('country'),
            message: $message !== '' ? $message : null,
            catalogItemId: $item?->id,
            quoteId: $quote?->id,
            sqm: $form === 'configurator' ? str_replace(',', '.', (string) $request->input('sqm')) : null,
            projectStage: $request->input('project_stage'),
            levels: $request->filled('levels') ? $request->integer('levels') : null,
            structureType: $request->input('structure_type'),
            budgetMinMinor: $bMin,
            budgetMaxMinor: $bMax,
            budgetCurrency: $bCur,
            budgetUnknown: $request->boolean('budget_unknown'),
            timeline: $request->input('timeline'),
            landStatus: $request->input('land_status'),
            accessNotes: $request->input('access_notes'),
            utilities: $request->input('utilities') ?: null,
            wantsCall: $request->boolean('wants_call'),
            locale: $locale,
            pageUrl: $request->input('page_url') ?: $request->headers->get('referer'),
            utm: (array) $request->input('utm', []),
            privacyAcknowledged: true,
            marketingConsent: $request->boolean('marketing'),
            idempotencyKey: $request->input('idempotency_key'),
            suspectedSpam: $request->suspectedSpam(),
        ));

        if ($lead->wasRecentlyCreated && ($file = $request->file('attachment')) instanceof UploadedFile && $file->isValid()) {
            $this->attach($lead, $file);
        }

        return $this->done($request, $lead, $json, false);
    }

    /** Private storage (local disk, outside public/); only the CRM can serve it after authentication. */
    private function attach(Lead $lead, UploadedFile $file): void
    {
        $path = $file->store('leads/'.$lead->id, 'local');
        LeadDocument::create([
            'lead_id' => $lead->id,
            'kind' => 'attachment',
            'original_name' => mb_substr(basename((string) $file->getClientOriginalName()), 0, 255),
            'disk' => 'local',
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize() ?: 0,
            'sha256' => hash_file('sha256', Storage::disk('local')->path($path)),
        ]);
    }

    private function done(LeadRequest $request, Lead $lead, bool $json, bool $duplicate)
    {
        $byEmail = $request->input('form') === 'configurator';
        $message = $byEmail
            ? __('Am înregistrat cererea. Estimarea se trimite exclusiv prin e-mail, la adresa pe care ai scris-o.')
            : __('Am înregistrat cererea ta. Te contactăm pe canalul ales.');
        $note = $lead->email ? __('Confirmarea pleacă pe e-mail în câteva minute. Dacă nu o găsești, verifică folderul Spam sau sună-ne.') : null;

        if ($json) {
            return response()->json(['ok' => true, 'reference' => $lead->reference, 'message' => $message, 'note' => $note, 'duplicate' => $duplicate], $duplicate ? 200 : 201);
        }

        return redirect()->away($this->backUrl($request), 303)->with('lead_ok', ['reference' => $lead->reference, 'message' => $message, 'note' => $note, 'form' => $request->input('form')]);
    }

    private function backUrl(LeadRequest $request): string
    {
        return $request->backUrl();
    }

    private function locale(LeadRequest $request): string
    {
        $l = (string) $request->input('locale', app()->getLocale());
        if (! array_key_exists($l, config('podreg.locales'))) {
            $l = config('podreg.default_locale');
        }
        app()->setLocale($l);

        return $l;
    }
}
