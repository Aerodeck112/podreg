<?php

namespace App\Filament\Resources\Crm\Support;

use App\Domain\Crm\LeadPipeline;
use App\Domain\Offers\MoneyInput;
use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\StudyFeeService;
use App\Enums\LeadStatus;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Models\Lead;
use App\Models\OfferTemplate;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Gate;

/** Reusable actions on a request: the same behaviour in the list, the Kanban board and the lead card. */
final class LeadActions
{
    public static function changeStatus(): Action
    {
        return Action::make('changeStatus')
            ->label('Schimbă statusul')->icon('heroicon-o-arrows-right-left')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->fillForm(fn (Lead $record) => ['status' => $record->status->value])
            ->schema([
                Select::make('status')->label('Status')->options(LeadStatus::options())->required()->live(),
                Select::make('lost_reason')->label('Motivul pierderii')->options(array_combine(LeadPipeline::LOST_REASONS, LeadPipeline::LOST_REASONS))
                    ->visible(fn (Get $get) => $get('status') === 'lost')->required(fn (Get $get) => $get('status') === 'lost')->live(),
                TextInput::make('lost_reason_other')->label('Detalii motiv')->maxLength(100)
                    ->visible(fn (Get $get) => $get('status') === 'lost' && $get('lost_reason') === 'Alt motiv')->required(fn (Get $get) => $get('status') === 'lost' && $get('lost_reason') === 'Alt motiv'),
            ])
            ->action(function (Lead $record, array $data) {
                $reason = ($data['lost_reason'] ?? null) === 'Alt motiv' ? ($data['lost_reason_other'] ?? null) : ($data['lost_reason'] ?? null);
                app(LeadPipeline::class)->changeStatus($record, $data['status'], $reason);
                Notification::make()->title('Status actualizat')->success()->send();
            });
    }

    public static function assign(): Action
    {
        return Action::make('assign')
            ->label('Responsabil')->icon('heroicon-o-user')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->fillForm(fn (Lead $record) => ['assigned_to' => $record->assigned_to])
            ->schema([Select::make('assigned_to')->label('Responsabil')->options(fn () => Crm::staffOptions())->searchable()->placeholder('Fără responsabil')])
            ->action(function (Lead $record, array $data) {
                app(LeadPipeline::class)->assign($record, $data['assigned_to'] ? (int) $data['assigned_to'] : null);
                Notification::make()->title('Responsabil actualizat')->success()->send();
            });
    }

    public static function priority(): Action
    {
        return Action::make('priority')
            ->label('Corectează prioritatea')->icon('heroicon-o-flag')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->fillForm(fn (Lead $record) => ['priority_override' => $record->priority_override])
            ->schema([
                Select::make('priority_override')->label('Prioritate stabilită manual')->options(LeadPipeline::PRIORITIES)->placeholder('Folosește scorul calculat'),
                TextInput::make('why')->label('Motiv')->maxLength(200)->helperText('Corecția este înregistrată în cronologie și în jurnalul de audit.'),
            ])
            ->action(function (Lead $record, array $data) {
                app(LeadPipeline::class)->overridePriority($record, $data['priority_override'] ?: null, $data['why'] ?? null);
                Notification::make()->title('Prioritate actualizată')->success()->send();
            });
    }

    public static function nextAction(): Action
    {
        return Action::make('nextAction')
            ->label('Următoarea acțiune')->icon('heroicon-o-calendar')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->fillForm(fn (Lead $record) => ['next_action' => $record->next_action, 'next_action_at' => $record->next_action_at])
            ->schema([
                TextInput::make('next_action')->label('Ce urmează')->maxLength(255),
                DateTimePicker::make('next_action_at')->label('Când')->seconds(false)->timezone(config('podreg.display_timezone')),
            ])
            ->action(function (Lead $record, array $data) {
                app(LeadPipeline::class)->setNextAction($record, $data['next_action'] ?: null, $data['next_action_at'] ?? null);
                Notification::make()->title('Următoarea acțiune a fost salvată')->success()->send();
            });
    }

    public static function addNote(): Action
    {
        return Action::make('addNote')
            ->label('Notă')->icon('heroicon-o-pencil-square')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->schema([Textarea::make('note')->label('Notă')->rows(4)->required()->maxLength(5000)])
            ->action(function (Lead $record, array $data) {
                app(LeadPipeline::class)->addNote($record, $data['note']);
                Notification::make()->title('Notă adăugată')->success()->send();
            });
    }

    public static function addTask(): Action
    {
        return Action::make('addTask')
            ->label('Sarcină')->icon('heroicon-o-check-circle')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->fillForm(fn (Lead $record) => ['type' => 'call', 'user_id' => $record->assigned_to ?? auth()->id()])
            ->schema([
                TextInput::make('title')->label('Ce e de făcut')->required()->maxLength(190),
                Select::make('type')->label('Tip')->options(LeadPipeline::TASK_TYPES)->required(),
                DateTimePicker::make('due_at')->label('Termen')->seconds(false)->timezone(config('podreg.display_timezone')),
                Select::make('user_id')->label('Pentru')->options(fn () => Crm::staffOptions())->searchable(),
            ])
            ->action(function (Lead $record, array $data) {
                app(LeadPipeline::class)->addTask($record, $data['title'], $data['type'], $data['due_at'] ?? null, $data['user_id'] ? (int) $data['user_id'] : null);
                Notification::make()->title('Sarcină adăugată')->success()->send();
            });
    }

    public static function addDocument(): Action
    {
        return Action::make('addDocument')
            ->label('Fișier')->icon('heroicon-o-paper-clip')->color('gray')
            ->visible(fn () => Gate::allows('crm.edit'))
            ->schema([
                Select::make('kind')->label('Tip')->options(array_diff_key(LeadPipeline::DOCUMENT_KINDS, ['offer_pdf' => 1, 'import' => 1]))->default('attachment')->required(),
                FileUpload::make('file')->label('Fișier')->required()->storeFiles(false)->maxSize(20480)
                    ->helperText('PDF, imagini, DOCX, XLSX, CSV, DWG/DXF, ZIP — maximum 20 MB. Fișierul se păstrează privat.'),
            ])
            ->action(function (Lead $record, array $data) {
                $file = is_array($data['file']) ? reset($data['file']) : $data['file'];
                app(LeadPipeline::class)->attachDocument($record, $file, $data['kind']);
                Notification::make()->title('Fișier adăugat')->success()->send();
            });
    }

    /** One click „Creează deviz": client, model and quote snapshot are taken over; a per-model template is used when one exists. */
    public static function createOffer(): Action
    {
        return Action::make('createOffer')
            ->label('Creează deviz')->icon('heroicon-o-document-plus')->color('primary')
            ->visible(fn (Lead $record) => Gate::allows('offers.edit') && $record->quarantine === null)
            ->fillForm(fn (Lead $record) => ['type' => 'offer', 'template_id' => app(OfferBuilder::class)->templateFor($record)?->id])
            ->schema([
                Select::make('type')->label('Tip document')->options(['offer' => 'Ofertă tehnică și financiară', 'quick_quote' => 'Deviz rapid orientativ (din estimarea cererii)'])->required(),
                Select::make('template_id')->label('Șablon')->placeholder('Fără șablon — linii din estimarea cererii + secțiunile implicite')
                    ->options(fn (Lead $record) => OfferTemplate::where('is_active', true)
                        ->where(fn ($q) => $q->whereNull('catalog_item_id')->when($record->catalog_item_id, fn ($q2) => $q2->orWhere('catalog_item_id', $record->catalog_item_id)))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('Șablonul modelului este preselectat când există.'),
            ])
            ->action(function (Lead $record, array $data) {
                $template = ! empty($data['template_id']) ? OfferTemplate::find($data['template_id']) : null;
                $offer = app(OfferBuilder::class)->createFromLead($record, $template, $data['type']);
                Notification::make()->title("Oferta {$offer->number} a fost creată")->success()->send();

                return redirect(OfferResource::getUrl('edit', ['record' => $offer]));
            });
    }

    public static function createStudyOffer(): Action
    {
        return Action::make('createStudyOffer')
            ->label('Ofertă de studiu')->icon('heroicon-o-academic-cap')->color('gray')
            ->visible(fn (Lead $record) => Gate::allows('offers.edit') && $record->quarantine === null)
            ->modalHeading('Ofertă de studiu tehnico-financiar')
            ->modalDescription(function () {
                $p = StudyFeeService::policy();

                return 'Taxa: între '.Money::of($p['min_minor'], $p['currency'])->format('ro').' și '.Money::of($p['max_minor'], $p['currency'])->format('ro').', după complexitate; se deduce o singură dată din avansul contractului.'
                    .($p['confirmed'] ? '' : ' ATENȚIE: politica este marcată „de confirmat” — oferta poate fi pregătită, dar nu poate fi trimisă până la confirmarea din Setări CRM.');
            })
            ->schema([TextInput::make('amount')->label('Taxa de studiu')->required()->suffix(fn () => StudyFeeService::policy()['currency'])->default('500')->helperText(MoneyInput::HELP)])
            ->action(function (Lead $record, array $data) {
                $offer = app(StudyFeeService::class)->createOffer($record, MoneyInput::toMinor($data['amount'], 'amount', false));
                Notification::make()->title("Oferta de studiu {$offer->number} a fost creată")->success()->send();

                return redirect(OfferResource::getUrl('view', ['record' => $offer]));
            });
    }

    public static function notSpam(): Action
    {
        return Action::make('notSpam')
            ->label('Nu e spam')->icon('heroicon-o-shield-check')->color('success')
            ->visible(fn (Lead $record) => Gate::allows('crm.edit') && $record->quarantine !== null)
            ->requiresConfirmation()->modalDescription('Cererea iese din carantină, iar notificările reținute (confirmarea către client și anunțul intern) se pun în coadă.')
            ->action(function (Lead $record) {
                app(LeadPipeline::class)->releaseFromQuarantine($record);
                Notification::make()->title('Cererea a fost scoasă din carantină')->success()->send();
            });
    }

    public static function discardSpam(): Action
    {
        return Action::make('discardSpam')
            ->label('Șterge (spam)')->icon('heroicon-o-trash')->color('danger')
            ->visible(fn (Lead $record) => Gate::allows('crm.edit') && $record->quarantine !== null)
            ->requiresConfirmation()->modalDescription('Cererea este marcată ca spam și ștearsă din liste. Nu se trimite nicio notificare.')
            ->action(function (Lead $record) {
                app(LeadPipeline::class)->discardSpam($record);
                Notification::make()->title('Cererea a fost ștearsă')->success()->send();
            });
    }
}
