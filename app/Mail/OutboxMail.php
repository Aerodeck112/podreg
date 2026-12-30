<?php

namespace App\Mail;

use App\Models\Lead;
use App\Models\OutboxMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Generic mailable for outbox rows. View = "mail.{type}". The view sets the subject through
 * a `subject` key in lang files: __("mail.{type}.subject") — or payload['subject'] when given.
 * payload['attachments'] = [['disk' => 'local', 'path' => '...', 'name' => '...', 'mime' => '...']].
 */
class OutboxMail extends Mailable
{
    public function __construct(public OutboxMessage $message) {}

    public function envelope(): Envelope
    {
        $p = $this->message->payload;
        $lead = $this->lead();
        $subject = $p['subject'] ?? __('mail.'.$this->message->type.'.subject', ['reference' => $lead?->reference ?? ($p['reference'] ?? '')]);

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.'.$this->message->type, with: [
            'payload' => $this->message->payload,
            'lead' => $this->lead(),
            'outbox' => $this->message,
        ]);
    }

    public function attachments(): array
    {
        return array_map(
            fn ($a) => Attachment::fromStorageDisk($a['disk'] ?? 'local', $a['path'])->as($a['name'] ?? basename($a['path']))->withMime($a['mime'] ?? 'application/octet-stream'),
            $this->message->payload['attachments'] ?? []
        );
    }

    private function lead(): ?Lead
    {
        $id = $this->message->payload['lead_id'] ?? null;

        return $id ? Lead::with(['quote', 'item'])->find($id) : null;
    }
}
