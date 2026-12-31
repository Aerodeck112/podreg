<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Domain\Crm\LeadPipeline;
use App\Domain\Offers\QuoteApproval;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Support\LeadActions;
use App\Filament\Resources\Crm\Support\QuoteApprovalActions;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OutboxMessage;
use App\Models\Shop\Order;
use App\Models\StudyFeeCredit;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/** The single lead card: timeline, files, notes, tasks, e-mails, source, score, assignee, next action, linked requests, offers, order. */
class ViewLead extends Page
{
    use InteractsWithRecord;

    protected static string $resource = LeadResource::class;

    protected string $view = 'filament.crm.lead-view';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->record->reference.' · '.$this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...QuoteApprovalActions::all(fn () => QuoteApproval::pending()->where('lead_id', $this->record->id)->first()),
            LeadActions::notSpam(),
            LeadActions::discardSpam()->after(fn () => $this->redirect(LeadResource::getUrl())),
            LeadActions::createOffer(),
            LeadActions::changeStatus(),
            LeadActions::addNote(),
            LeadActions::addTask(),
            ActionGroup::make([
                LeadActions::assign(),
                LeadActions::priority(),
                LeadActions::nextAction(),
                LeadActions::addDocument(),
                LeadActions::createStudyOffer(),
                Action::make('edit')->label('Editează datele cererii')->icon('heroicon-o-pencil')->visible(fn () => Gate::allows('crm.edit'))
                    ->url(fn () => LeadResource::getUrl('edit', ['record' => $this->record])),
            ])->label('Mai multe')->icon('heroicon-o-ellipsis-horizontal')->button()->color('gray'),
        ];
    }

    public function completeTask(int $taskId): void
    {
        abort_unless(Gate::allows('crm.edit'), 403);
        $task = Task::where('lead_id', $this->record->id)->findOrFail($taskId);
        app(LeadPipeline::class)->completeTask($task);
        Notification::make()->title('Sarcină finalizată')->success()->send();
    }

    protected function getViewData(): array
    {
        /** @var Lead $lead */
        $lead = $this->record->fresh(['contact', 'item', 'quote', 'assignee']);
        $this->record = $lead;

        $order = null;
        try {
            foreach ([Order::class, 'App\\Models\\Order'] as $class) {
                if (class_exists($class) && Schema::hasColumn((new $class)->getTable(), 'lead_id')) {
                    $order = $class::where('lead_id', $lead->id)->latest('id')->first();
                    break;
                }
            }
        } catch (\Throwable) {
            $order = null; // the shop module is optional for the CRM card
        }

        return [
            'lead' => $lead,
            'activities' => $lead->activities()->with('user')->limit(200)->get(),
            'notes' => $lead->notes()->with('user')->get(),
            'tasks' => $lead->tasks()->with('user')->orderByRaw("case when status = 'open' then 0 else 1 end")->orderBy('due_at')->get(),
            'documents' => $lead->documents()->latest('id')->get(),
            'emails' => $lead->outbox()->latest('id')->get()
                ->merge(OutboxMessage::where('related_type', (new Offer)->getMorphClass())->whereIn('related_id', $lead->offers()->pluck('id'))->get())
                ->sortByDesc('id')->values(),
            'offers' => $lead->offers()->orderByDesc('id')->get(),
            'contracts' => Contract::where('lead_id', $lead->id)->latest('id')->get(),
            'credits' => StudyFeeCredit::where('lead_id', $lead->id)->with(['offer', 'contract'])->get(),
            'related' => $lead->contact_id ? Lead::where('contact_id', $lead->contact_id)->where('id', '!=', $lead->id)->with('item')->latest('id')->get() : collect(),
            'order' => $order,
            'pendingQuote' => Gate::allows('offers.view') ? QuoteApproval::pending()->where('lead_id', $lead->id)->first() : null,
            'quoteBlocker' => $lead->intent === 'send_quote' && ! $lead->offers()->exists() ? app(QuoteApproval::class)->blocker($lead) : null,
            'canEdit' => Gate::allows('crm.edit'),
            'canOffers' => Gate::allows('offers.view'),
        ];
    }
}
