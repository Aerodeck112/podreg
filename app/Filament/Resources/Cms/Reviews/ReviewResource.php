<?php

namespace App\Filament\Resources\Cms\Reviews;

use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsActions;
use App\Filament\Support\CmsResourceAccess;
use App\Models\CatalogItem;
use App\Models\Review;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/** Client reviews. No numeric rating; a review can be approved only with a link to its authentic source. */
class ReviewResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Review::class;

    protected static ?string $slug = 'cms/recenzii';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Recenzii';

    protected static ?string $modelLabel = 'recenzie';

    protected static ?string $pluralModelLabel = 'recenzii';

    protected static ?int $navigationSort = 70;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Translatable::editorOnly([
                TextInput::make('author_name')->label('Autor')->required()->maxLength(160)
                    ->helperText('Numele așa cum apare în sursa publică.'),
                DatePicker::make('reviewed_on')->label('Data recenziei')->maxDate(now()),
                TextInput::make('source_url')->label('Link către sursă')->url()->maxLength(1000)->columnSpanFull()
                    ->helperText('Pagina publică unde poate fi verificată recenzia (Google, Facebook…). Fără link, recenzia nu poate fi aprobată.'),
                Select::make('catalog_item_id')->label('Despre modelul')->placeholder('Generală')->searchable()
                    ->options(fn () => CatalogItem::all()->mapWithKeys(fn ($i) => [$i->id => (string) $i->t('title', 'ro')])->all()),
                Toggle::make('is_approved')->label('Aprobată pentru site')->inline(false),
            ], 2),
            Translatable::make('body', 'Textul recenziei', fn (string $l) => Textarea::make($l)->rows(4)->maxLength(3000), required: true,
                helperText: 'Textul exact al clientului. Traducerile trebuie să fie fidele; nu adăuga stele sau note.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('author_name')->label('Autor')->weight('medium')->searchable()
                    ->description(fn (Review $r) => str((string) $r->t('body', 'ro'))->limit(90)),
                TextColumn::make('source_url')->label('Sursă')->formatStateUsing(fn (?string $state) => $state ? parse_url($state, PHP_URL_HOST) : null)
                    ->url(fn (Review $r) => $r->source_url, shouldOpenInNewTab: true)->placeholder('LIPSEȘTE')->color(fn (?string $state) => $state ? null : 'danger'),
                TextColumn::make('reviewed_on')->label('Data')->date('d.m.Y')->placeholder('—'),
                IconColumn::make('is_approved')->label('Aprobată')->boolean(),
            ])
            ->recordActions([
                CmsActions::edit(Review::class, [], fn (array $data) => self::guard($data)),
                CmsActions::delete('Ștergi recenzia?'),
            ])
            ->emptyStateHeading('Nicio recenzie încă')
            ->emptyStateDescription('Adaugă doar recenzii reale, cu link către sursa lor.')
            ->stackedOnMobile();
    }

    /** authentic source is mandatory for approval */
    public static function guard(array $data): array
    {
        if (! empty($data['is_approved']) && blank($data['source_url'] ?? null)) {
            throw ValidationException::withMessages(['mountedActions.0.data.source_url' => 'Pentru aprobare este nevoie de linkul către sursa recenziei.']);
        }

        return $data;
    }

    public static function headerActions(): array
    {
        return [CmsActions::create(Review::class, 'Adaugă recenzie', [], fn (array $data) => self::guard($data))];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageReviews::route('/')];
    }
}
