<?php

namespace App\Http\Controllers\Crm;

use App\Domain\Offers\Documents\OfferPdf;
use App\Domain\Offers\OfferDocumentData;
use App\Domain\Offers\OfferLink;
use App\Domain\Offers\OfferResponse;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Private offer page reached with the token from the e-mail. Never indexed, never cached.
 * Expired → 410, revoked → 403, unknown → 404. Shows only client-safe data (no internal cost).
 */
class OfferPublicController extends Controller
{
    public function __construct(private OfferLink $links, private OfferDocumentData $data) {}

    public function show(string $token): Response
    {
        [$state, $offer] = $this->links->resolve($token);
        if ($state !== OfferLink::OK) {
            return $this->unavailable($state, $offer);
        }
        app()->setLocale($offer->locale);

        return $this->secure(response()->view('crm.offer-public', [
            'offer' => $offer, 'doc' => $this->data->for($offer), 'token' => $token, 'l' => $offer->locale,
        ]));
    }

    public function pdf(string $token, OfferPdf $pdf): Response
    {
        [$state, $offer] = $this->links->resolve($token);
        if ($state !== OfferLink::OK) {
            return $this->unavailable($state, $offer);
        }
        $stored = $offer->snapshot['pdf'] ?? null;
        $bytes = $stored && Storage::disk($stored['disk'])->exists($stored['path'])
            ? Storage::disk($stored['disk'])->get($stored['path'])
            : $pdf->render($offer);

        return $this->secure(response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.OfferPdf::filename($offer).'"',
        ]));
    }

    public function respond(Request $request, string $token, OfferResponse $responses): Response
    {
        [$state, $offer] = $this->links->resolve($token);
        if ($state !== OfferLink::OK) {
            return $this->unavailable($state, $offer);
        }
        app()->setLocale($offer->locale);
        $data = $request->validate([
            'response' => ['required', 'in:'.OfferResponse::INTERESTED.','.OfferResponse::CHANGES],
            'message' => ['nullable', 'string', 'max:4000', 'required_if:response,'.OfferResponse::CHANGES],
        ], ['message.required_if' => trans('offers.public.message_required')]);
        $responses->record($offer, $data['response'], $data['message'] ?? null);

        return redirect()->route('crm.offer.public', ['token' => $token])
            ->with('offer_thanks', $data['response'] === OfferResponse::INTERESTED ? 'thanks_interested' : 'thanks_changes')
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'no-store, private']);
    }

    private function unavailable(string $state, ?Offer $offer): Response
    {
        if ($state === OfferLink::NOT_FOUND) {
            abort(404);
        }
        app()->setLocale($offer->locale ?: 'ro');
        $status = $state === OfferLink::REVOKED ? 403 : 410;

        return $this->secure(response()->view('crm.offer-unavailable', ['state' => $state, 'l' => app()->getLocale()], $status));
    }

    private function secure(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
