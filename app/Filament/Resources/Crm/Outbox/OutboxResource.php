<?php

namespace App\Filament\Resources\Crm\Outbox;

use App\Domain\Outbox\Outbox;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OutboxMessage;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** „Netrimise”: e-mails that failed or were abandoned, with the error and a controlled manual resend. */
class OutboxResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'crm.view';

    public const EDIT = 'crm.edit';

    protected static ?string $model = OutboxMessage::class;

    protected static ?string $slug = 'crm/netrimise';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Netrimise';

    protected static ?string $modelLabel = 'mesaj';

    protected static ?string $pluralModelLabel = 'mesaje e-mail';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 60;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = app(Outbox::class)->undeliveredCount();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'E-mailuri netrimise';
    }

    public static function leadFor(OutboxMessage $m): ?Lead
    {
        $id = $m->payload['lead_id'] ?? null;
        if (! $id && $m->related_type === (new Offer)->getMorphClass()) {
            $id = Offer::find($m->related_id)?->lead_id;
        }

        return $id ? Lead::withTrashed()->find($id) : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('created_at')->label('Creat')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->sortable(),
                TextColumn::make('type')->label('Mesaj')->formatStateUsing(fn ($state) => Crm::OUTBOX_TYPES[$state] ?? $state)->searchable(),
                TextColumn::make('recipient')->label('Destinatar')->searchable(),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => Crm::OUTBOX_STATUSES[$state] ?? $state)->color(fn ($state) => Crm::OUTBOX_COLORS[$state] ?? 'gray'),
                TextColumn::make('attempts')->label('Încercări'),
                TextColumn::make('next_attempt_at')->label('Următoarea încercare')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->placeholder('—'),
                TextColumn::make('last_error')->label('Eroare')->limit(70)->tooltip(fn (OutboxMessage $r) => $r->last_error)->placeholder('—')->wrap(),
                TextColumn::make('lead')->label('Cerere')->state(fn (OutboxMessage $r) => static::leadFor($r)?->reference)->placeholder('—')
                    ->url(fn (OutboxMessage $r) => ($l = static::leadFor($r)) && ! $l->trashed() ? LeadResource::getUrl('view', ['record' => $l]) : null)->color('primary'),
                TextColumn::make('sent_at')->label('Trimis')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tip mesaj')->options(fn () => OutboxMessage::query()->distinct()->pluck('type', 'type')->map(fn ($t) => Crm::OUTBOX_TYPES[$t] ?? $t)->all()),
            ])
            ->recordActions([
                Action::make('error')->label('Vezi eroarea')->icon('heroicon-o-bug-ant')->color('gray')
                    ->visible(fn (OutboxMessage $record) => filled($record->last_error))
                    ->modalHeading('Detalii eroare')->modalSubmitAction(false)->modalCancelActionLabel('Închide')
                    ->modalContent(fn (OutboxMessage $record) => view('filament.crm.outbox-error', ['m' => $record])),
                Action::make('retry')->label('Retrimite')->icon('heroicon-o-arrow-path')->color('primary')
                    ->visible(fn (OutboxMessage $record) => Gate::allows('crm.edit') && in_array($record->status, ['failed', 'dead', 'cancelled'], true))
                    ->requiresConfirmation()->modalDescription('Mesajul este repus în coadă și pleacă la următoarea rulare (de regulă în cel mult un minut). Nu se creează un mesaj nou, deci nu există risc de dublare.')
                    ->action(function (OutboxMessage $record) {
                        app(Outbox::class)->retry($record);
                        static::leadFor($record)?->log('outbox.retry', 'Retrimitere manuală: '.(Crm::OUTBOX_TYPES[$record->type] ?? $record->type)." către {$record->recipient}.", ['outbox_id' => $record->id]);
                        Notification::make()->title('Mesaj repus în coadă')->success()->send();
                    }),
                Action::make('cancel')->label('Anulează')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (OutboxMessage $record) => Gate::allows('crm.edit') && in_array($record->status, ['failed', 'dead'], true))
                    ->requiresConfirmation()->modalDescription('Mesajul nu va mai fi trimis. Folosește pentru adrese greșite sau mesaje care nu mai sunt necesare.')
                    ->action(function (OutboxMessage $record) {
                        $record->forceFill(['status' => 'cancelled', 'next_attempt_at' => null])->save();
                        static::leadFor($record)?->log('outbox.cancelled', 'Mesaj anulat manual: '.(Crm::OUTBOX_TYPES[$record->type] ?? $record->type)." către {$record->recipient}.", ['outbox_id' => $record->id]);
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('retryAll')->label('Retrimite selecția')->icon('heroicon-o-arrow-path')
                    ->visible(fn () => Gate::allows('crm.edit'))->requiresConfirmation()->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $records->each(fn (OutboxMessage $m) => app(Outbox::class)->retry($m));
                        Notification::make()->title('Mesajele selectate au fost repuse în coadă')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Niciun mesaj aici')
            ->emptyStateDescription('Toate e-mailurile au plecat. Mesajele eșuate apar în această listă împreună cu eroarea.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListOutbox::route('/')];
    }
}
