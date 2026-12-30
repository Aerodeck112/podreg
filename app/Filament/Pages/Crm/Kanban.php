<?php

namespace App\Filament\Pages\Crm;

use App\Domain\Crm\LeadPipeline;
use App\Enums\LeadStatus;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Support\Crm;
use App\Models\Lead;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Pipeline as a Kanban board with the 9 legacy statuses. Cards move by drag & drop or by the
 * per-card selector (keyboard accessible). Every move writes an Activity; "Pierdut" asks for the reason.
 */
class Kanban extends Page
{
    protected static ?string $slug = 'crm/pipeline';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Pipeline (Kanban)';

    protected static ?string $title = 'Pipeline';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.crm.kanban';

    public const PER_COLUMN = 40;

    #[Url]
    public ?string $assignee = null; // user id, "none" or null (all)

    #[Url]
    public ?string $priority = null;

    #[Url]
    public string $search = '';

    public static function canAccess(): bool
    {
        return Gate::allows('crm.view');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('Vedere listă')->icon('heroicon-o-list-bullet')->color('gray')->url(fn () => LeadResource::getUrl()),
        ];
    }

    /** Called by drag & drop and by the per-card selector. */
    public function moveLead(int $leadId, string $status): void
    {
        abort_unless(Gate::allows('crm.edit'), 403);
        $to = LeadStatus::tryFrom($status);
        $lead = Lead::whereNull('quarantine')->find($leadId);
        if (! $to || ! $lead || $lead->status === $to) {
            return;
        }
        if ($to === LeadStatus::Lost) {
            $this->mountAction('markLost', ['lead' => $leadId]); // the reason is mandatory

            return;
        }
        app(LeadPipeline::class)->changeStatus($lead, $to);
        Notification::make()->title("{$lead->reference}: {$to->label()}")->success()->send();
    }

    public function markLostAction(): Action
    {
        return Action::make('markLost')
            ->modalHeading('De ce a fost pierdută cererea?')
            ->modalSubmitActionLabel('Marchează ca pierdută')
            ->schema([
                Select::make('lost_reason')->label('Motivul pierderii')->options(array_combine(LeadPipeline::LOST_REASONS, LeadPipeline::LOST_REASONS))->required()->live(),
                TextInput::make('lost_reason_other')->label('Detalii motiv')->maxLength(100)
                    ->visible(fn (Get $get) => $get('lost_reason') === 'Alt motiv')->required(fn (Get $get) => $get('lost_reason') === 'Alt motiv'),
            ])
            ->action(function (array $data, array $arguments) {
                abort_unless(Gate::allows('crm.edit'), 403);
                $lead = Lead::findOrFail($arguments['lead']);
                $reason = $data['lost_reason'] === 'Alt motiv' ? $data['lost_reason_other'] : $data['lost_reason'];
                app(LeadPipeline::class)->changeStatus($lead, LeadStatus::Lost, $reason);
                Notification::make()->title("{$lead->reference}: Pierdut")->success()->send();
            });
    }

    /** @return array<string,array{status:LeadStatus,count:int,leads:Collection}> */
    public function columns(): array
    {
        $base = Lead::query()->whereNull('quarantine')
            ->when($this->assignee === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->when($this->assignee && $this->assignee !== 'none', fn ($q) => $q->where('assigned_to', (int) $this->assignee))
            ->when($this->priority, fn ($q) => $q->where(fn ($x) => $x->where('priority_override', $this->priority)->orWhere(fn ($y) => $y->whereNull('priority_override')->where('priority', $this->priority))))
            ->when(trim($this->search) !== '', function ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('reference', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            });

        $out = [];
        foreach (LeadStatus::cases() as $status) {
            $q = (clone $base)->where('status', $status->value);
            $out[$status->value] = [
                'status' => $status,
                'count' => (clone $q)->count(),
                'leads' => $q->with(['item', 'assignee'])->orderByDesc('updated_at')->limit(self::PER_COLUMN)->get(),
            ];
        }

        return $out;
    }

    protected function getViewData(): array
    {
        return ['columns' => $this->columns(), 'staff' => Crm::staffOptions(), 'canEdit' => Gate::allows('crm.edit')];
    }
}
