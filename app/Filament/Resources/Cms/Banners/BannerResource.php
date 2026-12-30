<?php

namespace App\Filament\Resources\Cms\Banners;

use App\Filament\Forms\MediaField;
use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsActions;
use App\Filament\Support\CmsResourceAccess;
use App\Models\Banner;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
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

class BannerResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Banner::class;

    protected static ?string $slug = 'cms/bannere';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Bannere';

    protected static ?string $modelLabel = 'banner';

    protected static ?string $pluralModelLabel = 'bannere';

    protected static ?int $navigationSort = 75;

    public const PLACEMENTS = ['top_bar' => 'Bară de anunț (sus)', 'home' => 'Prima pagină', 'category' => 'Pagini de categorie', 'model' => 'Pagini de model'];

    public const STYLES = ['info' => 'Discret', 'accent' => 'Evidențiat', 'campaign' => 'Campanie'];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Translatable::editorOnly([
                Select::make('placement')->label('Unde apare')->options(self::PLACEMENTS)->required()->default('top_bar')->selectablePlaceholder(false),
                Select::make('style')->label('Stil')->options(self::STYLES)->required()->default('info')->selectablePlaceholder(false),
                DateTimePicker::make('starts_at')->label('De la')->seconds(false)->timezone(config('podreg.display_timezone')),
                DateTimePicker::make('ends_at')->label('Până la')->seconds(false)->timezone(config('podreg.display_timezone'))->after('starts_at'),
                MediaField::make('media_id', 'Imagine', MediaField::IMAGES, multiple: false)->columnSpanFull(),
            ], 2),
            Translatable::make('title', 'Titlu', fn (string $l) => TextInput::make($l)->maxLength(190), required: true),
            Translatable::make('text', 'Text', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(600)),
            Translatable::make('link_label', 'Textul linkului', fn (string $l) => TextInput::make($l)->maxLength(80)),
            Translatable::make('link_url', 'Adresa linkului', fn (string $l) => TextInput::make($l)->maxLength(500)->placeholder('/tiny-house-22/')),
            Translatable::editorOnly([
                CheckboxList::make('published_locales')->label('Limbi în care apare')->options(Cms::locales())->columns(4)
                    ->helperText('Bannerul apare într-o limbă doar dacă are titlu în limba respectivă.'),
                Toggle::make('is_active')->label('Activ'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('position', fn () => Cms::canEdit())
            ->defaultSort('position')
            ->columns([
                TextColumn::make('title')->label('Banner')->state(fn (Banner $r) => $r->t('title', 'ro'))->weight('medium')->wrap()
                    ->description(fn (Banner $r) => self::PLACEMENTS[$r->placement] ?? $r->placement),
                TextColumn::make('window')->label('Perioadă')->state(fn (Banner $r) => ($r->starts_at?->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i') ?? 'acum')
                    .' → '.($r->ends_at?->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i') ?? 'nelimitat')),
                TextColumn::make('published_locales')->label('Limbi')->badge()->state(fn (Banner $r) => array_map('strtoupper', $r->published_locales ?? []))->placeholder('—'),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->recordActions([
                CmsActions::edit(Banner::class, [], fn (array $data) => self::guard($data))
                    ->mutateRecordDataUsing(fn (array $data) => ['media_id' => MediaField::state($data['media_id'] ?? null)] + $data),
                CmsActions::delete('Ștergi bannerul?'),
            ])
            ->emptyStateHeading('Niciun banner')
            ->stackedOnMobile();
    }

    /** never show a banner in a language without a title */
    public static function guard(array $data): array
    {
        $data['media_id'] = MediaField::id($data['media_id'] ?? null);
        $data['published_locales'] = array_values(array_intersect(array_keys(Cms::locales()), (array) ($data['published_locales'] ?? [])));
        foreach ($data['published_locales'] as $locale) {
            if (blank($data['title'][$locale] ?? null)) {
                throw ValidationException::withMessages(['mountedActions.0.data.published_locales' => 'Lipsește titlul în '.Cms::locales()[$locale].'. Nu publicăm traduceri incomplete.']);
            }
        }

        return $data;
    }

    public static function headerActions(): array
    {
        return [CmsActions::create(Banner::class, 'Adaugă banner', [], fn (array $data) => self::guard($data))];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageBanners::route('/')];
    }
}
