<?php

namespace App\Filament\Resources\Cms\Categories;

use App\Filament\Forms\BlockBuilder;
use App\Filament\Forms\MediaField;
use App\Filament\Forms\SeoFields;
use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsResourceAccess;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Category::class;

    protected static ?string $slug = 'cms/categorii';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Categorii';

    protected static ?string $modelLabel = 'categorie';

    protected static ?string $pluralModelLabel = 'categorii';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Translatable::editorOnly([
                Select::make('parent_id')->label('Categorie părinte')
                    ->options(fn (?Category $record) => Category::query()->when($record, fn ($q) => $q->whereKeyNot($record->id))->orderBy('position')->get()
                        ->mapWithKeys(fn (Category $c) => [$c->id => (string) $c->t('title', 'ro')])->all())
                    ->placeholder('Niciuna (categorie principală)'),
                MediaField::make('cover', 'Imagine de copertă', MediaField::IMAGES, multiple: false),
            ], 2),
            Translatable::make('title', 'Titlu', fn (string $l) => TextInput::make($l)->maxLength(190), required: true),
            Translatable::make('slug', 'Adresă (slug)', fn (string $l) => TextInput::make($l)->maxLength(160)->placeholder('se completează singură din titlu'),
                helperText: 'Slug-ul în română păstrează adresa de pe site-ul vechi. Nu-l schimba fără redirect.'),
            Translatable::make('summary', 'Rezumat', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(600)),
            Section::make('Conținut')->schema([BlockBuilder::make('blocks')])->compact()->collapsible(),
            SeoFields::make()->collapsed(),
            View::make('filament.cms.autosave')->visible(fn (?Category $record) => (bool) $record?->exists),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('position', fn () => Cms::canEdit())
            ->defaultSort('position')
            ->columns([
                TextColumn::make('title')->label('Categorie')->state(fn (Category $r) => $r->t('title', 'ro'))->weight('medium')->wrap()
                    ->description(fn (Category $r) => '/'.trim((string) $r->t('slug', 'ro'), '/').'/'),
                TextColumn::make('items_count')->label('Modele')->counts('items'),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => ['draft' => 'Ciornă', 'published' => 'Publicată', 'archived' => 'Arhivată'][$state] ?? $state)
                    ->color(fn (string $state) => ['published' => 'success', 'archived' => 'gray'][$state] ?? 'warning'),
                TextColumn::make('published_locales')->label('Limbi')->badge()
                    ->state(fn (Category $r) => $r->status === 'published' ? array_map('strtoupper', $r->published_locales ?? []) : [])->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()->label(fn () => Cms::canEdit() ? 'Editează' : 'Traduce'),
                DeleteAction::make()->visible(fn (Model $record) => self::canDelete($record) && ! (method_exists($record, 'trashed') && $record->trashed()))->label('Șterge')->modalHeading('Ștergi categoria?')
                    ->modalDescription('Modelele din categorie rămân, dar fără categorie.'),
            ])
            ->stackedOnMobile();
    }

    /** a category with models cannot be deleted by mistake */
    public static function canDelete(Model $record): bool
    {
        return Cms::canEdit() && Cms::canDelete() && ! $record->items()->exists();
    }

    public static function getRelations(): array
    {
        return [RevisionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/adauga'),
            'edit' => Pages\EditCategory::route('/{record}/editeaza'),
        ];
    }
}
