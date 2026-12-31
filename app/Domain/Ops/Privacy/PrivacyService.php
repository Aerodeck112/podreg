<?php

namespace App\Domain\Ops\Privacy;

use App\Domain\Ops\Security\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Date personale: export (dreptul de acces/portabilitate), ștergere prin anonimizare, retenție configurabilă.
 * Tabelele altor module sunt tratate defensiv (Schema::hasTable / hasColumn): un modul lipsă nu oprește operația.
 * Înregistrările financiare (comenzi, plăți, contracte, dovezi de plată) NU se șterg: obligații legale de păstrare.
 */
final class PrivacyService
{
    public const MARK = '[anonimizat]';

    /** Tabele legate de o cerere (lead_id) care conțin date personale libere. */
    private const LEAD_CHILDREN = ['lead_notes', 'tasks', 'activities', 'lead_documents', 'offers', 'contracts', 'study_fee_credits', 'delivery_checks', 'carts'];

    /** Tabele financiare: se exportă, dar nu se modifică la ștergere. */
    private const FINANCIAL = ['orders', 'payments', 'payment_proofs', 'order_installments', 'contracts', 'study_fee_credits', 'invoices'];

    // --- export ----------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> toate datele contactului, grupate pe tabele */
    public function collect(int $contactId): array
    {
        $contact = DB::table('contacts')->where('id', $contactId)->first();
        if (! $contact) {
            throw new \RuntimeException("Contactul #{$contactId} nu există.");
        }
        $data = ['exported_at' => now()->toIso8601String(), 'contact' => (array) $contact, 'leads' => [], 'related' => []];

        $leadIds = [];
        if (Schema::hasTable('leads')) {
            $leads = DB::table('leads')->where('contact_id', $contactId)->get();
            $data['leads'] = $leads->map(fn ($r) => (array) $r)->all();
            $leadIds = $leads->pluck('id')->all();
        }
        foreach (array_unique([...self::LEAD_CHILDREN, ...self::FINANCIAL]) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = collect();
            if (Schema::hasColumn($table, 'contact_id')) {
                $rows = $rows->merge(DB::table($table)->where('contact_id', $contactId)->get());
            }
            if ($leadIds && Schema::hasColumn($table, 'lead_id')) {
                $rows = $rows->merge(DB::table($table)->whereIn('lead_id', $leadIds)->get());
            }
            if ($rows->isNotEmpty()) {
                $data['related'][$table] = $rows->unique('id')->map(fn ($r) => $this->withoutInternals((array) $r))->values()->all();
            }
        }
        // rânduri legate prin comandă (plăți, dovezi)
        $orderIds = array_column($data['related']['orders'] ?? [], 'id');
        foreach (['payments', 'payment_proofs', 'order_installments'] as $table) {
            if ($orderIds && Schema::hasTable($table) && Schema::hasColumn($table, 'order_id')) {
                $rows = DB::table($table)->whereIn('order_id', $orderIds)->get();
                if ($rows->isNotEmpty()) {
                    $data['related'][$table] = collect($data['related'][$table] ?? [])->merge($rows->map(fn ($r) => $this->withoutInternals((array) $r)))->unique('id')->values()->all();
                }
            }
        }

        return $data;
    }

    /** Scrie exportul ca ZIP (date.json + documentele atașate) pe discul privat. @return string calea absolută */
    public function export(int $contactId, bool $withFiles = true): string
    {
        $data = $this->collect($contactId);
        $dir = storage_path('app/private/privacy-exports');
        @mkdir($dir, 0700, true);
        $file = $dir.'/contact-'.$contactId.'-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.zip';

        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new \RuntimeException('Nu pot crea arhiva de export.');
        }
        $zip->addFromString('date.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('CITESTE-MA.txt', "Export al datelor personale pentru contactul #{$contactId}, generat la ".now()->toDateTimeString()." (UTC).\nConține datele de contact, cererile și înregistrările asociate.\n");
        if ($withFiles) {
            foreach ($data['related']['lead_documents'] ?? [] as $doc) {
                try {
                    $disk = Storage::disk($doc['disk'] ?? 'local');
                    if (! empty($doc['path']) && $disk->exists($doc['path'])) {
                        $zip->addFromString('documente/'.$doc['id'].'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($doc['original_name'] ?? 'fisier')), (string) $disk->get($doc['path']));
                    }
                } catch (\Throwable) {
                }
            }
        }
        $zip->close();
        @chmod($file, 0600);
        Audit::log('privacy.exported', null, null, ['contact_id' => $contactId, 'file' => basename($file)]);

        return $file;
    }

    // --- ștergere (anonimizare) ------------------------------------------------------------------------------------

    /** @return array<string, mixed> raport: ce s-a anonimizat și ce s-a păstrat */
    public function erase(int $contactId, bool $dryRun = false): array
    {
        $contact = DB::table('contacts')->where('id', $contactId)->first();
        if (! $contact) {
            throw new \RuntimeException("Contactul #{$contactId} nu există.");
        }
        $leadIds = Schema::hasTable('leads') ? DB::table('leads')->where('contact_id', $contactId)->pluck('id')->all() : [];
        $report = ['contact_id' => $contactId, 'dry_run' => $dryRun, 'leads' => count($leadIds), 'anonymized' => [], 'retained' => [], 'files_deleted' => 0];

        // ce rămâne din obligații legale
        foreach (self::FINANCIAL as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $byContact = Schema::hasColumn($table, 'contact_id');
            $byLead = $leadIds && Schema::hasColumn($table, 'lead_id');
            $n = ! $byContact && ! $byLead ? 0 : DB::table($table)->where(function ($q) use ($byContact, $byLead, $contactId, $leadIds): void {
                // un rând legat și de contact, și de cerere se numără o singură dată
                if ($byContact) {
                    $q->orWhere('contact_id', $contactId);
                }
                if ($byLead) {
                    $q->orWhereIn('lead_id', $leadIds);
                }
            })->count();
            if ($n > 0) {
                $report['retained'][$table] = $n;
            }
        }
        $hasFinancial = $report['retained'] !== [];

        if ($dryRun) {
            return $report;
        }

        DB::transaction(function () use ($contactId, $leadIds, $hasFinancial, &$report): void {
            $update = [
                'name' => self::MARK.' #'.$contactId,
                'email' => null, 'email_normalized' => null, 'phone' => null, 'phone_normalized' => null,
                'preferred_channel' => null, 'locality' => null,
                'marketing_consent_revoked_at' => now(), 'anonymized_at' => now(), 'updated_at' => now(),
            ];
            if (! $hasFinancial) {
                // fără documente financiare: nu mai avem temei să păstrăm datele de facturare
                $update += ['company_name' => null, 'company_tax_id' => null, 'company_reg_no' => null, 'billing_address' => null];
            }
            DB::table('contacts')->where('id', $contactId)->update($this->onlyExisting('contacts', $update));
            $report['anonymized']['contacts'] = 1;

            foreach ($leadIds as $leadId) {
                $this->anonymizeLead((int) $leadId, $report);
            }
        });

        Audit::log('privacy.erased', null, null, ['contact_id' => $contactId, 'leads' => count($leadIds), 'retained' => $report['retained']]);

        return $report;
    }

    /** Anonimizează o cerere și datele libere atașate; documentele ne-financiare se șterg de pe disc. */
    public function anonymizeLead(int $leadId, array &$report = []): void
    {
        DB::table('leads')->where('id', $leadId)->update($this->onlyExisting('leads', [
            'name' => self::MARK, 'phone' => null, 'email' => null, 'location' => null, 'message' => null, 'access_notes' => null,
            'page_url' => null, 'utm' => null, 'consents' => null, 'preferred_channel' => null, 'updated_at' => now(),
        ]));
        $report['anonymized']['leads'] = ($report['anonymized']['leads'] ?? 0) + 1;

        if (Schema::hasTable('lead_notes')) {
            $n = DB::table('lead_notes')->where('lead_id', $leadId)->update(['note' => self::MARK]);
            $report['anonymized']['lead_notes'] = ($report['anonymized']['lead_notes'] ?? 0) + $n;
        }
        if (Schema::hasTable('activities')) {
            $n = DB::table('activities')->where('lead_id', $leadId)->update($this->onlyExisting('activities', ['description' => self::MARK, 'meta' => null]));
            $report['anonymized']['activities'] = ($report['anonymized']['activities'] ?? 0) + $n;
        }
        if (Schema::hasTable('lead_documents')) {
            // contractele și ofertele semnate rămân (document financiar/juridic); restul atașamentelor se șterg
            $docs = DB::table('lead_documents')->where('lead_id', $leadId)->whereNotIn('kind', ['contract', 'signed_contract', 'offer_pdf'])->get();
            foreach ($docs as $doc) {
                try {
                    Storage::disk($doc->disk ?: 'local')->delete($doc->path);
                } catch (\Throwable) {
                }
                DB::table('lead_documents')->where('id', $doc->id)->delete();
                $report['files_deleted'] = ($report['files_deleted'] ?? 0) + 1;
            }
        }
        if (Schema::hasTable('outbox_messages') && Schema::hasColumn('outbox_messages', 'lead_id')) {
            $cols = array_intersect(['to', 'to_email', 'to_name', 'payload', 'data'], Schema::getColumnListing('outbox_messages'));
            // mesajele deja trimise nu mai au nevoie de conținut; păstrăm doar faptul că au existat
            if ($cols && Schema::hasColumn('outbox_messages', 'status')) {
                DB::table('outbox_messages')->where('lead_id', $leadId)->whereIn('status', ['sent', 'dead'])
                    ->update(array_fill_keys(array_intersect($cols, ['payload', 'data']), null) ?: ['updated_at' => now()]);
            }
        }
    }

    // --- retenție --------------------------------------------------------------------------------------------------

    /** @return array<string, int> setările de retenție efective */
    public function policy(): array
    {
        $out = [];
        foreach ((array) config('ops.privacy.defaults', []) as $key => $default) {
            $out[$key] = (int) setting($key, $default);
        }

        return $out;
    }

    /**
     * Aplică politicile de retenție. $dryRun = doar numără.
     *
     * @return array<string, int>
     */
    public function applyRetention(bool $dryRun = true): array
    {
        $p = $this->policy();
        $r = ['spam_deleted' => 0, 'lost_anonymized' => 0, 'inactive_anonymized' => 0, 'payment_proofs_deleted' => 0, 'audit_pruned' => 0, 'exports_deleted' => 0];

        if (Schema::hasTable('leads')) {
            // 1) carantină spam → ștergere definitivă după N zile
            if ($p['privacy.retention.spam_days'] > 0) {
                $q = DB::table('leads')->whereNotNull('quarantine')->where('created_at', '<', Carbon::now()->subDays($p['privacy.retention.spam_days']));
                $r['spam_deleted'] = (clone $q)->count();
                if (! $dryRun) {
                    $contactIds = (clone $q)->whereNotNull('contact_id')->pluck('contact_id')->unique()->all();
                    $q->delete();
                    foreach ($contactIds as $cid) { // contact rămas fără nicio cerere și fără documente financiare
                        if (! DB::table('leads')->where('contact_id', $cid)->exists() && ! $this->hasFinancialRecords((int) $cid)) {
                            DB::table('contacts')->where('id', $cid)->delete();
                        }
                    }
                }
            }
            // 2) cereri pierdute / inactive → anonimizare după N luni (niciodată cele câștigate)
            foreach ([['lost_anonymized', 'privacy.retention.lost_leads_months', ['lost']], ['inactive_anonymized', 'privacy.retention.inactive_leads_months', null]] as [$key, $setting, $statuses]) {
                if ($p[$setting] <= 0) {
                    continue;
                }
                $q = DB::table('leads')->where('name', '!=', self::MARK)->whereNull('quarantine')
                    ->where('updated_at', '<', Carbon::now()->subMonths($p[$setting]));
                $statuses ? $q->whereIn('status', $statuses) : $q->whereNotIn('status', ['won', 'lost']);
                $ids = $q->pluck('id')->all();
                $ids = array_values(array_filter($ids, fn ($id) => ! $this->leadHasFinancialRecords((int) $id)));
                $r[$key] = count($ids);
                if (! $dryRun) {
                    foreach ($ids as $id) {
                        $this->anonymizeLead((int) $id);
                    }
                }
            }
        }

        // 3) dovezi de plată: fișierul se șterge după termenul configurat (rândul rămâne ca evidență)
        if ($p['privacy.retention.payment_proofs_months'] > 0 && Schema::hasTable('payment_proofs') && Schema::hasColumn('payment_proofs', 'path')) {
            $q = DB::table('payment_proofs')->whereNotNull('path')->where('path', '!=', '')->where('created_at', '<', Carbon::now()->subMonths($p['privacy.retention.payment_proofs_months']));
            $r['payment_proofs_deleted'] = (clone $q)->count();
            if (! $dryRun) {
                foreach ($q->get() as $proof) {
                    try {
                        Storage::disk($proof->disk ?? 'local')->delete($proof->path);
                    } catch (\Throwable) {
                    }
                }
            }
        }

        // 4) jurnal de audit + exporturi vechi
        if ($p['privacy.retention.audit_months'] > 0 && Schema::hasTable('audit_logs')) {
            $q = DB::table('audit_logs')->where('created_at', '<', Carbon::now()->subMonths($p['privacy.retention.audit_months']));
            $r['audit_pruned'] = (clone $q)->count();
            $dryRun || $q->delete();
        }
        foreach (glob(storage_path('app/private/privacy-exports/*.zip')) ?: [] as $file) {
            if (filemtime($file) < time() - 7 * 86400) {
                $r['exports_deleted']++;
                $dryRun || @unlink($file);
            }
        }

        if (! $dryRun) {
            Audit::log('privacy.retention_applied', null, null, $r);
        }

        return $r;
    }

    private function hasFinancialRecords(int $contactId): bool
    {
        foreach (self::FINANCIAL as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'contact_id') && DB::table($table)->where('contact_id', $contactId)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function leadHasFinancialRecords(int $leadId): bool
    {
        foreach (self::FINANCIAL as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'lead_id') && DB::table($table)->where('lead_id', $leadId)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function onlyExisting(string $table, array $values): array
    {
        return array_intersect_key($values, array_flip(Schema::getColumnListing($table)));
    }

    private function withoutInternals(array $row): array
    {
        unset($row['idempotency_key'], $row['token'], $row['access_token'], $row['token_hash']);

        return $row;
    }
}
