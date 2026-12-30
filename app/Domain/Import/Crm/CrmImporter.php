<?php

namespace App\Domain\Import\Crm;

use App\Domain\Import\Support\ImportJournal;
use App\Domain\Offers\OfferLockedException;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadNote;
use App\Models\LegacyIdMap;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\OfferSection;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Support\Reference;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Import idempotent din CRM-ul vechi v0.3.1.
 *  - legacy_id_maps(system=crm_v031): source_hash = rândul vechi, local_hash = ce a scris importul;
 *  - rând neschimbat → sărit; schimbat în sursă + neatins local → actualizat; atins local → CONFLICT (nu se suprascrie);
 *  - sumele istorice se păstrează ca unități minore, fără recalculare; datele Europe/Bucharest → UTC;
 *  - parolele, tokenurile publice și setările secrete NU se copiază.
 */
class CrmImporter
{
    private string $system;

    private string $tz;

    /** @var array<string,array<int|string,int>> tabel vechi => id vechi => id nou */
    private array $ids = [];

    /** @var array<string,mixed> */
    public array $report = [];

    public function __construct(private ImportJournal $journal)
    {
        $this->system = (string) config('import.crm.system', 'crm_v031');
        $this->tz = (string) config('import.crm.timezone', 'Europe/Bucharest');
    }

    /** @return array<string,mixed> raportul de reconciliere */
    public function run(CrmSource $source, ?string $storageDir = null, bool $copyFiles = true): array
    {
        $this->report = ['source' => $source->describe(), 'tables' => [], 'orphans' => [], 'conflicts' => [], 'secrets_to_rotate' => [], 'notes' => [], 'files' => ['copied' => 0, 'already_present' => 0, 'missing' => [], 'hash_mismatch' => []]];
        $this->ids = [];

        $this->users($source->rows('users'));
        $this->leads($source->rows('leads'));
        $this->simple('notes', $source->rows('notes'), LeadNote::class, fn ($r) => ($lead = $this->need('leads', $r['lead_id'], 'notes', $r)) === null ? null : [
            'lead_id' => $lead, 'user_id' => $this->ref('users', $r['user_id'] ?? null), 'note' => (string) $r['note'],
            'created_at' => $this->utc($r['created_at']), 'updated_at' => $this->utc($r['created_at']),
        ]);
        $this->simple('tasks', $source->rows('tasks'), Task::class, function ($r) {
            $lead = null;
            if (($r['lead_id'] ?? null) !== null && ($lead = $this->need('leads', $r['lead_id'], 'tasks', $r)) === null) {
                return null;
            }

            return ['lead_id' => $lead, 'user_id' => $this->ref('users', $r['user_id'] ?? null), 'title' => mb_substr((string) $r['title'], 0, 190), 'type' => 'todo',
                'due_at' => $this->utc($r['due_at'] ?? null), 'status' => $r['status'] === 'done' ? 'done' : 'open',
                'created_at' => $this->utc($r['created_at']), 'updated_at' => $this->utc($r['created_at'])];
        });
        $this->offers($source);
        $this->simple('activities', $source->rows('activities'), Activity::class, function ($r) {
            $lead = null;
            if (($r['lead_id'] ?? null) !== null && ($lead = $this->need('leads', $r['lead_id'], 'activities', $r)) === null) {
                return null;
            }

            return ['lead_id' => $lead, 'user_id' => $this->ref('users', $r['user_id'] ?? null), 'type' => mb_substr((string) $r['type'], 0, 60), 'description' => (string) $r['description'],
                'meta' => ['legacy_source' => $this->system, 'legacy_id' => (int) $r['id']], 'created_at' => $this->utc($r['created_at'])];
        });
        $this->settings($source->rows('settings'));
        $this->simple('update_history', $source->rows('update_history'), AuditLog::class, fn ($r) => [
            'user_id' => $this->ref('users', $r['user_id'] ?? null), 'action' => 'legacy.update_history',
            'after' => ['legacy_source' => $this->system, 'legacy_id' => (int) $r['id'], 'from_version' => $r['from_version'] ?? null, 'to_version' => $r['to_version'], 'package_name' => $r['package_name'] ?? null,
                'status' => $r['status'] ?? null, 'details' => $r['details'] ?? null, 'backup_path' => isset($r['backup_path']) ? basename((string) $r['backup_path']) : null],
            'created_at' => $this->utc($r['created_at']),
        ]);
        $this->documents($source->rows('lead_documents'), $storageDir, $copyFiles);
        $this->bumpReferences();
        $this->reconcile($source);

        return $this->report;
    }

    // ------------------------------------------------------------------ tabele

    private function users(array $rows): void
    {
        $roleMap = config('import.crm.role_map');
        foreach ($rows as $r) {
            $role = $roleMap[$r['role']] ?? 'sales';
            if ($r['role'] === 'viewer') {
                $this->report['notes'][] = 'Utilizatorul #'.$r['id'].' avea rolul „viewer” (doar citire) → mapat la „sales”, fără drepturi extinse; de revizuit manual.';
            }
            $attrs = ['name' => (string) $r['name'], 'email' => mb_strtolower(trim((string) $r['email'])), 'role' => $role, 'is_active' => (int) $r['active'] === 1 ? 1 : 0,
                'legacy_source' => $this->system, 'legacy_id' => (int) $r['id'], 'created_at' => $this->utc($r['created_at']), 'updated_at' => $this->utc($r['updated_at'] ?? null) ?? $this->utc($r['created_at'])];
            $existing = null;
            if (! $this->map('users', $r['id'])) {
                $existing = User::where('email', $attrs['email'])->first();
            }
            if ($existing) {
                // cont deja existent local cu același e-mail: îl legăm, nu îl modificăm
                $this->saveMap('users', $r['id'], $existing, $this->hash($r), null);
                $this->ids['users'][(int) $r['id']] = $existing->id;
                $this->stat('users', 'linked_existing');
                $this->report['notes'][] = 'Utilizatorul vechi #'.$r['id'].' a fost legat de contul local existent #'.$existing->id.' (același e-mail), fără modificări.';

                continue;
            }
            // parola veche NU se reutilizează: parolă aleatoare + resetare obligatorie
            $this->upsert('users', $r, User::class, $attrs, ['password' => Hash::make(Str::random(48)), 'must_reset_password' => true, 'locale' => 'ro']);
        }
        if ($rows) {
            $this->report['notes'][] = 'Parolele din CRM-ul vechi nu au fost copiate: toți utilizatorii importați au must_reset_password = true.';
        }
    }

    private function leads(array $rows): void
    {
        $valid = array_map(fn ($c) => $c->value, LeadStatus::cases());
        foreach ($rows as $r) {
            $status = in_array($r['status'], $valid, true) ? $r['status'] : 'new';
            if ($status !== $r['status']) {
                $this->report['notes'][] = 'Lead #'.$r['id'].': status necunoscut „'.$r['status'].'” → „new”.';
            }
            $utm = array_filter(['source' => $r['utm_source'] ?? null, 'medium' => $r['utm_medium'] ?? null, 'campaign' => $r['utm_campaign'] ?? null], fn ($v) => $v !== null && $v !== '');
            $reference = (string) $r['reference'];
            $map = $this->map('leads', $r['id']);
            if (! $map && Lead::withTrashed()->where('reference', $reference)->exists()) {
                $this->report['notes'][] = 'Lead #'.$r['id'].': referința „'.$reference.'” există deja local → importat ca „'.$reference.'-V031”.';
                $reference .= '-V031';
            } elseif ($map && $map->model) {
                $reference = $map->model->reference; // păstrăm referința atribuită la primul import
            }
            $attrs = [
                'reference' => $reference, 'source' => mb_substr((string) $r['source'], 0, 60), 'status' => $status,
                'name' => (string) $r['name'], 'phone' => $r['phone'] !== '' ? $r['phone'] : null, 'email' => ($r['email'] ?? '') !== '' ? $r['email'] : null,
                'location' => $r['location'] ?? null, 'sqm' => $r['sqm'] ?? null, 'project_stage' => isset($r['project_stage']) ? mb_substr((string) $r['project_stage'], 0, 40) : null,
                'message' => $r['message'] ?? null,
                'estimate_total_minor' => self::minor($r['estimate_total'] ?? null),
                'estimate_currency' => ($r['estimate_total'] ?? null) !== null ? strtoupper(substr((string) ($r['estimate_currency'] ?? 'EUR'), 0, 3)) : null,
                'utm' => $utm ?: null,
                'assigned_to' => $this->ref('users', $r['assigned_to'] ?? null),
                'legacy_source' => $this->system, 'legacy_id' => (int) $r['id'],
                'created_at' => $this->utc($r['created_at']), 'updated_at' => $this->utc($r['updated_at'] ?? null) ?? $this->utc($r['created_at']),
            ];
            if (isset($r['project_stage']) && mb_strlen((string) $r['project_stage']) > 40) {
                $this->report['notes'][] = 'Lead #'.$r['id'].': project_stage trunchiat la 40 de caractere (valoarea completă rămâne în dump).';
            }
            $lead = $this->upsert('leads', $r, Lead::class, $attrs, [], fn () => ['contact_id' => $this->contactFor($r)->id]);
        }
    }

    /** Contactul este separat de solicitare: deduplicare după e-mail, apoi telefon normalizat. */
    private function contactFor(array $r): Contact
    {
        $email = Contact::normalizeEmail($r['email'] ?? null);
        $phone = Contact::normalizePhone($r['phone'] ?? null);
        $contact = null;
        if ($email) {
            $contact = Contact::where('email_normalized', $email)->first();
        }
        if (! $contact && $phone) {
            $contact = Contact::where('phone_normalized', $phone)->when($email, fn ($q) => $q->whereNull('email_normalized'))->first();
        }
        if ($contact) {
            $this->stat('contacts', 'reused');

            return $contact;
        }
        $this->stat('contacts', 'created');

        return Contact::create(['type' => 'person', 'name' => (string) $r['name'], 'email' => ($r['email'] ?? '') !== '' ? $r['email'] : null, 'email_normalized' => $email,
            'phone' => ($r['phone'] ?? '') !== '' ? $r['phone'] : null, 'phone_normalized' => $phone, 'locality' => $r['location'] ?? null, 'locale' => 'ro',
            'created_at' => $this->utc($r['created_at']), 'updated_at' => $this->utc($r['created_at'])]);
    }

    private function offers(CrmSource $source): void
    {
        $meta = [];
        foreach ($source->rows('offer_meta') as $m) {
            $meta[(int) $m['offer_id']][$m['meta_key']] = $m['meta_value'];
        }
        $itemMeta = [];
        foreach ($source->rows('offer_item_meta') as $m) {
            $itemMeta[(int) $m['offer_item_id']] = $m;
        }
        $offers = $source->rows('offers');
        $offerIds = array_flip(array_map(fn ($o) => (int) $o['id'], $offers));
        foreach (array_keys($meta) as $oid) {
            if (! isset($offerIds[$oid])) {
                $this->orphan('offer_meta', 'offer_id='.$oid, 'ofertă inexistentă');
            }
        }
        $tokens = 0;
        $toLock = [];
        foreach ($offers as $r) {
            $lead = $this->need('leads', $r['lead_id'], 'offers', $r);
            if ($lead === null) {
                continue;
            }
            $m = $meta[(int) $r['id']] ?? [];
            if (! empty($m['public_token'])) {
                $tokens++;
            }
            unset($m['public_token']); // secret: nu se copiază; linkul public se reemite controlat din noul CRM
            $leadRef = Lead::withTrashed()->find($lead)?->reference ?? 'LEAD'.$r['lead_id'];
            $number = trim((string) ($m['offer_no'] ?? '')) !== '' ? mb_substr(trim((string) $m['offer_no']), 0, 40) : mb_substr('OF-'.$leadRef, 0, 40);
            $map = $this->map('offers', $r['id']);
            if ($map && $map->model) {
                $number = $map->model->number;
            } elseif (Offer::where('number', $number)->where('version_no', (int) $r['version_no'])->exists()) {
                $this->report['notes'][] = 'Oferta #'.$r['id'].': perechea număr/versiune „'.$number.' V'.$r['version_no'].'” există deja → număr „'.$number.'-L'.$r['id'].'”.';
                $number = mb_substr($number, 0, 30).'-L'.$r['id'];
            }
            $sentAt = $this->utc($m['sent_at'] ?? null);
            $created = $this->utc($r['created_at']);
            $updated = $this->utc($r['updated_at'] ?? null) ?? $created;
            $attrs = [
                'lead_id' => $lead, 'number' => $number, 'version_no' => (int) $r['version_no'], 'type' => 'offer', 'status' => $r['status'], 'title' => mb_substr((string) $r['title'], 0, 255),
                'currency' => strtoupper(substr((string) $r['currency'], 0, 3)), 'vat_mode' => 'excluded', 'vat_rate_bp' => (int) self::minor($r['vat_percent']),
                'subtotal_minor' => self::minor($r['subtotal']), 'discount_minor' => 0, 'vat_minor' => self::minor($r['vat_value']), 'total_minor' => self::minor($r['total']),
                'locale' => 'ro', 'notes' => $r['notes'] ?? null, 'valid_until' => self::date($r['valid_until'] ?? null),
                'meta' => ['legacy' => $m, 'legacy_source' => $this->system, 'legacy_public_token' => ! empty($meta[(int) $r['id']]['public_token']) ? 'neimportat — de reemis' : null],
                'sent_at' => $sentAt,
                'created_by' => $this->ref('users', $r['created_by'] ?? null), 'legacy_source' => $this->system, 'legacy_id' => (int) $r['id'],
                'created_at' => $created, 'updated_at' => $updated,
            ];
            $offer = $this->upsert('offers', $r + ['__meta' => $meta[(int) $r['id']] ?? []], Offer::class, $attrs, [], null, ['__meta.public_token']);
            if ($offer && $r['status'] !== 'draft') {
                $toLock[$offer->id] = $sentAt ?? $updated;
            }
        }
        if ($tokens) {
            $this->report['secrets_to_rotate'][] = "$tokens tokenuri publice de ofertă (offer_meta.public_token) — neimportate; linkurile vechi trebuie reemise din noul CRM.";
        }
        // versiuni: părintele este versiunea anterioară a aceluiași număr
        foreach (Offer::where('legacy_source', $this->system)->orderBy('number')->orderBy('version_no')->get()->groupBy('number') as $versions) {
            $prev = null;
            foreach ($versions as $o) {
                if ($prev && $o->parent_offer_id === null) {
                    Offer::whereKey($o->id)->update(['parent_offer_id' => $prev->id]);
                }
                $prev = $o;
            }
        }
        $this->simple('offer_items', $source->rows('offer_items'), OfferItem::class, function ($r) use ($itemMeta) {
            $offer = $this->need('offers', $r['offer_id'], 'offer_items', $r);
            if ($offer === null) {
                return null;
            }
            $im = $itemMeta[(int) $r['id']] ?? [];
            $optional = (int) ($im['is_optional'] ?? 0) === 1;

            return ['offer_id' => $offer, 'position' => (int) $r['position_no'], 'chapter' => ($im['category'] ?? '') !== '' ? $im['category'] : null, 'code' => ($im['item_code'] ?? '') !== '' ? $im['item_code'] : null,
                'description' => (string) $r['description'], 'unit' => $r['unit'] ?? null, 'qty' => $r['qty'], 'unit_price_minor' => self::minor($r['unit_price']), 'line_total_minor' => self::minor($r['line_total']),
                'is_optional' => $optional ? 1 : 0, 'is_selected' => 1, 'legacy_id' => (int) $r['id']];
        }, fn ($r) => $r + ['__meta' => $itemMeta[(int) $r['id']] ?? null]);
        $itemIds = array_flip(array_map(fn ($i) => (int) $i['id'], $source->rows('offer_items')));
        foreach (array_keys($itemMeta) as $iid) {
            if (! isset($itemIds[$iid])) {
                $this->orphan('offer_item_meta', 'offer_item_id='.$iid, 'poziție de ofertă inexistentă');
            }
        }
        $this->simple('offer_sections', $source->rows('offer_sections'), OfferSection::class, fn ($r) => ($offer = $this->need('offers', $r['offer_id'], 'offer_sections', $r)) === null ? null : [
            'offer_id' => $offer, 'position' => (int) $r['position_no'], 'title' => mb_substr((string) $r['title'], 0, 255), 'body' => $r['body'] ?? null, 'legacy_id' => (int) $r['id'],
        ]);
        // ofertele trimise devin imuabile abia după ce pozițiile și secțiunile istorice au fost scrise
        // (garda OfferImmutability rămâne activă: la reimport, o ofertă deja blocată nu mai este modificată)
        foreach ($toLock as $offerId => $lockedAt) {
            Offer::query()->toBase()->where('id', $offerId)->whereNull('locked_at')->update(['locked_at' => $lockedAt]);
        }
    }

    private function settings(array $rows): void
    {
        $secretPatterns = config('import.crm.secret_setting_patterns', []);
        $confidential = config('import.crm.confidential_setting_keys', []);
        foreach ($rows as $r) {
            $key = (string) $r['setting_key'];
            $isSecret = (bool) array_filter($secretPatterns, fn ($p) => str_contains(strtolower($key), $p));
            if ($isSecret) {
                // secret: nu se importă în clar — doar listat pentru rotație
                $this->report['secrets_to_rotate'][] = 'settings.'.$key.(($r['setting_value'] ?? '') !== '' ? ' (valoare prezentă în sursă, neimportată)' : ' (gol)');
                $this->stat('settings', 'secret_skipped');

                continue;
            }
            $this->upsert('settings', $r, Setting::class, [
                'key' => 'legacy.crm_v031.'.$key, 'value' => $r['setting_value'], 'group' => 'legacy',
                'is_secret' => in_array($key, $confidential, true) ? 1 : 0,
            ]);
        }
        Settings::flush();
    }

    private function documents(array $rows, ?string $storageDir, bool $copyFiles): void
    {
        $disk = Storage::disk('local');
        $dir = trim((string) config('import.crm.documents_dir', 'crm/legacy/documents'), '/');
        foreach ($rows as $r) {
            $lead = $this->need('leads', $r['lead_id'], 'lead_documents', $r);
            if ($lead === null) {
                continue;
            }
            $stored = basename(str_replace('\\', '/', (string) $r['stored_name']));
            $path = "$dir/$lead/$stored";
            $sourceFile = null;
            foreach ($storageDir ? [rtrim($storageDir, '/').'/documents/'.$stored, rtrim($storageDir, '/').'/'.$stored] : [] as $candidate) {
                if (is_file($candidate)) {
                    $sourceFile = $candidate;
                    break;
                }
            }
            $sha = $sourceFile ? hash_file('sha256', $sourceFile) : null;
            if ($sourceFile && $copyFiles) {
                if ($disk->exists($path)) {
                    hash('sha256', (string) $disk->get($path)) === $sha ? $this->report['files']['already_present']++ : $this->report['files']['hash_mismatch'][] = $path;
                } else {
                    $stream = fopen($sourceFile, 'r');
                    $disk->put($path, $stream);
                    is_resource($stream) && fclose($stream);
                    $this->report['files']['copied']++;
                }
                if ((int) $r['file_size'] > 0 && filesize($sourceFile) !== (int) $r['file_size']) {
                    $this->report['files']['hash_mismatch'][] = $path.' (dimensiune diferită de metadatele din DB)';
                }
            } elseif (! $sourceFile) {
                $this->report['files']['missing'][] = ['legacy_id' => (int) $r['id'], 'stored_name' => $stored, 'original_name' => $r['original_name']];
            }
            $existingSha = ($m = $this->map('lead_documents', $r['id'])) && $m->model ? $m->model->sha256 : null;
            $this->upsert('lead_documents', $r, LeadDocument::class, [
                'lead_id' => $lead, 'user_id' => $this->ref('users', $r['user_id'] ?? null), 'kind' => 'import', 'original_name' => mb_substr((string) $r['original_name'], 0, 255),
                'disk' => 'local', 'path' => $path, 'mime_type' => $r['mime_type'] ?? null, 'file_size' => (int) $r['file_size'], 'sha256' => $sha ?? $existingSha,
                'created_at' => $this->utc($r['created_at']), 'updated_at' => $this->utc($r['created_at']),
            ]);
        }
    }

    private function bumpReferences(): void
    {
        $max = [];
        foreach (Lead::withTrashed()->where('legacy_source', $this->system)->pluck('reference') as $ref) {
            if (preg_match('/^[A-Z]+-(\d{4})-(\d+)/', (string) $ref, $m)) {
                $max[(int) $m[1]] = max($max[(int) $m[1]] ?? 0, (int) $m[2]);
            }
        }
        foreach ($max as $year => $value) {
            Reference::bump('lead', $year, $value);
        }
        $this->report['lead_sequence'] = $max;
    }

    // ------------------------------------------------------------------ infrastructură idempotentă

    /** @param callable(array):?array $mapper  întoarce atributele sau null (orfan) */
    private function simple(string $table, array $rows, string $modelClass, callable $mapper, ?callable $hashRow = null): void
    {
        $this->report['tables'][$table] ??= ['source' => 0];
        foreach ($rows as $r) {
            $attrs = $mapper($r);
            if ($attrs === null) {
                $this->report['tables'][$table]['source']++;

                continue;
            }
            $this->upsert($table, $hashRow ? $hashRow($r) : $r, $modelClass, $attrs);
        }
    }

    /**
     * @param  array<string,mixed>  $row  rândul vechi (pentru source_hash)
     * @param  array<string,mixed>  $attrs  atributele comparate pentru editări locale
     * @param  array<string,mixed>  $createOnly  atribute scrise doar la creare (ex. parola aleatoare)
     * @param  string[]  $hashExclude  chei excluse din hash (secrete)
     */
    private function upsert(string $table, array $row, string $modelClass, array $attrs, array $createOnly = [], ?callable $createExtra = null, array $hashExclude = []): ?Model
    {
        $this->report['tables'][$table] ??= ['source' => 0];
        $this->report['tables'][$table]['source']++;
        $legacyId = $row['id'];
        $forHash = $row;
        foreach ($hashExclude as $path) {
            data_forget($forHash, $path);
        }
        $sourceHash = $this->hash($forHash);
        $map = $this->map($table, $legacyId);
        if (! $map) {
            $model = new $modelClass;
            $model->forceFill($attrs + $createOnly + ($createExtra ? $createExtra() : []));
            $model->timestamps = false;
            try {
                $model->save();
            } catch (OfferLockedException $e) {
                return $this->lockedConflict($table, $legacyId, $e);
            }
            $this->saveMap($table, $legacyId, $model, $sourceHash, $this->localHash($model, array_keys($attrs)));
            $this->ids[$table][(int) $legacyId] = $model->getKey();
            $this->stat($table, 'created');

            return $model;
        }
        $model = $map->model_type::query()->when(method_exists($map->model_type, 'bootSoftDeletes'), fn ($q) => $q->withTrashed())->find($map->model_id);
        if (! $model) {
            $this->stat($table, 'deleted_locally');
            $this->report['notes'][] = "$table #$legacyId: înregistrarea locală a fost ștearsă — nu se recreează.";

            return null;
        }
        $this->ids[$table][(int) $legacyId] = $model->getKey();
        if ($map->source_hash === $sourceHash) {
            $this->stat($table, 'unchanged');

            return $model;
        }
        if ($map->local_hash === null) {
            $this->stat($table, 'linked_existing');

            return $model;
        }
        if ($this->localHash($model, array_keys($attrs)) !== $map->local_hash) {
            // editat local după import: nu suprascriem
            $this->stat($table, 'conflict_local_edit');
            $this->report['conflicts'][] = ['table' => $table, 'legacy_id' => (int) $legacyId, 'model' => class_basename($model).'#'.$model->getKey(), 'reason' => 'Sursa s-a schimbat, dar înregistrarea a fost editată local — păstrată versiunea locală.'];
            $this->journal->log('warning', 'conflict', "$this->system:$table:$legacyId", 'Editare locală păstrată.');

            return $model;
        }
        $model->forceFill($attrs);
        $model->timestamps = false;
        try {
            $model->save();
        } catch (OfferLockedException $e) {
            return $this->lockedConflict($table, $legacyId, $e);
        }
        $map->update(['source_hash' => $sourceHash, 'local_hash' => $this->localHash($model, array_keys($attrs))]);
        $this->stat($table, 'updated');

        return $model;
    }

    private function lockedConflict(string $table, int|string $legacyId, OfferLockedException $e): null
    {
        $this->stat($table, 'conflict_locked_offer');
        $this->report['conflicts'][] = ['table' => $table, 'legacy_id' => (int) $legacyId, 'model' => '—', 'reason' => 'Oferta este deja trimisă/blocată în noul CRM — nu se modifică din import: '.$e->getMessage()];

        return null;
    }

    private function localHash(Model $model, array $keys): string
    {
        $raw = $model->newQuery()->when(method_exists($model, 'bootSoftDeletes'), fn ($q) => $q->withTrashed())->toBase()->where($model->getKeyName(), $model->getKey())->first();
        $data = [];
        sort($keys);
        foreach ($keys as $k) {
            $v = ((array) $raw)[$k] ?? null;
            // normalizare independentă de motorul DB (numere zecimale, boolean)
            $data[$k] = $v === null ? null : (is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') : (string) $v);
        }

        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    private function hash(array $row): string
    {
        ksort($row);

        return hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function map(string $table, int|string $legacyId): ?LegacyIdMap
    {
        return LegacyIdMap::where(['system' => $this->system, 'legacy_table' => $table, 'legacy_id' => (string) $legacyId])->first();
    }

    private function saveMap(string $table, int|string $legacyId, Model $model, string $sourceHash, ?string $localHash): void
    {
        LegacyIdMap::updateOrCreate(['system' => $this->system, 'legacy_table' => $table, 'legacy_id' => (string) $legacyId],
            ['model_type' => $model->getMorphClass(), 'model_id' => $model->getKey(), 'source_hash' => $sourceHash, 'local_hash' => $localHash]);
    }

    /** ID-ul nou al unei referințe opționale (null dacă lipsește sau e orfană). */
    private function ref(string $table, mixed $legacyId): ?int
    {
        if ($legacyId === null || $legacyId === '') {
            return null;
        }
        $id = $this->ids[$table][(int) $legacyId] ?? $this->map($table, (int) $legacyId)?->model_id;

        return $id ? (int) $id : null;
    }

    /** ID-ul nou al unei referințe obligatorii; dacă lipsește → orfan raportat, rândul nu se importă. */
    private function need(string $table, mixed $legacyId, string $childTable, array $row): ?int
    {
        $id = $this->ref($table, $legacyId);
        if ($id === null) {
            $this->orphan($childTable, 'id='.($row['id'] ?? '?'), "$table #".($legacyId ?? 'NULL').' inexistent');
        }

        return $id;
    }

    private function orphan(string $table, string $what, string $why): void
    {
        $this->report['orphans'][] = ['table' => $table, 'row' => $what, 'reason' => $why];
        $this->stat($table, 'orphan');
        $this->journal->log('warning', 'orphan', "$this->system:$table:$what", $why);
    }

    private function stat(string $table, string $what): void
    {
        $this->report['tables'][$table][$what] = ($this->report['tables'][$table][$what] ?? 0) + 1;
        $this->journal->count("$table.$what");
    }

    private function utc(mixed $value): ?string
    {
        if ($value === null || $value === '' || str_starts_with((string) $value, '0000-00-00')) {
            return null;
        }
        try {
            return Carbon::parse((string) $value, $this->tz)->utc()->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function date(mixed $value): ?string
    {
        return ($value === null || $value === '' || str_starts_with((string) $value, '0000')) ? null : substr((string) $value, 0, 10);
    }

    /** "1234.50" → 123450, fără virgulă mobilă. */
    public static function minor(mixed $decimal): ?int
    {
        if ($decimal === null || $decimal === '') {
            return null;
        }
        $s = trim((string) $decimal);
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '+-');
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
        $frac = substr(str_pad($frac, 2, '0'), 0, 2);
        $value = (int) $int * 100 + (int) $frac;

        return $neg ? -$value : $value;
    }

    // ------------------------------------------------------------------ reconciliere

    private function reconcile(CrmSource $source): void
    {
        $rec = [];
        // număr pe status
        $valid = array_map(fn ($c) => $c->value, LeadStatus::cases());
        $rawStatus = array_count_values(array_column($source->rows('leads'), 'status'));
        $rec['unknown_lead_statuses'] = array_diff_key($rawStatus, array_flip($valid));
        $srcStatus = [];
        foreach ($rawStatus as $status => $n) { // statusurile necunoscute sunt importate ca „new” (vezi observațiile)
            $key = in_array($status, $valid, true) ? $status : 'new';
            $srcStatus[$key] = ($srcStatus[$key] ?? 0) + $n;
        }
        $dbStatus = Lead::withTrashed()->where('legacy_source', $this->system)->get()->groupBy(fn ($l) => $l->status->value)->map->count()->all();
        ksort($srcStatus);
        ksort($dbStatus);
        $rec['leads_by_status'] = ['source' => $srcStatus, 'imported' => $dbStatus];
        // totaluri estimate pe monedă
        $srcEst = [];
        foreach ($source->rows('leads') as $l) {
            if (($l['estimate_total'] ?? null) !== null) {
                $c = strtoupper(substr((string) ($l['estimate_currency'] ?? 'EUR'), 0, 3));
                $srcEst[$c] = ($srcEst[$c] ?? 0) + self::minor($l['estimate_total']);
            }
        }
        $dbEst = Lead::withTrashed()->where('legacy_source', $this->system)->whereNotNull('estimate_total_minor')->get()->groupBy('estimate_currency')->map(fn ($g) => (int) $g->sum('estimate_total_minor'))->all();
        ksort($srcEst);
        ksort($dbEst);
        $rec['lead_estimates_minor_by_currency'] = ['source' => $srcEst, 'imported' => $dbEst];
        // oferte: totaluri pe monedă și versiune (doar ofertele cu lead existent)
        $leadIds = array_flip(array_map(fn ($l) => (int) $l['id'], $source->rows('leads')));
        $srcOffers = [];
        $srcOfferStatus = [];
        foreach ($source->rows('offers') as $o) {
            if (! isset($leadIds[(int) $o['lead_id']])) {
                continue;
            }
            $k = strtoupper(substr((string) $o['currency'], 0, 3)).' V'.(int) $o['version_no'];
            $srcOffers[$k]['count'] = ($srcOffers[$k]['count'] ?? 0) + 1;
            $srcOffers[$k]['total_minor'] = ($srcOffers[$k]['total_minor'] ?? 0) + self::minor($o['total']);
            $srcOfferStatus[$o['status']] = ($srcOfferStatus[$o['status']] ?? 0) + 1;
        }
        $dbOffers = [];
        $dbOfferStatus = [];
        foreach (Offer::where('legacy_source', $this->system)->get() as $o) {
            $k = $o->currency.' V'.$o->version_no;
            $dbOffers[$k]['count'] = ($dbOffers[$k]['count'] ?? 0) + 1;
            $dbOffers[$k]['total_minor'] = ($dbOffers[$k]['total_minor'] ?? 0) + $o->total_minor;
            $dbOfferStatus[$o->status] = ($dbOfferStatus[$o->status] ?? 0) + 1;
        }
        ksort($srcOffers);
        ksort($dbOffers);
        ksort($srcOfferStatus);
        ksort($dbOfferStatus);
        $rec['offers_by_currency_version'] = ['source' => $srcOffers, 'imported' => $dbOffers];
        $rec['offers_by_status'] = ['source' => $srcOfferStatus, 'imported' => $dbOfferStatus];
        // număr pe tabel: sursă vs. mapări (offer_meta și offer_item_meta sunt contopite în offers / offer_items)
        foreach (['users', 'leads', 'notes', 'tasks', 'offers', 'offer_items', 'offer_sections', 'activities', 'settings', 'update_history', 'lead_documents'] as $table) {
            $stats = $this->report['tables'][$table] ?? [];
            $this->report['tables'][$table]['source'] = count($source->rows($table));
            $rec['counts'][$table] = ['source' => count($source->rows($table)), 'mapped' => LegacyIdMap::where(['system' => $this->system, 'legacy_table' => $table])->count(), 'orphans' => $stats['orphan'] ?? 0, 'secret_skipped' => $stats['secret_skipped'] ?? 0, 'locked' => $stats['conflict_locked_offer'] ?? 0];
        }
        foreach (['offer_meta', 'offer_item_meta'] as $table) {
            $this->report['tables'][$table]['source'] = count($source->rows($table));
            $this->report['tables'][$table]['merged'] = count($source->rows($table)) - ($this->report['tables'][$table]['orphan'] ?? 0);
        }
        $rec['documents'] = ['rows' => count($source->rows('lead_documents')), 'files_copied' => $this->report['files']['copied'], 'files_already_present' => $this->report['files']['already_present'], 'files_missing' => count($this->report['files']['missing'])];
        $conflicts = count($this->report['conflicts']);
        $rec['matches'] = [
            'leads_by_status' => $srcStatus == $dbStatus || $conflicts > 0 && array_sum($srcStatus) === array_sum($dbStatus),
            'lead_estimates' => $srcEst == $dbEst,
            'offers_totals' => $srcOffers == $dbOffers,
            'offers_by_status' => $srcOfferStatus == $dbOfferStatus,
            'counts' => ! array_filter($rec['counts'], fn ($c) => $c['source'] !== $c['mapped'] + $c['orphans'] + $c['secret_skipped'] + $c['locked']),
        ];
        if ($conflicts > 0) {
            $rec['note'] = 'Există conflicte (editări locale păstrate): totalurile pot diferi intenționat de sursă pentru acele înregistrări.';
        }
        $this->report['reconciliation'] = $rec;
    }

    public static function markdown(array $report): string
    {
        $md = ['# Reconciliere import CRM v0.3.1', '', '_Sursă: '.$report['source'].' · generat '.now()->toDateTimeString().' UTC_', '', '## Număr pe tabel', '', '| Tabel | Sursă | Create | Actualizate | Neschimbate | Conflicte | Orfani | Secrete sărite | Legate |', '|---|---|---|---|---|---|---|---|---|'];
        foreach ($report['tables'] as $t => $s) {
            $md[] = "| $t | ".($s['source'] ?? 0).' | '.($s['created'] ?? 0).' | '.($s['updated'] ?? 0).' | '.($s['unchanged'] ?? 0).' | '.(($s['conflict_local_edit'] ?? 0) + ($s['conflict_locked_offer'] ?? 0)).' | '.($s['orphan'] ?? 0).' | '.($s['secret_skipped'] ?? 0).' | '.(($s['linked_existing'] ?? 0) + ($s['reused'] ?? 0)).' |';
        }
        $r = $report['reconciliation'];
        $md[] = '';
        $md[] = '## Verificări';
        foreach ($r['matches'] as $k => $ok) {
            $md[] = '- '.$k.': '.($ok ? 'OK (sursă = import)' : '**DIFERĂ**');
        }
        if (isset($r['note'])) {
            $md[] = '- Notă: '.$r['note'];
        }
        $md[] = '';
        $md[] = '## Lead-uri pe status';
        $md[] = '```json';
        $md[] = json_encode($r['leads_by_status'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $md[] = '```';
        $md[] = '## Totaluri (unități minore) pe monedă / versiune';
        $md[] = '```json';
        $md[] = json_encode(['lead_estimates' => $r['lead_estimates_minor_by_currency'], 'offers' => $r['offers_by_currency_version'], 'offers_by_status' => $r['offers_by_status']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $md[] = '```';
        $md[] = '## Fișiere';
        $md[] = '- Rânduri lead_documents: '.$r['documents']['rows'].' · copiate: '.$r['documents']['files_copied'].' · deja prezente: '.$r['documents']['files_already_present'].' · lipsă: '.$r['documents']['files_missing'];
        foreach ($report['files']['missing'] as $f) {
            $md[] = '  - LIPSĂ: '.$f['stored_name'].' („'.$f['original_name'].'”, document #'.$f['legacy_id'].')';
        }
        foreach ($report['files']['hash_mismatch'] as $f) {
            $md[] = '  - NEPOTRIVIRE: '.$f;
        }
        $md[] = '';
        $md[] = '## Orfani ('.count($report['orphans']).')';
        foreach ($report['orphans'] as $o) {
            $md[] = '- '.$o['table'].' '.$o['row'].' — '.$o['reason'];
        }
        $md[] = '';
        $md[] = '## Conflicte — editări locale păstrate ('.count($report['conflicts']).')';
        foreach ($report['conflicts'] as $c) {
            $md[] = '- '.$c['table'].' #'.$c['legacy_id'].' → '.$c['model'].': '.$c['reason'];
        }
        $md[] = '';
        $md[] = '## Secrete de rotit / reemis (neimportate)';
        foreach ($report['secrets_to_rotate'] as $s) {
            $md[] = '- '.$s;
        }
        $md[] = '';
        $md[] = '## Observații';
        foreach (array_unique($report['notes']) as $n) {
            $md[] = '- '.$n;
        }
        $md[] = '';
        $md[] = 'Contor referințe lead după import: '.json_encode($report['lead_sequence'] ?? []);

        return implode("\n", $md)."\n";
    }
}
