<?php

namespace App\Filament\Support;

use App\Domain\Cms\RevisionService;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\Models\Revision;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** "Istoric": every save, autosaves, restores and editorial proposals of an entity. */
class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    protected static ?string $title = 'Istoric';

    public const KINDS = ['original' => 'Original importat', 'manual' => 'Salvare', 'autosave' => 'Salvare automată', 'editorial_proposal' => 'Propunere editorială', 'restore' => 'Restaurare'];

    public const STATUSES = ['applied' => 'Aplicat', 'pending_review' => 'Așteaptă revizie', 'rejected' => 'Respins'];

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $n = $ownerRecord->revisions()->where('status', 'pending_review')->count();

        return $n ? (string) $n : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return self::configure($table)->heading('Istoric și versiuni')
            ->description('Fiecare salvare păstrează o versiune. Restaurarea nu șterge nimic: creează o versiune nouă.');
    }

    public static function configure(Table $table, bool $withSubject = false): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns(array_values(array_filter([
                TextColumn::make('created_at')->label('Când')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->sortable(),
                $withSubject ? TextColumn::make('subject')->label('Pagină / model')->state(fn (Revision $r) => self::subjectLabel($r))->wrap() : null,
                TextColumn::make('kind')->label('Tip')->badge()->formatStateUsing(fn (string $state) => self::KINDS[$state] ?? $state)
                    ->color(fn (string $state) => ['original' => 'info', 'autosave' => 'gray', 'editorial_proposal' => 'warning', 'restore' => 'success'][$state] ?? 'primary'),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['pending_review' => 'warning', 'rejected' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('note')->label('Notă')->wrap()->placeholder('—'),
                TextColumn::make('user.name')->label('Cine')->placeholder('sistem / import'),
            ])))
            ->filters([SelectFilter::make('kind')->label('Tip')->options(self::KINDS)])
            ->recordActions(self::actions())
            ->emptyStateHeading('Nicio versiune încă')
            ->emptyStateDescription('Prima versiune apare la prima salvare.')
            ->stackedOnMobile();
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        return [
            Action::make('compare')->label('Compară')->icon('heroicon-o-arrows-right-left')->color('gray')
                ->modalHeading('Ce s-ar schimba față de conținutul actual')
                ->modalContent(fn (Revision $record) => view('filament.cms.revision-diff', [
                    'revision' => $record,
                    'changes' => app(RevisionService::class)->diffWithCurrent($record),
                ]))
                ->modalSubmitAction(false)->modalCancelActionLabel('Închide')->slideOver(),
            Action::make('restore')->label('Restaurează')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                ->visible(fn (Revision $record) => Cms::canEdit() && $record->status === 'applied')
                ->requiresConfirmation()
                ->modalHeading('Restaurezi această versiune?')
                ->modalDescription('Conținutul revine la cel din versiunea aleasă. Starea actuală se păstrează în istoric. Publicarea, prețurile și SKU-ul nu se schimbă.')
                ->modalSubmitActionLabel('Restaurează')
                ->action(function (Revision $record, $livewire) {
                    abort_unless(Cms::canEdit(), 403);
                    app(RevisionService::class)->restore($record);
                    Notification::make()->success()->title('Versiune restaurată')->send();
                    self::refreshOwner($livewire);
                }),
            Action::make('approve')->label('Aprobă')->icon('heroicon-o-check')->color('success')
                ->visible(fn (Revision $record) => Cms::canEdit() && $record->kind === 'editorial_proposal' && $record->status === 'pending_review')
                ->requiresConfirmation()
                ->modalHeading('Aprobi propunerea?')
                ->modalDescription('Textul propus înlocuiește conținutul actual. Versiunea de dinainte (și originalul importat) rămân în istoric.')
                ->action(function (Revision $record, $livewire) {
                    abort_unless(Cms::canEdit(), 403);
                    app(RevisionService::class)->approve($record);
                    Notification::make()->success()->title('Propunere aprobată')->send();
                    self::refreshOwner($livewire);
                }),
            Action::make('reject')->modalSubmitActionLabel('Respinge')->label('Respinge')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (Revision $record) => Cms::canEdit() && $record->kind === 'editorial_proposal' && $record->status === 'pending_review')
                ->schema([TextInput::make('reason')->label('Motiv (opțional)')->maxLength(150)])
                ->modalHeading('Respingi propunerea?')
                ->action(function (Revision $record, array $data) {
                    abort_unless(Cms::canEdit(), 403);
                    app(RevisionService::class)->reject($record, null, $data['reason'] ?? null);
                    Notification::make()->success()->title('Propunere respinsă')->body('Conținutul a rămas neschimbat.')->send();
                }),
        ];
    }

    public static function subjectLabel(Revision $r): string
    {
        $subject = $r->revisable;
        $type = [CatalogItem::class => 'Model', Page::class => 'Pagină', Category::class => 'Categorie'][$r->revisable_type] ?? class_basename((string) $r->revisable_type);

        return $type.': '.($subject && method_exists($subject, 't') ? ($subject->t('title', 'ro') ?: '#'.$r->revisable_id) : '#'.$r->revisable_id);
    }

    /** after restore/approve the open edit form must show the new content */
    private static function refreshOwner(mixed $livewire): void
    {
        if ($livewire instanceof RelationManager) {
            $livewire->dispatch('cms-content-restored');
        }
    }
}
