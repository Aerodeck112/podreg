<?php

namespace App\Filament\Resources\Chat\ApprovedAnswers;

use App\Domain\Chat\FaqImporter;
use App\Domain\Chat\Knowledge\Indexer;
use App\Domain\Ops\Security\Audit;
use App\Filament\Resources\Cms\Faqs\FaqResource;
use App\Models\Faq;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * „Răspunsuri aprobate”: aceleași înregistrări ca resursa „Întrebări frecvente” (nu le dublează). Aici se face doar
 * aprobarea/retragerea pentru asistent și importul propunerilor; textul se editează în resursa de conținut.
 */
class ApprovedAnswerResource extends Resource
{
    protected static ?string $model = Faq::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static string|\UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Răspunsuri aprobate';

    protected static ?string $modelLabel = 'răspuns';

    protected static ?string $pluralModelLabel = 'Răspunsuri pentru asistent';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'asistent/raspunsuri';

    public static function canAccess(): bool
    {
        return Gate::allows('ai.manage');
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('ai.manage');
    }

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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('approved_for_ai', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('subject')->orderBy('position'))
            ->columns([
                TextColumn::make('question_ro')->label('Întrebare')->getStateUsing(fn (Faq $r) => $r->t('question', 'ro', false) ?: collect((array) $r->question)->filter()->first())->wrap()->grow()->extraCellAttributes(['style' => 'min-width:24rem'])
                    ->description(fn (Faq $r) => str(Indexer::plain((string) ($r->t('answer', 'ro', false) ?: collect((array) $r->answer)->filter()->first())))->limit(180)->toString())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('question', 'like', '%'.$search.'%')),
                TextColumn::make('locales')->label('Limbi')->badge()->getStateUsing(fn (Faq $r) => array_map('strtoupper', array_keys(array_filter((array) $r->question, fn ($v) => filled($v))))),
                TextColumn::make('subject_label')->label('Model')->getStateUsing(fn (Faq $r) => $r->subject && method_exists($r->subject, 't') ? $r->subject->t('title', 'ro') : null)->placeholder('general')->toggleable(),
                TextColumn::make('topic')->label('Subiect')->placeholder('—')->toggleable(),
                IconColumn::make('approved_for_ai')->label('Aprobat')->boolean(),
                IconColumn::make('is_active')->label('Pe site')->boolean()->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('approved_for_ai')->label('Aprobate pentru asistent')->trueLabel('Doar aprobate')->falseLabel('Doar neaprobate'),
            ])
            ->recordActions([
                Action::make('approve')->label('Aprobă')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Faq $r) => ! $r->approved_for_ai)
                    ->requiresConfirmation()->modalHeading('Aprobi răspunsul pentru asistent?')
                    ->modalDescription(fn (Faq $r) => 'Asistentul va da acest răspuns vizitatorilor, cuvânt cu cuvânt: „'.str(Indexer::plain((string) $r->t('answer', 'ro', false)))->limit(400).'”')
                    ->modalSubmitActionLabel('Aprobă')
                    ->action(fn (Faq $r) => self::setApproved($r, true)),
                Action::make('withdraw')->label('Retrage')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Faq $r) => (bool) $r->approved_for_ai)
                    ->requiresConfirmation()->modalHeading('Retragi răspunsul din asistent?')
                    ->modalDescription('Asistentul încetează imediat să îl folosească. Textul rămâne în „Întrebări frecvente”.')
                    ->modalSubmitActionLabel('Retrage')
                    ->action(fn (Faq $r) => self::setApproved($r, false)),
                Action::make('edit')->label('Editează textul')->icon('heroicon-o-pencil-square')->color('gray')
                    ->url(fn (Faq $r) => FaqResource::getUrl('index', ['tableSearch' => str((string) $r->t('question', 'ro', false))->limit(40, '')->toString()]))
                    ->visible(fn () => FaqResource::canAccess()),
            ]);
    }

    public static function setApproved(Faq $faq, bool $approved): void
    {
        abort_unless(Gate::allows('ai.manage'), 403);
        $faq->update(['approved_for_ai' => $approved]); // observatorul reindexează/retrage în aceeași cerere
        Audit::log($approved ? 'chat.answer.approved' : 'chat.answer.withdrawn', $faq);
        Notification::make()->title($approved ? 'Răspuns aprobat: asistentul îl poate folosi de acum.' : 'Răspuns retras din asistent.')->success()->send();
    }

    /** @return Action[] */
    public static function headerActions(): array
    {
        return [
            Action::make('import')->label('Importă propunerile de întrebări')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => is_file(app(FaqImporter::class)->path()))
                ->requiresConfirmation()->modalHeading('Imporți propunerile de întrebări și răspunsuri?')
                ->modalDescription('Propunerile intră ca NEAPROBATE și neafișate pe site. Asistentul nu le folosește până când nu le aprobi, una câte una. Întrebările deja existente nu sunt atinse.')
                ->modalSubmitActionLabel('Importă')
                ->action(function () {
                    abort_unless(Gate::allows('ai.manage'), 403);
                    $r = app(FaqImporter::class)->import();
                    Audit::log('chat.answers.imported', null, null, $r);
                    Notification::make()->title("Importate: {$r['created']} propuneri neaprobate. Sărite (existau deja sau erau incomplete): {$r['skipped']}.")->success()->send();
                }),
            Action::make('faq')->label('Deschide „Întrebări frecvente”')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => FaqResource::getUrl('index'))->visible(fn () => FaqResource::canAccess()),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListApprovedAnswers::route('/')];
    }
}
