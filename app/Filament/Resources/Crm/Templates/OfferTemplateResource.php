<?php

namespace App\Filament\Resources\Crm\Templates;

use App\Domain\Offers\OfferBuilder;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\OfferTemplate;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Offer templates (per model or general). They are created from an existing offer with „Salvează ca șablon". */
class OfferTemplateResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'offers.view';

    public const EDIT = 'offers.edit';

    protected static ?string $model = OfferTemplate::class;

    protected static ?string $slug = 'crm/sabloane-oferta';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bookmark';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Șabloane de ofertă';

    protected static ?string $modelLabel = 'șablon de ofertă';

    protected static ?string $pluralModelLabel = 'șabloane de ofertă';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 51;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nume')->required()->maxLength(190),
            Select::make('catalog_item_id')->label('Model')->options(fn () => Crm::modelOptions())->searchable()->placeholder('General (orice model)')
                ->helperText('Șablonul unui model este preselectat la „Creează deviz” pentru cererile acelui model.'),
            Select::make('locale')->label('Limbă')->options(Crm::LOCALES)->required(),
            Toggle::make('is_active')->label('Activ'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('item'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable()->sortable()->weight('bold'),
                TextColumn::make('item.code')->label('Model')->formatStateUsing(fn (OfferTemplate $record) => $record->item?->t('title', 'ro'))->placeholder('General'),
                TextColumn::make('type')->label('Tip')->formatStateUsing(fn ($state) => OfferBuilder::TYPES[$state] ?? $state),
                TextColumn::make('locale')->label('Limbă'),
                TextColumn::make('lines')->label('Linii')->state(fn (OfferTemplate $r) => count((array) $r->items)),
                TextColumn::make('sections_count')->label('Secțiuni')->state(fn (OfferTemplate $r) => count((array) $r->sections)),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                TextColumn::make('updated_at')->label('Actualizat')->date('d.m.Y')->sortable(),
            ])
            ->recordActions([
                EditAction::make()->label('Editează'),
                DeleteAction::make()->label('Șterge')->modalDescription('Ofertele create din acest șablon nu sunt afectate.'),
            ])
            ->emptyStateHeading('Niciun șablon')
            ->emptyStateDescription('Deschide o ofertă bine pusă la punct și alege „Mai multe → Salvează ca șablon”.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageOfferTemplates::route('/')];
    }
}
