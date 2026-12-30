<?php

namespace App\Domain\Crm;

use App\Domain\Outbox\Outbox;
use App\Enums\LeadStatus;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadNote;
use App\Models\Task;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every manual change on a request goes through here so the timeline (activities) is complete:
 * status moves (list, Kanban, lead card), assignment, priority correction, notes, tasks, files, spam review.
 */
class LeadPipeline
{
    public const PRIORITIES = ['priority' => 'Prioritar', 'normal' => 'Normal', 'explore' => 'Explorare'];

    public const LOST_REASONS = [
        'Buget insuficient', 'A ales alt furnizor', 'Proiect amânat', 'Nu mai răspunde', 'În afara ariei / a ofertei PODREG', 'Cerere duplicat', 'Alt motiv',
    ];

    public const DOCUMENT_KINDS = [
        'attachment' => 'Atașament', 'plan' => 'Plan / schiță', 'contract' => 'Contract', 'signed_contract' => 'Contract semnat', 'offer_pdf' => 'PDF ofertă', 'import' => 'Import',
    ];

    public const TASK_TYPES = ['todo' => 'De făcut', 'call' => 'Apel', 'follow_up' => 'Revenire', 'verify_payment' => 'Verificare plată'];

    public function __construct(private Outbox $outbox) {}

    public function changeStatus(Lead $lead, LeadStatus|string $to, ?string $lostReason = null, ?int $userId = null): Lead
    {
        $to = $to instanceof LeadStatus ? $to : LeadStatus::from($to);
        $from = $lead->status;
        if ($from === $to) {
            return $lead;
        }
        $lostReason = trim((string) $lostReason);
        if ($to === LeadStatus::Lost && $lostReason === '') {
            throw ValidationException::withMessages(['lost_reason' => 'Motivul pierderii este obligatoriu.']);
        }

        return DB::transaction(function () use ($lead, $from, $to, $lostReason, $userId) {
            $lead->status = $to;
            $lead->lost_reason = $to === LeadStatus::Lost ? mb_substr($lostReason, 0, 120) : null;
            if (! $lead->first_response_at && ! in_array($to, [LeadStatus::New, LeadStatus::ToContact, LeadStatus::Lost], true)) {
                $lead->first_response_at = now();
            }
            $lead->save();
            $lead->log('status', "Status: {$from->label()} → {$to->label()}".($to === LeadStatus::Lost ? " (motiv: {$lead->lost_reason})" : '').'.',
                ['from' => $from->value, 'to' => $to->value] + ($to === LeadStatus::Lost ? ['lost_reason' => $lead->lost_reason] : []), $userId);

            return $lead;
        });
    }

    public function assign(Lead $lead, ?int $assigneeId, ?int $userId = null): Lead
    {
        if ((int) $lead->assigned_to === (int) $assigneeId) {
            return $lead;
        }
        $name = $assigneeId ? (User::find($assigneeId)?->name ?? '#'.$assigneeId) : null;
        $lead->forceFill(['assigned_to' => $assigneeId])->save();
        $lead->log('assigned', $name ? "Responsabil: {$name}." : 'Cererea a rămas fără responsabil.', ['assigned_to' => $assigneeId], $userId);

        return $lead;
    }

    /** Manual priority correction (the computed score stays visible). Audited. */
    public function overridePriority(Lead $lead, ?string $priority, ?string $why = null, ?int $userId = null): Lead
    {
        if ($priority !== null && ! isset(self::PRIORITIES[$priority])) {
            throw ValidationException::withMessages(['priority_override' => 'Prioritate necunoscută.']);
        }
        $before = $lead->priority_override;
        if ($before === $priority) {
            return $lead;
        }
        $lead->forceFill(['priority_override' => $priority])->save();
        $label = fn (?string $p) => $p ? self::PRIORITIES[$p] : 'calculată automat ('.(self::PRIORITIES[$lead->priority] ?? $lead->priority).')';
        $lead->log('priority', 'Prioritate corectată manual: '.$label($before).' → '.$label($priority).($why ? ". Motiv: {$why}" : '.'), ['from' => $before, 'to' => $priority], $userId);
        AuditLog::create([
            'user_id' => $userId ?? auth()->id(), 'action' => 'lead.priority_override', 'subject_type' => $lead->getMorphClass(), 'subject_id' => $lead->id,
            'before' => ['priority_override' => $before, 'score' => $lead->score], 'after' => ['priority_override' => $priority, 'why' => $why],
            'ip' => request()?->ip(), 'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255) ?: null, 'created_at' => now(),
        ]);

        return $lead;
    }

    public function setNextAction(Lead $lead, ?string $action, mixed $at = null, ?int $userId = null): Lead
    {
        $lead->forceFill(['next_action' => $action ? mb_substr($action, 0, 255) : null, 'next_action_at' => $action ? $at : null])->save();
        $lead->log('next_action', $action ? "Următoarea acțiune: {$action}".($lead->next_action_at ? ' ('.$lead->next_action_at->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i').')' : '').'.' : 'Următoarea acțiune a fost ștearsă.', [], $userId);

        return $lead;
    }

    public function addNote(Lead $lead, string $note, ?int $userId = null): LeadNote
    {
        $n = $lead->notes()->create(['note' => trim($note), 'user_id' => $userId ?? auth()->id()]);
        $lead->log('note', 'Notă adăugată.', ['note_id' => $n->id], $userId);

        return $n;
    }

    public function addTask(Lead $lead, string $title, string $type = 'todo', mixed $dueAt = null, ?int $assigneeId = null, ?int $userId = null): Task
    {
        $t = $lead->tasks()->create([
            'title' => mb_substr(trim($title), 0, 190), 'type' => isset(self::TASK_TYPES[$type]) ? $type : 'todo',
            'due_at' => $dueAt, 'user_id' => $assigneeId ?? $lead->assigned_to ?? $userId ?? auth()->id(), 'status' => 'open',
        ]);
        $lead->log('task', "Sarcină nouă: {$t->title}.", ['task_id' => $t->id], $userId);

        return $t;
    }

    public function completeTask(Task $task, ?int $userId = null): Task
    {
        if ($task->status !== 'done') {
            $task->forceFill(['status' => 'done', 'done_at' => now()])->save();
            $task->lead?->log('task', "Sarcină finalizată: {$task->title}.", ['task_id' => $task->id], $userId);
        }

        return $task;
    }

    /** Stores an uploaded file on the PRIVATE disk; it is only ever served through an authenticated controller. */
    public function attachDocument(Lead $lead, UploadedFile $file, string $kind = 'attachment', ?int $userId = null): LeadDocument
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx', 'csv', 'dwg', 'dxf', 'zip', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => 'Tip de fișier neacceptat.']);
        }
        $path = $file->storeAs('leads/'.$lead->id, bin2hex(random_bytes(8)).'.'.$ext, 'local');
        $doc = LeadDocument::create([
            'lead_id' => $lead->id, 'user_id' => $userId ?? auth()->id(), 'kind' => isset(self::DOCUMENT_KINDS[$kind]) ? $kind : 'attachment',
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'disk' => 'local', 'path' => $path,
            'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize() ?: 0, 'sha256' => hash_file('sha256', $file->getRealPath()),
        ]);
        $lead->log('document', "Fișier adăugat: {$doc->original_name}.", ['document_id' => $doc->id], $userId);

        return $doc;
    }

    /** "Nu e spam": release from quarantine and run the notifications that were held back at intake. */
    public function releaseFromQuarantine(Lead $lead, ?int $userId = null): Lead
    {
        if ($lead->quarantine === null) {
            return $lead;
        }

        return DB::transaction(function () use ($lead, $userId) {
            $lead->forceFill(['quarantine' => null])->save();
            $lead->log('quarantine', 'Cererea a fost verificată: nu este spam. Notificările au fost puse în coadă.', [], $userId);
            if ($lead->email) {
                $this->outbox->queue('lead.client_confirmation', $lead->email, ['lead_id' => $lead->id], $lead, $lead->locale, "lead:{$lead->id}:client");
            }
            $to = array_filter((array) Settings::get('crm.notification_emails', []));
            if ($lead->assigned_to && ($u = User::find($lead->assigned_to))) {
                $to[] = $u->email;
            }
            foreach (array_unique($to) as $recipient) {
                $this->outbox->queue('lead.internal_notification', $recipient, ['lead_id' => $lead->id], $lead, 'ro', "lead:{$lead->id}:internal:{$recipient}");
            }

            return $lead;
        });
    }

    /** Confirmed spam: soft-deleted (reviewable/restorable by an administrator), never notified. */
    public function discardSpam(Lead $lead, ?int $userId = null): void
    {
        $lead->log('quarantine', 'Cererea a fost confirmată ca spam și ștearsă.', [], $userId);
        $lead->delete();
    }
}
