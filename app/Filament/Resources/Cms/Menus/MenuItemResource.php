<?php

namespace App\Filament\Resources\Cms\Menus;

use App\Domain\Cms\HtmlSanitizer;
use App\Filament\Forms\Translatable;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsActions;
use App\Filament\Support\CmsResourceAccess;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Relations\Relation;

class MenuItemResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = MenuItem::class;

    protected static ?string $slug = 'cms/meniuri';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bars-3';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Meniuri';

    protected static ?string $modelLabel = 'element de meniu';

    protected static ?string $pluralModelLabel = 'meniuri';

    protected static ?int $navigationSort = 40;

    public const MENUS = ['main' => 'Meniul principal', 'footer' => 'Subsol', 'legal' => 'Linkuri legale'];

    public const LINK_TYPES = ['url' => 'Adresă scrisă de mână', 'page' => 'Pagină', 'category' => 'Categorie', 'item' => 'Model'];

    private const LINKABLES = ['page' => Page::class, 'category' => Category::class, 'item' => CatalogItem::class];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Translatable::editorOnly([
                Select::make('menu')->label('Meniu')->options(self::MENUS)->required()->live()->selectablePlaceholder(false),
                Select::make('parent_id')->label('Sub elementul')->placeholder('Niciunul (nivel principal)')
                    ->options(fn (Get $get, ?MenuItem $record) => MenuItem::where('menu', $get('menu'))->whereNull('parent_id')
                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))->orderBy('position')->get()
                        ->mapWithKeys(fn (MenuItem $m) => [$m->id => (string) $m->t('label', 'ro')])->all()),
                Select::make('link_type')->label('Duce către')->options(self::LINK_TYPES)->required()->default('url')->live()->selectablePlaceholder(false),
                Select::make('link_id')->label('Alege')->searchable()->required()
                    ->visible(fn (Get $get) => in_array($get('link_type'), ['page', 'category', 'item'], true))
                    ->options(fn (Get $get) => match ($get('link_type')) {
                        'page' => Page::all()->mapWithKeys(fn ($p) => [$p->id => (string) $p->t('title', 'ro')])->all(),
                        'category' => Category::orderBy('position')->get()->mapWithKeys(fn ($c) => [$c->id => (string) $c->t('title', 'ro')])->all(),
                        'item' => CatalogItem::all()->mapWithKeys(fn ($i) => [$i->id => (string) $i->t('title', 'ro')])->all(),
                        default => [],
                    })
                    ->helperText('Adresa se actualizează singură dacă pagina își schimbă slug-ul; în limbile nepublicate elementul nu apare.'),
                Toggle::make('is_active')->label('Activ')->default(true)->inline(false),
            ], 2),
            Translatable::make('label', 'Text afișat', fn (string $l) => TextInput::make($l)->maxLength(80), required: true),
            Translatable::make('url', 'Adresă', fn (string $l) => TextInput::make($l)->maxLength(300)->placeholder('/contact/')
                ->visible(fn (Get $get) => $get('link_type') === 'url'),
                helperText: 'Cale de pe site (ex. /contact/) sau adresă completă (https://…).'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('position', fn () => Cms::canEdit())
            ->defaultSort('position')
            ->defaultGroup('menu')
            ->groups([Group::make('menu')->label('Meniu')->getTitleFromRecordUsing(fn (MenuItem $r) => self::MENUS[$r->menu] ?? $r->menu)->collapsible()])
            ->columns([
                TextColumn::make('label')->label('Element')->state(fn (MenuItem $r) => ($r->parent_id ? '— ' : '').$r->t('label', 'ro'))->weight('medium')
                    ->description(fn (MenuItem $r) => self::target($r)),
                TextColumn::make('langs')->label('Traduceri')->badge()->state(fn (MenuItem $r) => array_map('strtoupper', array_keys(array_filter((array) $r->label)))),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->filters([SelectFilter::make('menu')->label('Meniu')->options(self::MENUS)])
            ->recordActions([
                CmsActions::edit(MenuItem::class, [], fn (array $data, $record = null) => self::link($data, $record))
                    ->mutateRecordDataUsing(fn (array $data, MenuItem $record) => $data + [
                        'link_type' => array_search($record->linkable_type ? (Relation::getMorphedModel($record->linkable_type) ?? $record->linkable_type) : null, self::LINKABLES, true) ?: 'url',
                        'link_id' => $record->linkable_id,
                    ]),
                CmsActions::delete('Ștergi elementul de meniu?'),
            ])
            ->emptyStateHeading('Meniul este gol')
            ->emptyStateDescription('Adaugă elementele meniului principal, ale subsolului și linkurile legale.')
            ->stackedOnMobile();
    }

    /** form link_type/link_id → linkable morph + url */
    public static function link(array $data, ?MenuItem $record = null): array
    {
        $type = $data['link_type'] ?? 'url';
        if (isset(self::LINKABLES[$type]) && filled($data['link_id'] ?? null)) {
            $data['linkable_type'] = (new (self::LINKABLES[$type]))->getMorphClass();
            $data['linkable_id'] = (int) $data['link_id'];
            $data['url'] = null;
        } else {
            $data['linkable_type'] = null;
            $data['linkable_id'] = null;
            foreach ((array) ($data['url'] ?? []) as $locale => $url) {
                $data['url'][$locale] = HtmlSanitizer::safeUrl($url, allowMail: true);
            }
            $data['url'] = array_filter((array) ($data['url'] ?? [])) ?: null;
        }
        unset($data['link_type'], $data['link_id']);
        if (! $record) {
            $data['position'] = ((int) MenuItem::where('menu', $data['menu'] ?? 'main')->max('position')) + 1;
        }

        return $data;
    }

    public static function target(MenuItem $r): string
    {
        if ($r->linkable_type && $r->linkable) {
            return '→ '.($r->linkable->t('title', 'ro') ?? '#'.$r->linkable_id);
        }

        return (string) ($r->t('url', 'ro') ?? 'fără adresă');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMenuItems::route('/')];
    }

    public static function headerActions(): array
    {
        return [CmsActions::create(MenuItem::class, 'Adaugă element', [], fn (array $data) => self::link($data))];
    }
}
