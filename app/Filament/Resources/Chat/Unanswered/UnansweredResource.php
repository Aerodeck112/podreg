<?php

namespace App\Filament\Resources\Chat\Unanswered;

use App\Domain\Ops\Security\Audit;
use App\Filament\Resources\Chat\ApprovedAnswers\ApprovedAnswerResource;
use App\Models\Chat\Unanswered;
use App\Models\Faq;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** „Întrebări fără răspuns”: ce au întrebat vizitatorii și asistentul nu a avut sursă. Textul este salvat fără e-mail/telefon. */
class UnansweredResource extends Resource
{
    protected static ?string $model = Unanswered::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static string|\UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Întrebări fără răspuns';

    protected static ?string $modelLabel = 'întrebare fără răspuns';

    protected static ?string $pluralModelLabel = 'Întrebări fără răspuns';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'asistent/fara-raspuns';

    public const REASONS = ['no_source' => 'fără sursă publicată', 'unpublished' => 'despre ceva nepublicat', 'filtered' => 'răspuns oprit de filtru'];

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
        return Gate::allows('ai.manage');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $n = Unanswered::whereNull('resolved_at')->count();

            return $n > 0 ? (string) $n : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('times', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('item'))
            ->columns([
                TextColumn::make('question')->label('Întrebare')->wrap()->searchable()->grow()->extraCellAttributes(['style' => 'min-width:18rem']),
                TextColumn::make('times')->label('De câte ori')->sortable()->alignEnd(),
                TextColumn::make('locale')->label('Limbă')->badge()->formatStateUsing(fn ($state) => strtoupper((string) $state)),
                TextColumn::make('item_title')->label('Pe pagina modelului')->getStateUsing(fn (Unanswered $r) => $r->item?->t('title', 'ro'))->placeholder('—')->toggleable(),
                TextColumn::make('reason')->label('Motiv')->formatStateUsing(fn ($state) => self::REASONS[$state] ?? $state)->toggleable(),
                TextColumn::make('last_asked_at')->label('Ultima dată')->dateTime('d.m.Y H:i', (string) config('podreg.display_timezone'))->sortable(),
                TextColumn::make('resolved_at')->label('Rezolvată')->dateTime('d.m.Y', (string) config('podreg.display_timezone'))->placeholder('nu')->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('resolved_at')->label('Stare')->nullable()->placeholder('Toate')->trueLabel('Rezolvate')->falseLabel('Nerezolvate')->default(false),
                SelectFilter::make('locale')->label('Limbă')->options(['ro' => 'RO', 'en' => 'EN', 'fr' => 'FR', 'bg' => 'BG']),
            ])
            ->recordActions([
                Action::make('answer')->label('Scrie un răspuns')->icon('heroicon-o-pencil-square')
                    ->visible(fn (Unanswered $r) => $r->resolved_at === null)
                    ->modalHeading('Răspuns nou — intră ca propunere neaprobată')
                    ->modalDescription('Răspunsul se salvează în „Întrebări frecvente”, neaprobat și neafișat pe site. Asistentul îl folosește doar după ce îl aprobi din „Răspunsuri aprobate”.')
                    ->fillForm(fn (Unanswered $r) => ['question' => $r->question])
                    ->schema([
                        TextInput::make('question')->label('Întrebarea, formulată general')->required()->maxLength(300),
                        Textarea::make('answer')->label('Răspunsul')->required()->rows(5)->maxLength(1500)
                            ->helperText('Scrie doar ce este confirmat. Fără prețuri: asistentul le ia din serviciul de preț.'),
                    ])
                    ->modalSubmitActionLabel('Salvează propunerea')
                    ->action(function (Unanswered $r, array $data) {
                        abort_unless(Gate::allows('ai.manage'), 403);
                        $faq = Faq::create([
                            'question' => [$r->locale => trim($data['question'])],
                            'answer' => [$r->locale => '<p>'.e(trim($data['answer'])).'</p>'],
                            'subject_type' => $r->item?->getMorphClass(), 'subject_id' => $r->item?->id,
                            'position' => (int) Faq::max('position') + 1, 'is_active' => false, 'approved_for_ai' => false,
                        ]);
                        $r->update(['resolved_at' => now()]);
                        Audit::log('chat.answer.drafted', $faq);
                        Notification::make()->title('Propunere salvată, neaprobată.')->body('O aprobi din „Răspunsuri aprobate”.')->success()
                            ->actions([Action::make('open')->label('Deschide')->url(ApprovedAnswerResource::getUrl('index'))])->send();
                    }),
                Action::make('resolve')->label('Marchează rezolvată')->icon('heroicon-o-check')->color('gray')
                    ->visible(fn (Unanswered $r) => $r->resolved_at === null)
                    ->action(fn (Unanswered $r) => $r->update(['resolved_at' => now()])),
                Action::make('reopen')->label('Redeschide')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (Unanswered $r) => $r->resolved_at !== null)
                    ->action(fn (Unanswered $r) => $r->update(['resolved_at' => null])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUnanswered::route('/')];
    }
}
