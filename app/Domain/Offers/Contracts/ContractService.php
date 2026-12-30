<?php

namespace App\Domain\Offers\Contracts;

use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\Offer;
use App\Support\Reference;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\TemplateProcessor;

/**
 * Contract templates (DOCX with ${variables}) and contracts.
 *  - upload: variables are read from the file; unknown ones are reported, never silently dropped;
 *  - preview: values + warnings (missing / unknown) before anything is generated;
 *  - generate: only from the ACCEPTED version of an offer; the DOCX is stored on the private disk;
 *  - signed PDF attach / contract received as PDF: private archive with SHA-256.
 */
class ContractService
{
    public const MISSING_MARK = '__________';

    /** @return array{variables:string[],unknown:string[]} */
    public function inspect(string $absolutePath): array
    {
        try {
            $vars = array_values(array_unique((new TemplateProcessor($absolutePath))->getVariables()));
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['file' => 'Fișierul nu este un șablon DOCX valid: '.$e->getMessage()]);
        }
        sort($vars);

        return ['variables' => $vars, 'unknown' => array_values(array_diff($vars, array_keys(ContractVariables::ALLOWED)))];
    }

    public function storeTemplate(UploadedFile|string $file, string $name, string $locale = 'ro', ?int $userId = null): ContractTemplate
    {
        $source = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $original = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);
        if (strtolower(pathinfo($original, PATHINFO_EXTENSION)) !== 'docx') {
            throw ValidationException::withMessages(['file' => 'Șablonul trebuie să fie un fișier DOCX.']);
        }
        $info = $this->inspect($source);
        $path = 'contract-templates/'.bin2hex(random_bytes(8)).'.docx';
        Storage::disk('local')->put($path, file_get_contents($source));

        return ContractTemplate::create([
            'name' => $name, 'locale' => $locale, 'disk' => 'local', 'path' => $path, 'original_name' => mb_substr($original, 0, 255),
            'variables' => $info['variables'], 'unknown_variables' => $info['unknown'], 'is_active' => true, 'created_by' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * @return array{values:array<string,string>,missing:string[],unknown:string[],warnings:string[]}
     */
    public function preview(Offer $offer, ContractTemplate $template, array $input = []): array
    {
        $values = ContractVariables::valuesFor($offer, $input, $template->locale);
        $used = (array) $template->variables;
        $unknown = array_values(array_diff($used, array_keys(ContractVariables::ALLOWED)));
        $missing = array_values(array_filter($used, fn ($v) => isset(ContractVariables::ALLOWED[$v]) && trim((string) ($values[$v] ?? '')) === ''));
        $warnings = [];
        foreach ($missing as $v) {
            $warnings[] = 'Lipsește valoarea pentru ${'.$v.'} ('.ContractVariables::ALLOWED[$v].'). În document va apărea „'.self::MISSING_MARK.'”.';
        }
        foreach ($unknown as $v) {
            $warnings[] = 'Variabilă necunoscută în șablon: ${'.$v.'}. Rămâne neînlocuită în document.';
        }
        if ($offer->status !== 'accepted') {
            $warnings[] = 'Oferta nu este marcată ca acceptată: contractul nu poate fi generat.';
        }

        return ['values' => array_intersect_key($values, array_flip($used)), 'missing' => $missing, 'unknown' => $unknown, 'warnings' => $warnings];
    }

    public function generate(Offer $offer, ContractTemplate $template, array $input = [], ?int $userId = null): Contract
    {
        if ($offer->status !== 'accepted' || ! $offer->isLocked()) {
            throw ValidationException::withMessages(['offer' => 'Contractul se generează numai din versiunea ACCEPTATĂ a ofertei.']);
        }

        return DB::transaction(function () use ($offer, $template, $input, $userId) {
            $number = Reference::next('contract', 'CT');
            $input['contract_number'] = $number;
            $preview = $this->preview($offer, $template, $input);
            $values = ContractVariables::valuesFor($offer, $input, $template->locale);

            $processor = new TemplateProcessor(Storage::disk($template->disk)->path($template->path));
            foreach ((array) $template->variables as $var) {
                if (! isset(ContractVariables::ALLOWED[$var])) {
                    continue; // unknown variables stay visible as ${name} for the human to fix
                }
                $value = trim((string) ($values[$var] ?? ''));
                $processor->setValue($var, htmlspecialchars($value === '' ? self::MISSING_MARK : $value, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
            }
            $contract = Contract::create([
                'number' => $number, 'lead_id' => $offer->lead_id, 'offer_id' => $offer->id, 'contract_template_id' => $template->id, 'origin' => 'generated',
                'status' => 'generated', 'currency' => $offer->currency, 'total_minor' => $offer->total_minor, 'advance_minor' => $input['advance_minor'] ?? null,
                'variables' => $values, 'warnings' => $preview['warnings'], 'disk' => 'local', 'created_by' => $userId ?? auth()->id(),
            ]);
            $path = 'contracts/'.$contract->id.'/'.preg_replace('/[^A-Za-z0-9._-]+/', '-', 'Contract-'.$number).'.docx';
            $tmp = tempnam(sys_get_temp_dir(), 'ctr');
            $processor->saveAs($tmp);
            Storage::disk('local')->put($path, file_get_contents($tmp));
            @unlink($tmp);
            $contract->forceFill(['document_path' => $path])->save();
            LeadDocument::create([
                'lead_id' => $offer->lead_id, 'user_id' => $userId ?? auth()->id(), 'kind' => 'contract', 'original_name' => basename($path), 'disk' => 'local', 'path' => $path,
                'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'file_size' => Storage::disk('local')->size($path), 'sha256' => hash('sha256', Storage::disk('local')->get($path)),
            ]);
            $offer->lead?->log('contract.generated', "Contract {$number} generat din oferta acceptată {$offer->number} v{$offer->version_no}".($preview['warnings'] ? ' — cu '.count($preview['warnings']).' avertizări de verificat' : '').'.', ['contract_id' => $contract->id], $userId);

            return $contract;
        });
    }

    public function attachSigned(Contract $contract, UploadedFile|string $pdf, ?int $userId = null): Contract
    {
        $bytes = $pdf instanceof UploadedFile ? file_get_contents($pdf->getRealPath()) : $pdf;
        $this->assertPdf($bytes);

        return DB::transaction(function () use ($contract, $bytes, $userId) {
            $path = 'contracts/'.$contract->id.'/semnat-'.bin2hex(random_bytes(6)).'.pdf';
            Storage::disk('local')->put($path, $bytes);
            $contract->forceFill(['signed_path' => $path, 'signed_sha256' => hash('sha256', $bytes), 'signed_at' => now(), 'status' => 'signed'])->save();
            LeadDocument::create([
                'lead_id' => $contract->lead_id, 'user_id' => $userId ?? auth()->id(), 'kind' => 'signed_contract', 'original_name' => "Contract-{$contract->number}-semnat.pdf",
                'disk' => 'local', 'path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'sha256' => $contract->signed_sha256,
            ]);
            $contract->lead?->log('contract.signed', "PDF-ul semnat al contractului {$contract->number} a fost atașat și arhivat privat.", ['contract_id' => $contract->id], $userId);

            return $contract;
        });
    }

    /** A contract that arrived already signed as a PDF (not generated here). */
    public function registerReceived(Lead $lead, UploadedFile|string $pdf, ?Offer $offer = null, array $input = [], ?int $userId = null): Contract
    {
        $bytes = $pdf instanceof UploadedFile ? file_get_contents($pdf->getRealPath()) : $pdf;
        $this->assertPdf($bytes);

        return DB::transaction(function () use ($lead, $bytes, $offer, $input, $userId) {
            $contract = Contract::create([
                'number' => $input['number'] ?? Reference::next('contract', 'CT'), 'lead_id' => $lead->id, 'offer_id' => $offer?->id, 'origin' => 'received', 'status' => 'draft',
                'currency' => $input['currency'] ?? $offer?->currency ?? 'EUR', 'total_minor' => $input['total_minor'] ?? $offer?->total_minor, 'advance_minor' => $input['advance_minor'] ?? null,
                'disk' => 'local', 'created_by' => $userId ?? auth()->id(),
            ]);

            return $this->attachSigned($contract, $bytes, $userId);
        });
    }

    private function assertPdf(string $bytes): void
    {
        if (! str_starts_with(ltrim($bytes), '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'Fișierul nu este un PDF valid.']);
        }
    }
}
