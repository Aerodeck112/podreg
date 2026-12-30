<?php

namespace App\Http\Controllers\Crm;

use App\Domain\Crm\LeadExport;
use App\Domain\Offers\Documents\OfferDocx;
use App\Domain\Offers\Documents\OfferPdf;
use App\Domain\Offers\Documents\OfferXlsx;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Private CRM files: served only to authenticated staff with the right ability, straight from the private disk. */
class CrmFileController extends Controller
{
    public function leadDocument(LeadDocument $document): Response
    {
        Gate::authorize('crm.view');

        return $this->file($document->disk, $document->path, $document->original_name, $document->mime_type);
    }

    public function offerFile(Offer $offer, string $format, OfferPdf $pdf, OfferDocx $docx, OfferXlsx $xlsx): Response
    {
        Gate::authorize('offers.view');
        [$bytes, $mime] = match ($format) {
            'pdf' => [$pdf->render($offer), 'application/pdf'],
            'docx' => [$docx->render($offer), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'xlsx' => [$xlsx->render($offer), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        };

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($format === 'pdf' ? 'inline' : 'attachment').'; filename="'.OfferPdf::filename($offer, $format).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** HTML preview of exactly what the client will see on the private page (without response buttons working). */
    public function offerPreview(Offer $offer, OfferPdf $pdf): Response
    {
        Gate::authorize('offers.view');

        return response($pdf->render($offer), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="previzualizare.pdf"', 'Cache-Control' => 'no-store, private']);
    }

    public function contractFile(Contract $contract, string $which): Response
    {
        Gate::authorize('offers.view');
        $path = $which === 'semnat' ? $contract->signed_path : $contract->document_path;
        abort_unless($path, 404);

        return $this->file($contract->disk, $path, 'Contract-'.$contract->number.($which === 'semnat' ? '-semnat.pdf' : '.docx'));
    }

    public function contractTemplate(ContractTemplate $template): Response
    {
        Gate::authorize('offers.view');

        return $this->file($template->disk, $template->path, $template->original_name);
    }

    public function exportLeads(Request $request, LeadExport $export): Response
    {
        Gate::authorize('export.leads');
        $query = Lead::query();
        foreach (['status', 'source', 'assigned_to', 'locale', 'country', 'catalog_item_id'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        $request->boolean('quarantine') ? $query->whereNotNull('quarantine') : $query->whereNull('quarantine');
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'lead.export', 'after' => ['filters' => $request->query(), 'count' => (clone $query)->count()],
            'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'created_at' => now()]);

        return response($export->toCsv($query), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="cereri-podreg-'.now()->format('Ymd-His').'.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function file(string $disk, string $path, string $name, ?string $mime = null): Response
    {
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $name, array_filter(['Content-Type' => $mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']));
    }
}
