<?php

namespace App\Filament\Pages\Crm;

use App\Domain\Crm\LeadPipeline;
use App\Domain\Offers\QuoteApproval;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Shop\Orders\OrderResource;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OutboxMessage;
use App\Models\Shop\Order;
use App\Models\Shop\PaymentProof;
use App\Models\StudyFeeCredit;
use App\Models\Task;
use App\Support\Settings;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * „Astăzi” — the sales start screen: new requests, calls/tasks due, offers without an answer,
 * deadlines, errors (undelivered e-mails, requests without an owner) and payments to verify.
 */
class Today extends Page
{
    protected static ?string $slug = 'crm/astazi';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sun';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Astăzi';

    protected static ?string $title = 'Astăzi';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.crm.today';

    #[Url]
    public bool $mine = false;

    public static function canAccess(): bool
    {
        return Gate::allows('crm.view');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Task::where('status', 'open')->whereNotNull('due_at')->where('due_at', '<=', now()->endOfDay())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sarcini scadente';
    }

    public function completeTask(int $taskId): void
    {
        abort_unless(Gate::allows('crm.edit'), 403);
        app(LeadPipeline::class)->completeTask(Task::findOrFail($taskId));
        Notification::make()->title('Sarcină finalizată')->success()->send();
    }

    /** @return array<string,mixed> */
    public function data(): array
    {
        $tz = config('podreg.display_timezone');
        $endOfToday = now($tz)->endOfDay()->utc();
        $uid = auth()->id();
        $mine = fn ($q, string $col = 'assigned_to') => $q->when($this->mine, fn ($x) => $x->where($col, $uid));
        $followDays = max(1, (int) Settings::get('crm.offer_followup_days', 5));

        $newLeads = $mine(Lead::whereNull('quarantine')->where('status', 'new'))->with(['item', 'assignee'])->latest('id')->limit(15)->get();
        $tasks = $mine(Task::where('status', 'open')->whereNotNull('due_at')->where('due_at', '<=', $endOfToday), 'user_id')->with(['lead', 'user'])->orderBy('due_at')->limit(25)->get();
        $nextActions = $mine(Lead::whereNull('quarantine')->whereNotIn('status', ['won', 'lost'])->whereNotNull('next_action_at')->where('next_action_at', '<=', $endOfToday))->with('assignee')->orderBy('next_action_at')->limit(15)->get();
        $silentOffers = Offer::where('status', 'sent')->whereNull('client_response')->where('sent_at', '<=', now()->subDays($followDays))
            ->when($this->mine, fn ($q) => $q->whereHas('lead', fn ($l) => $l->where('assigned_to', $uid)))->with('lead')->orderBy('sent_at')->limit(15)->get();
        $responses = Offer::whereIn('status', ['sent'])->whereNotNull('client_response')->where('client_responded_at', '>=', now()->subDays(7))
            ->when($this->mine, fn ($q) => $q->whereHas('lead', fn ($l) => $l->where('assigned_to', $uid)))->with('lead')->latest('client_responded_at')->limit(10)->get();
        $expiring = Offer::where('status', 'sent')->whereNotNull('valid_until')->whereBetween('valid_until', [now($tz)->toDateString(), now($tz)->addDays(7)->toDateString()])
            ->when($this->mine, fn ($q) => $q->whereHas('lead', fn ($l) => $l->where('assigned_to', $uid)))->with('lead')->orderBy('valid_until')->limit(15)->get();
        $undelivered = OutboxMessage::whereIn('status', ['failed', 'dead'])->latest('id')->limit(8)->get();
        $unassigned = Lead::whereNull('quarantine')->whereNull('assigned_to')->whereNotIn('status', ['won', 'lost'])->latest('id')->limit(10)->get();
        $studyToVerify = StudyFeeCredit::whereIn('status', ['pending_payment', 'needs_review'])->whereNotNull('accepted_at')->with(['lead', 'offer'])->latest('id')->limit(10)->get();

        $toApprove = collect();
        if (Gate::allows('offers.view')) {
            app(QuoteApproval::class)->prepareMissing(); // catch-up for drafts that could not be prepared at intake
            $toApprove = QuoteApproval::pending()->when($this->mine, fn ($q) => $q->whereHas('lead', fn ($l) => $l->where('assigned_to', $uid)))->with('lead.item')->limit(25)->get();
        }

        return [
            'toApprove' => $toApprove,
            'canSend' => Gate::allows('offers.send'),
            'followDays' => $followDays,
            'newLeads' => $newLeads,
            'newCount' => $mine(Lead::whereNull('quarantine')->where('status', 'new'))->count(),
            'tasks' => $tasks,
            'nextActions' => $nextActions,
            'silentOffers' => $silentOffers,
            'responses' => $responses,
            'expiring' => $expiring,
            'undelivered' => $undelivered,
            'undeliveredCount' => OutboxMessage::whereIn('status', ['failed', 'dead'])->count(),
            'unassigned' => $unassigned,
            'unassignedCount' => Lead::whereNull('quarantine')->whereNull('assigned_to')->whereNotIn('status', ['won', 'lost'])->count(),
            'spamCount' => Lead::whereNotNull('quarantine')->count(),
            'studyToVerify' => $studyToVerify,
            'shop' => $this->shopPayments(),
            'canEdit' => Gate::allows('crm.edit'),
        ];
    }

    /** Advance payments waiting for manual verification — only when the shop module is installed and visible to the user. */
    private function shopPayments(): ?array
    {
        if (! Gate::allows('shop.view') || ! class_exists(Order::class) || ! class_exists(PaymentProof::class)) {
            return null;
        }
        try {
            return [
                'proofs' => PaymentProof::where('status', 'pending')->count(),
                'awaiting' => Order::where('financial_status', 'awaiting_payment')->whereNull('cancelled_at')->count(),
                'orders' => Order::where('financial_status', 'awaiting_payment')->whereNull('cancelled_at')->latest('id')->limit(8)->get(),
                'url' => class_exists(OrderResource::class) ? OrderResource::getUrl() : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    protected function getViewData(): array
    {
        return $this->data();
    }
}
