<?php

namespace App\Filament\Resources\Cms\Faqs;

use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsActions;
use App\Filament\Support\CmsResourceAccess;
use App\Models\CatalogItem;
use App\Models\Faq;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FaqResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Faq::class;

    protected static ?string $slug = 'cms/intrebari';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Întrebări frecvente';

    protected static ?string $modelLabel = 'întrebare';

    protected static ?string $pluralModelLabel = 'întrebări frecvente';

    protected static ?int $navigationSort = 60;

    public const OPTIONS = ['html' => ['answer']];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Translatable::make('question', 'Întrebare', fn (string $l) => TextInput::make($l)->maxLength(300), required: true),
            Translatable::make('answer', 'Răspuns', fn (string $l) => RichEditor::make($l)->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList']])->maxLength(20000), required: true),
            Translatable::editorOnly([
                TextInput::make('topic')->label('Temă')->maxLength(60)->placeholder('ex. livrare, preț, montaj')->datalist(fn () => Faq::query()->whereNotNull('topic')->distinct()->pluck('topic')->all()),
                Select::make('catalog_item_id')->label('Legată de modelul')->placeholder('Generală (toate paginile)')->searchable()
                    ->options(fn () => CatalogItem::all()->mapWithKeys(fn ($i) => [$i->id => (string) $i->t('title', 'ro')])->all()),
                Toggle::make('is_active')->label('Afișată pe site')->default(true)->inline(false),
                Toggle::make('approved_for_ai')->label('Aprobată pentru asistentul AI')->inline(false)
                    ->helperText('Asistentul răspunde clienților doar din întrebările aprobate aici. Bifează numai răspunsuri verificate.'),
            ], 2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('position', fn () => Cms::canEdit())
            ->defaultSort('position')
            ->columns([
                TextColumn::make('question')->label('Întrebare')->state(fn (Faq $r) => $r->t('question', 'ro'))->wrap()->weight('medium')
                    ->description(fn (Faq $r) => $r->topic)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('question', 'like', "%{$search}%")->orWhere('answer', 'like', "%{$search}%"))),
                TextColumn::make('langs')->label('Traduceri')->badge()->state(fn (Faq $r) => array_map('strtoupper', array_keys(array_filter((array) $r->question)))),
                IconColumn::make('is_active')->label('Pe site')->boolean(),
                IconColumn::make('approved_for_ai')->label('Asistent AI')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('approved_for_ai')->label('Aprobate pentru asistentul AI'),
                TernaryFilter::make('is_active')->label('Afișate pe site'),
            ])
            ->recordActions([
                CmsActions::edit(Faq::class, self::OPTIONS, fn (array $data) => self::subject($data))
                    ->mutateRecordDataUsing(fn (array $data, Faq $record) => $data + ['catalog_item_id' => $record->subject_type ? $record->subject_id : null]),
                CmsActions::delete('Ștergi întrebarea?'),
            ])
            ->emptyStateHeading('Nicio întrebare încă')
            ->stackedOnMobile();
    }

    public static function subject(array $data, ?Faq $record = null): array
    {
        $itemId = $data['catalog_item_id'] ?? null;
        unset($data['catalog_item_id']);
        $data['subject_type'] = $itemId ? (new CatalogItem)->getMorphClass() : null;
        $data['subject_id'] = $itemId ?: null;
        if (! $record) {
            $data['position'] = ((int) Faq::max('position')) + 1;
        }

        return $data;
    }

    public static function headerActions(): array
    {
        return [CmsActions::create(Faq::class, 'Adaugă întrebare', self::OPTIONS, fn (array $data) => self::subject($data))];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageFaqs::route('/')];
    }
}
