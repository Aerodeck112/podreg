<?php

namespace App\Filament\Resources\Crm\Catalog;

use App\Domain\Offers\MoneyInput;
use App\Domain\Offers\OfferEditor;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\OfferCatalogEntry;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

/** Nomenclator: reusable offer lines (articles) with their unit price and, for authorised roles, internal cost. */
class CatalogEntryResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'offers.view';

    public const EDIT = 'offers.edit';

    protected static ?string $model = OfferCatalogEntry::class;

    protected static ?string $slug = 'crm/nomenclator';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Nomenclator oferte';

    protected static ?string $modelLabel = 'articol';

    protected static ?string $pluralModelLabel = 'articole de ofertă';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 50;

    public static function canSeeCost(): bool
    {
        return Gate::allows('offers.view_cost');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label('Cod')->required()->maxLength(40)->unique(ignoreRecord: true),
            TextInput::make('chapter')->label('Capitol')->maxLength(120)->datalist(fn () => OfferCatalogEntry::query()->whereNotNull('chapter')->distinct()->orderBy('chapter')->pluck('chapter')->all()),
            Textarea::make('description')->label('Descriere')->required()->rows(3)->columnSpanFull(),
            TextInput::make('unit')->label('UM')->maxLength(30)->placeholder('buc, m², set'),
            Select::make('currency')->label('Monedă')->options(OfferEditor::CURRENCIES)->required()->default('EUR'),
            TextInput::make('unit_price')->label('Preț unitar')->required()->regex(MoneyInput::PATTERN)->helperText(MoneyInput::HELP),
            TextInput::make('cost')->label('Cost intern / UM')->regex(MoneyInput::PATTERN)->visible(fn () => static::canSeeCost())->helperText('Vizibil doar rolurilor autorizate; nu apare în documentele pentru client.'),
            Toggle::make('is_active')->label('Activ')->default(true),
        ]);
    }

    /** Form (decimal text) → storage (minor units). The cost is written only by roles allowed to see it. */
    public static function toStorage(array $data): array
    {
        $data['unit_price_minor'] = MoneyInput::toMinor($data['unit_price'] ?? '0', 'unit_price', false);
        if (static::canSeeCost() && array_key_exists('cost', $data)) {
            $data['cost_minor'] = MoneyInput::toMinor($data['cost'], 'cost');
        }
        unset($data['unit_price'], $data['cost'], $data['cost_minor_hidden']);

        return $data;
    }

    public static function toForm(array $data, ?OfferCatalogEntry $record = null): array
    {
        $data['unit_price'] = MoneyInput::fromMinor((int) ($data['unit_price_minor'] ?? 0));
        if (static::canSeeCost()) {
            $data['cost'] = MoneyInput::fromMinor($record?->cost_minor);
        }
        unset($data['cost_minor']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('Cod')->searchable()->sortable()->weight('bold'),
                TextColumn::make('chapter')->label('Capitol')->searchable()->sortable()->placeholder('—'),
                TextColumn::make('description')->label('Descriere')->searchable()->limit(70)->wrap(),
                TextColumn::make('unit')->label('UM'),
                TextColumn::make('unit_price_minor')->label('Preț unitar')->state(fn (OfferCatalogEntry $r) => money($r->unit_price_minor, $r->currency, 'ro'))->alignEnd()->sortable(),
                TextColumn::make('internal_cost')->label('Cost intern')->state(fn (OfferCatalogEntry $r) => $r->cost_minor === null ? null : money($r->cost_minor, $r->currency, 'ro'))
                    ->placeholder('—')->alignEnd()->visible(fn () => static::canSeeCost()),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->filters([
                SelectFilter::make('chapter')->label('Capitol')->options(fn () => OfferCatalogEntry::query()->whereNotNull('chapter')->distinct()->orderBy('chapter')->pluck('chapter', 'chapter')->all()),
                TernaryFilter::make('is_active')->label('Activ'),
            ])
            ->recordActions([
                EditAction::make()->label('Editează')
                    ->mutateRecordDataUsing(fn (array $data, OfferCatalogEntry $record) => static::toForm($data, $record))
                    ->mutateDataUsing(fn (array $data) => static::toStorage($data)),
                DeleteAction::make()->label('Șterge')->modalDescription('Ofertele existente nu sunt afectate: liniile lor sunt copii independente.'),
            ])
            ->emptyStateHeading('Nomenclatorul este gol')
            ->emptyStateDescription('Adaugă articolele folosite des în oferte; le inserezi apoi cu „Adaugă din nomenclator”.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCatalogEntries::route('/')];
    }
}
