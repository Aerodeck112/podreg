<?php

namespace App\Filament\Resources\Cms\Pages;

use App\Filament\Forms\BlockBuilder;
use App\Filament\Forms\SeoFields;
use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsResourceAccess;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PageResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Page::class;

    protected static ?string $slug = 'cms/pagini';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Pagini';

    protected static ?string $modelLabel = 'pagină';

    protected static ?string $pluralModelLabel = 'pagini';

    protected static ?int $navigationSort = 20;

    public const TEMPLATES = [
        'free' => 'Pagină liberă', 'case_study' => 'Studiu de caz', 'article' => 'Articol', 'campaign' => 'Campanie',
        'country' => 'Pagină de țară', 'form' => 'Pagină cu formular', 'legal' => 'Pagină legală', 'home' => 'Prima pagină',
    ];

    public const STATUSES = ['draft' => 'Ciornă', 'published' => 'Publicată', 'archived' => 'Arhivată'];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Translatable::editorOnly([
                Select::make('template')->label('Șablon')->options(self::TEMPLATES)->required()->default('free')->selectablePlaceholder(false),
                TextInput::make('code')->label('Cod intern')->maxLength(80)->unique(ignoreRecord: true)
                    ->helperText('Gol = se generează din titlu. Paginile de sistem (ex. „despre-noi”, „proces”) își păstrează codul.')
                    ->disabled(fn (?Page $record) => filled($record?->source_key)),
                DateTimePicker::make('publish_at')->label('Apare pe site începând cu')->seconds(false)->timezone(config('podreg.display_timezone'))
                    ->helperText('Gol = imediat după publicare.'),
            ], 3),
            Translatable::make('title', 'Titlu', fn (string $l) => TextInput::make($l)->maxLength(190), required: true),
            Translatable::make('slug', 'Adresă (slug)', fn (string $l) => TextInput::make($l)->maxLength(160)->placeholder('se completează singură din titlu'),
                helperText: 'Adresele paginilor existente nu se schimbă fără redirect.'),
            Translatable::make('summary', 'Rezumat', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(500)),
            Section::make('Conținut')->schema([BlockBuilder::make('blocks')])->compact(),
            SeoFields::make()->collapsed(),
            View::make('filament.cms.autosave')->visible(fn (?Page $record) => (bool) $record?->exists),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Pagină')->state(fn (Page $r) => $r->t('title', 'ro') ?: '(fără titlu)')->weight('medium')->wrap()
                    ->description(fn (Page $r) => '/'.trim((string) $r->t('slug', 'ro'), '/').'/')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))),
                TextColumn::make('template')->label('Șablon')->formatStateUsing(fn (string $state) => self::TEMPLATES[$state] ?? $state)->toggleable(),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['published' => 'success', 'archived' => 'gray'][$state] ?? 'warning'),
                TextColumn::make('published_locales')->label('Limbi')->badge()
                    ->state(fn (Page $r) => $r->status === 'published' ? array_map('strtoupper', $r->published_locales ?? []) : [])->placeholder('—'),
                TextColumn::make('updated_at')->label('Modificată')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('template')->label('Șablon')->options(self::TEMPLATES),
                SelectFilter::make('status')->label('Stare')->options(self::STATUSES),
                TrashedFilter::make()->label('Șterse'),
            ])
            ->recordActions([
                EditAction::make()->label(fn () => Cms::canEdit() ? 'Editează' : 'Traduce'),
                Action::make('preview')->label('Previzualizare')->icon('heroicon-o-eye')->color('gray')
                    ->url(fn (Page $record) => self::getUrl('preview', ['record' => $record])),
                DeleteAction::make()->visible(fn (Model $record) => self::canDelete($record) && ! (method_exists($record, 'trashed') && $record->trashed()))->label('Șterge')->modalHeading('Ștergi pagina?')->modalDescription('O poți recupera din filtrul „Șterse”.'),
            ])
            ->emptyStateHeading('Nicio pagină încă')
            ->stackedOnMobile();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [RevisionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPages::route('/'),
            'create' => Pages\CreatePage::route('/adauga'),
            'edit' => Pages\EditPage::route('/{record}/editeaza'),
            'preview' => Pages\PreviewPage::route('/{record}/previzualizare'),
        ];
    }
}
