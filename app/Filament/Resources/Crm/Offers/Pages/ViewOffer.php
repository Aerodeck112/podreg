<?php

namespace App\Filament\Resources\Crm\Offers\Pages;

use App\Domain\Offers\Contracts\ContractService;
use App\Domain\Offers\Import\OfferImporter;
use App\Domain\Offers\MoneyInput;
use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferDocumentData;
use App\Domain\Offers\OfferLink;
use App\Domain\Offers\OfferLockedException;
use App\Domain\Offers\OfferSender;
use App\Domain\Offers\OfferTotals;
use App\Domain\Offers\OfferVersions;
use App\Domain\Offers\QuoteApproval;
use App\Domain\Offers\StudyFeeException;
use App\Domain\Offers\StudyFeeService;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Filament\Resources\Crm\Support\QuoteApprovalActions;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Offer;
use App\Models\OutboxMessage;
use App\Models\StudyFeeCredit;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Offer card: document preview, totals, internal cost (authorised roles only), versions and their comparison, sending and follow-up. */
class ViewOffer extends Page
{
    use InteractsWithRecord;

    protected static string $resource = OfferResource::class;

    protected string $view = 'filament.crm.offer-view';

    #[Url]
    public ?int $compare = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->record->number.' v'.$this->record->version_no;
    }

    public function getSubheading(): ?string
    {
        return $this->record->title;
    }

    /** Runs a domain operation and turns business-rule refusals into a readable notification instead of an error page. */
    private function attempt(\Closure $fn, ?string $success = null): mixed
    {
        try {
            $result = $fn();
            if ($success) {
                Notification::make()->title($success)->success()->send();
            }

            return $result;
        } catch (ValidationException $e) {
            Notification::make()->title('Operațiunea nu a fost efectuată')->body(collect($e->errors())->flatten()->implode(' '))->danger()->persistent()->send();
        } catch (StudyFeeException|OfferLockedException|\LogicException|\InvalidArgumentException $e) {
            Notification::make()->title('Operațiunea nu a fost efectuată')->body($e->getMessage())->danger()->persistent()->send();
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        $can = fn () => Gate::allows('offers.edit');
        $o = fn (): Offer => $this->record;

        return [
            ...QuoteApprovalActions::all($o, fn () => $this->record->refresh()),

            Action::make('edit')->label('Editează')->icon('heroicon-o-pencil')->color('gray')
                ->visible(fn () => OfferResource::canEdit($o()) && ! QuoteApproval::isPending($o()))->url(fn () => OfferResource::getUrl('edit', ['record' => $o()])),

            Action::make('send')->label('Trimite clientului')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn () => Gate::allows('offers.send') && ! $o()->isLocked() && ! QuoteApproval::isPending($o()))
                ->modalHeading('Trimite oferta')
                ->modalDescription('Versiunea se blochează (nu mai poate fi modificată), PDF-ul se salvează privat, iar e-mailul cu link privat intră în coadă. Dacă serverul de e-mail e indisponibil, oferta rămâne salvată și mesajul apare la „Netrimise”.')
                ->modalSubmitActionLabel('Trimite')
                ->fillForm(fn () => ['recipient' => $o()->lead?->email])
                ->schema([TextInput::make('recipient')->label('E-mailul clientului')->email()->required()])
                ->action(function (array $data) use ($o) {
                    $this->attempt(fn () => app(OfferSender::class)->send($o(), $data['recipient']), 'Oferta a fost blocată și e-mailul a intrat în coadă');
                    $this->record->refresh();
                }),

            Action::make('markValidated')->label('Am verificat liniile importate')->icon('heroicon-o-check-badge')->color('warning')
                ->visible(fn () => $can() && ! $o()->isLocked() && ! empty($o()->meta['import']['needs_validation']))
                ->requiresConfirmation()->modalDescription('Confirmi că ai comparat fiecare linie și totalul cu documentul original. Abia după aceea oferta poate fi trimisă.')
                ->action(function () use ($o) {
                    $this->attempt(fn () => app(OfferImporter::class)->markValidated($o()), 'Liniile au fost marcate ca validate');
                    $this->record->refresh();
                }),

            Action::make('newVersion')->label('Versiune nouă')->icon('heroicon-o-document-duplicate')->color('primary')
                ->visible(fn () => $can() && $o()->isLocked() && in_array($o()->status, ['sent', 'rejected', 'expired'], true))
                ->requiresConfirmation()->modalDescription('Versiunea trimisă rămâne neschimbată. Se creează o ciornă nouă, cu aceleași linii și secțiuni, pe care o poți modifica și trimite. Linkul privat al versiunii vechi nu va mai afișa oferta.')
                ->action(function () use ($o) {
                    $new = $this->attempt(fn () => app(OfferBuilder::class)->newVersion($o()), 'Versiune nouă creată');
                    if ($new) {
                        $this->redirect(OfferResource::getUrl('edit', ['record' => $new]));
                    }
                }),

            Action::make('accept')->label('Marchează acceptată')->icon('heroicon-o-hand-thumb-up')->color('success')
                ->visible(fn () => $can() && $o()->status === 'sent')
                ->requiresConfirmation()->modalDescription(fn () => $o()->type === 'technical_study'
                    ? 'Clientul a acceptat oferta de studiu. Taxa devine deductibilă abia după verificarea manuală a plății.'
                    : 'Clientul a confirmat acceptarea (telefonic, e-mail sau în scris). Cererea trece în „Acceptată”, iar contractul poate fi generat din această versiune. Aceasta nu este o semnătură de contract.')
                ->action(function () use ($o) {
                    $this->attempt(fn () => $o()->type === 'technical_study' ? app(StudyFeeService::class)->accept($o()) : app(OfferSender::class)->markAccepted($o()), 'Oferta a fost marcată ca acceptată');
                    $this->record->refresh();
                }),

            Action::make('verifyStudyPayment')->label('Confirmă plata taxei de studiu')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn () => (Gate::allows('finance.confirm_payment') || Gate::allows('settings.manage')) && $o()->type === 'technical_study' && $o()->status === 'accepted' && app(StudyFeeService::class)->creditFor($o())?->status === 'pending_payment')
                ->modalDescription('Confirmă doar după ce ai văzut suma în extrasul de cont. După confirmare, taxa poate fi dedusă o singură dată din avansul unui contract al acestei cereri.')
                ->schema([Textarea::make('note')->label('Dovada (extras, dată, referință)')->required()->rows(2)->maxLength(500)])
                ->action(function (array $data) use ($o) {
                    $this->attempt(fn () => app(StudyFeeService::class)->verifyPayment(app(StudyFeeService::class)->creditFor($o()), $data['note']), 'Plata a fost înregistrată ca verificată');
                }),

            Action::make('contract')->label('Generează contract')->icon('heroicon-o-document-check')->color('primary')
                ->visible(fn () => $can() && $o()->status === 'accepted' && $o()->type !== 'technical_study')
                ->modalHeading('Contract din versiunea acceptată')
                ->modalDescription('Contractul se generează din șablonul DOCX, strict din datele acestei versiuni acceptate. Variabilele fără valoare apar ca „__________” și sunt listate ca avertismente.')
                ->schema([
                    Select::make('template_id')->label('Șablon de contract')->required()
                        ->options(fn () => ContractTemplate::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->helperText('Șabloanele se încarcă din Vânzări → Șabloane de contract.'),
                    TextInput::make('advance')->label('Avans')->regex(MoneyInput::PATTERN)->suffix(fn () => $o()->currency)->helperText(MoneyInput::HELP),
                    TextInput::make('delivery_term')->label('Termen de livrare')->maxLength(190)->placeholder('ex. 12 săptămâni de la avans'),
                ])
                ->action(function (array $data) use ($o) {
                    $contract = $this->attempt(fn () => app(ContractService::class)->generate($o(), ContractTemplate::findOrFail($data['template_id']), [
                        'advance_minor' => MoneyInput::toMinor($data['advance'] ?? null, 'advance'),
                        'delivery_term' => $data['delivery_term'] ?? null,
                    ]));
                    if ($contract) {
                        $n = count((array) $contract->warnings);
                        Notification::make()->title("Contractul {$contract->number} a fost generat")->body($n ? "{$n} avertismente — vezi lista de mai jos înainte de a-l trimite." : 'Fără avertismente.')
                            ->{$n ? 'warning' : 'success'}()->persistent($n > 0)->send();
                    }
                }),

            ActionGroup::make([
                Action::make('pdf')->label('Descarcă PDF')->icon('heroicon-o-arrow-down-tray')->url(fn () => route('crm.files.offer', [$o(), 'pdf']), shouldOpenInNewTab: true),
                Action::make('docx')->label('Descarcă DOCX')->icon('heroicon-o-arrow-down-tray')->url(fn () => route('crm.files.offer', [$o(), 'docx']), shouldOpenInNewTab: true),
                Action::make('xlsx')->label('Descarcă XLSX (cu formule)')->icon('heroicon-o-arrow-down-tray')->url(fn () => route('crm.files.offer', [$o(), 'xlsx']), shouldOpenInNewTab: true),
                Action::make('preview')->label('Previzualizare în pagină nouă')->icon('heroicon-o-eye')->url(fn () => route('crm.files.offer.preview', $o()), shouldOpenInNewTab: true),
                Action::make('duplicate')->label('Duplică (ofertă nouă)')->icon('heroicon-o-square-2-stack')->visible($can)
                    ->requiresConfirmation()->modalDescription('Se creează o ofertă nouă, cu număr nou, pentru aceeași cerere.')
                    ->action(function () use ($o) {
                        $copy = $this->attempt(fn () => app(OfferBuilder::class)->duplicate($o()), 'Ofertă duplicată');
                        if ($copy) {
                            $this->redirect(OfferResource::getUrl('edit', ['record' => $copy]));
                        }
                    }),
                Action::make('saveAsTemplate')->label('Salvează ca șablon')->icon('heroicon-o-bookmark')->visible($can)
                    ->fillForm(fn () => ['name' => $o()->title, 'for_model' => (bool) $o()->catalog_item_id])
                    ->schema([
                        TextInput::make('name')->label('Numele șablonului')->required()->maxLength(190),
                        Toggle::make('for_model')->label('Șablon implicit pentru modelul acestei oferte')->visible(fn () => (bool) $o()->catalog_item_id),
                    ])
                    ->action(fn (array $data) => $this->attempt(fn () => app(OfferBuilder::class)->saveAsTemplate($o(), $data['name'], (bool) ($data['for_model'] ?? false)), 'Șablon salvat')),
                Action::make('resendLink')->label('Link nou + retrimite e-mailul')->icon('heroicon-o-link')
                    ->visible(fn () => Gate::allows('offers.send') && $o()->isLocked() && in_array($o()->status, ['sent', 'accepted'], true))
                    ->modalDescription('Se emite un link privat nou (cel vechi încetează să funcționeze) și se trimite din nou e-mailul cu PDF-ul versiunii trimise.')
                    ->fillForm(fn () => ['recipient' => $o()->lead?->email])
                    ->schema([TextInput::make('recipient')->label('E-mail')->email()->required()])
                    ->action(function (array $data) use ($o) {
                        $this->attempt(fn () => app(OfferSender::class)->resendLink($o(), $data['recipient']), 'Link nou emis; e-mailul a intrat în coadă');
                        $this->record->refresh();
                    }),
                Action::make('revokeLink')->label('Revocă linkul privat')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn () => Gate::allows('offers.send') && $o()->public_token_hash && ! $o()->public_token_revoked_at)
                    ->requiresConfirmation()->modalDescription('Clientul nu va mai putea deschide oferta cu linkul primit.')
                    ->action(function () use ($o) {
                        $this->attempt(function () use ($o) {
                            app(OfferLink::class)->revoke($o());
                            $o()->lead?->log('offer.link_revoked', "Linkul privat al ofertei {$o()->number} v{$o()->version_no} a fost revocat.", ['offer_id' => $o()->id]);
                        }, 'Link revocat');
                        $this->record->refresh();
                    }),
                Action::make('reject')->label('Marchează respinsă')->icon('heroicon-o-hand-thumb-down')->color('danger')
                    ->visible(fn () => $can() && $o()->status === 'sent')
                    ->schema([TextInput::make('reason')->label('Motiv')->maxLength(190)])
                    ->action(function (array $data) use ($o) {
                        $this->attempt(fn () => app(OfferSender::class)->markRejected($o(), $data['reason'] ?? null), 'Oferta a fost marcată ca respinsă');
                        $this->record->refresh();
                    }),
                Action::make('lead')->label('Fișa cererii')->icon('heroicon-o-inbox-arrow-down')->visible(fn () => Gate::allows('crm.view') && $o()->lead)
                    ->url(fn () => LeadResource::getUrl('view', ['record' => $o()->lead_id])),
            ])->label('Mai multe')->icon('heroicon-o-ellipsis-horizontal')->button()->color('gray'),
        ];
    }

    public function applyStudyFee(int $contractId): void
    {
        abort_unless(Gate::allows('offers.edit'), 403);
        $contract = Contract::where('offer_id', $this->record->id)->findOrFail($contractId);
        $credit = StudyFeeCredit::where('lead_id', $contract->lead_id)->whereIn('status', ['available', 'applied', 'needs_review'])->orderByRaw("case when status = 'available' then 0 else 1 end")->first();
        if (! $credit) {
            Notification::make()->title('Nu există o taxă de studiu plătită și verificată pentru această cerere.')->warning()->send();

            return;
        }
        $after = $this->attempt(fn () => app(StudyFeeService::class)->applyToContract($credit, $contract));
        if ($after?->status === 'applied') {
            Notification::make()->title('Taxa de studiu a fost dedusă din avans')->success()->send();
        } elseif ($after?->status === 'needs_review') {
            Notification::make()->title('Monede diferite: revizuire manuală')->body($after->review_note)->warning()->persistent()->send();
        }
    }

    protected function getViewData(): array
    {
        /** @var Offer $offer */
        $offer = $this->record->fresh(['lead.contact', 'lead.assignee', 'item']);
        $this->record = $offer;
        $doc = app(OfferDocumentData::class)->for($offer);
        $versions = app(OfferVersions::class)->of($offer);
        $other = $this->compare ? $versions->firstWhere('id', $this->compare) : null;
        $diff = null;
        if ($other && $other->id !== $offer->id) {
            [$from, $to] = $other->version_no < $offer->version_no ? [$other, $offer] : [$offer, $other];
            $diff = app(OfferVersions::class)->diff($from, $to);
        }
        $canCost = OfferResource::canSeeCost();

        return [
            'offer' => $offer,
            'doc' => $doc,
            'rows' => OfferDocumentData::summaryRows($doc),
            'vatNote' => OfferDocumentData::vatNote($doc),
            'versions' => $versions,
            'diff' => $diff,
            'canCost' => $canCost,
            // internal figures are computed only for authorised roles, so they never reach the HTML otherwise
            'cost' => $canCost ? app(OfferTotals::class)->costSummary($offer) : null,
            'costLines' => $canCost ? $offer->items()->get()->map(fn ($i) => ['code' => $i->code, 'description' => $i->description, 'qty' => OfferTotals::qty($i->qty), 'price' => (int) $i->unit_price_minor, 'cost' => $i->cost_minor, 'counted' => OfferTotals::counts($i)]) : null,
            'emails' => OutboxMessage::where('related_type', $offer->getMorphClass())->where('related_id', $offer->id)->latest('id')->get(),
            'contracts' => Contract::where('offer_id', $offer->id)->latest('id')->get(),
            'credit' => $offer->type === 'technical_study' ? app(StudyFeeService::class)->creditFor($offer) : null,
            'leadCredit' => $offer->type !== 'technical_study' ? StudyFeeCredit::where('lead_id', $offer->lead_id)->whereIn('status', ['available', 'needs_review'])->first() : null,
            'studyPolicy' => StudyFeeService::policy(),
            'canEdit' => Gate::allows('offers.edit'),
        ];
    }
}
