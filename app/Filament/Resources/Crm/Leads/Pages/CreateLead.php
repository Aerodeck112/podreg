<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Filament\Resources\Crm\Leads\LeadResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Manual request (phone call, visit, fair). Goes through the same single entry point: LeadIntake. */
class CreateLead extends CreateRecord
{
    protected static string $resource = LeadResource::class;

    protected static ?string $title = 'Cerere nouă (introdusă manual)';

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $lead = app(LeadIntake::class)->submit(new LeadSubmission(
            source: 'manual',
            name: $data['name'],
            email: $data['email'] ?? null,
            phone: $data['phone'] ?? null,
            preferredChannel: $data['preferred_channel'] ?? null,
            location: $data['location'] ?? null,
            country: filled($data['country'] ?? null) ? strtoupper($data['country']) : null,
            message: $data['message'] ?? null,
            catalogItemId: filled($data['catalog_item_id'] ?? null) ? (int) $data['catalog_item_id'] : null,
            sqm: filled($data['sqm'] ?? null) ? (string) $data['sqm'] : null,
            projectStage: $data['project_stage'] ?? null,
            levels: filled($data['levels'] ?? null) ? (int) $data['levels'] : null,
            structureType: $data['structure_type'] ?? null,
            timeline: $data['timeline'] ?? null,
            landStatus: $data['land_status'] ?? null,
            accessNotes: $data['access_notes'] ?? null,
            wantsCall: (bool) ($data['wants_call'] ?? false),
            locale: $data['locale'] ?? 'ro',
            idempotencyKey: 'manual:'.Str::uuid(),
            notifyClient: false, // the client did not submit a form: no automatic confirmation e-mail
        ));
        if (! $lead->assigned_to) {
            $lead->forceFill(['assigned_to' => auth()->id()])->save();
            $lead->log('assigned', 'Responsabil: '.auth()->user()->name.' (a introdus cererea).', ['assigned_to' => auth()->id()]);
        }

        return $lead;
    }

    protected function getRedirectUrl(): string
    {
        return LeadResource::getUrl('view', ['record' => $this->record]);
    }
}
