<?php

namespace App\Filament\Resources\Crm\Offers;

use App\Domain\Offers\MoneyInput;
use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferEditor;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\Offer;
use App\Models\OfferCatalogEntry;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OfferResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'offers.view';

    public const EDIT = 'offers.edit';

    protected static ?string $model = Offer::class;

    protected static ?string $slug = 'crm/oferte';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Oferte';

    protected static ?string $modelLabel = 'ofertă';

    protected static ?string $pluralModelLabel = 'oferte';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

    /** Offers start from a request („Creează deviz"), never from an empty form. */
    public static function canCreate(): bool
    {
        return false;
    }

    /** A sent version is immutable: it can only be viewed, duplicated or continued as a new version. */
    public static function canEdit(Model $record): bool
    {
        return Gate::allows(static::EDIT) && ! $record->isLocked();
    }

    public static function canDelete(Model $record): bool
    {
        return Gate::allows(static::EDIT) && ! $record->isLocked();
    }

    public static function canSeeCost(): bool
    {
        return Gate::allows('offers.view_cost');
    }

    public static function form(Schema $schema): Schema
    {
        $money = fn (string $name, string $label) => TextInput::make($name)->label($label)->regex(MoneyInput::PATTERN)->validationMessages(['regex' => 'Sumă invalidă. '.MoneyInput::HELP])->maxLength(16);
        $percent = fn (string $name, string $label) => TextInput::make($name)->label($label)->regex('/^\d{1,3}([.,]\d{1,2})?$/')->suffix('%')->validationMessages(['regex' => 'Procent invalid (ex. 21 sau 5,5).']);

        return $schema->columns(1)->components([
            Section::make('Date generale')->columns(4)->schema([
                TextInput::make('title')->label('Titlul ofertei')->required()->maxLength(255)->columnSpan(2),
                Select::make('locale')->label('Limba documentelor')->options(Crm::LOCALES)->required()->helperText('PDF, DOCX, XLSX, e-mailul și pagina privată folosesc această limbă.'),
                Select::make('currency')->label('Monedă')->options(OfferEditor::CURRENCIES)->required()->helperText('Fără conversie automată: prețurile rămân cum le scrii.'),
                Select::make('vat_mode')->label('Regim TVA')->options(OfferEditor::VAT_MODES)->required()->live(),
                $percent('vat_rate', 'Cotă TVA')->visible(fn (Get $get) => $get('vat_mode') !== 'unknown')->helperText('Lasă gol dacă nu este confirmată; nu se presupune nicio cotă.'),
                DatePicker::make('valid_until')->label('Valabilă până la')->native(false)->displayFormat('d.m.Y'),
            ]),

            Section::make('Linii (detaliu financiar)')
                ->description('Valoarea liniei = cantitate × preț unitar, rotunjită la 2 zecimale. Opționalele nebifate apar în document, dar nu intră în total.')
                ->headerActions([
                    Action::make('addFromCatalog')->label('Adaugă din nomenclator')->icon('heroicon-o-queue-list')->color('gray')
                        ->schema([
                            Select::make('entry_ids')->label('Articole')->multiple()->searchable()->required()
                                ->options(fn () => OfferCatalogEntry::where('is_active', true)->orderBy('chapter')->orderBy('code')->get()
                                    ->mapWithKeys(fn ($e) => [$e->id => "[{$e->code}] ".Str::limit($e->description, 70).' — '.money($e->unit_price_minor, $e->currency, 'ro').'/'.($e->unit ?: 'buc')])->all()),
                        ])
                        ->action(function (array $data, Get $get, Set $set) {
                            $lines = $get('lines') ?? [];
                            $currency = $get('currency');
                            foreach (OfferCatalogEntry::whereIn('id', $data['entry_ids'])->orderBy('chapter')->orderBy('code')->get() as $e) {
                                if ($e->currency !== $currency) {
                                    Notification::make()->title("Articolul {$e->code} este în {$e->currency}, oferta în {$currency}: nu a fost adăugat (fără conversie automată).")->warning()->send();

                                    continue;
                                }
                                $lines[(string) Str::uuid()] = ['id' => null, 'chapter' => $e->chapter, 'code' => $e->code, 'description' => $e->description, 'unit' => $e->unit, 'qty' => '1',
                                    'unit_price' => MoneyInput::fromMinor($e->unit_price_minor), 'is_optional' => false, 'is_selected' => true]
                                    + (static::canSeeCost() ? ['cost' => MoneyInput::fromMinor($e->cost_minor)] : []);
                            }
                            $set('lines', $lines);
                        }),
                ])
                ->schema([
                    Repeater::make('lines')->label('Linii')->hiddenLabel()->addActionLabel('Adaugă linie')->reorderable()->cloneable()->collapsible()
                        ->itemLabel(fn (array $state) => trim(($state['code'] ?? '').' '.Str::limit((string) ($state['description'] ?? ''), 60)) ?: 'Linie nouă')
                        ->columns(12)->defaultItems(0)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('chapter')->label('Capitol')->maxLength(120)->columnSpan(2)->datalist(fn (Get $get) => collect($get('../../lines') ?? [])->pluck('chapter')->filter()->unique()->values()->all()),
                            TextInput::make('code')->label('Cod')->maxLength(40)->columnSpan(2),
                            TextInput::make('unit')->label('UM')->maxLength(30)->columnSpan(2),
                            TextInput::make('qty')->label('Cantitate')->required()->default('1')->regex('/^\d{1,9}([.,]\d{1,3})?$/')->validationMessages(['regex' => 'Cantitate invalidă (maximum 3 zecimale).'])->columnSpan(2),
                            $money('unit_price', 'Preț unitar')->required()->default('0')->columnSpan(2),
                            $money('cost', 'Cost intern / UM')->columnSpan(2)->visible(fn () => static::canSeeCost())->helperText('Vizibil doar rolurilor autorizate.'),
                            Textarea::make('description')->label('Descriere')->required()->rows(2)->columnSpan(8),
                            Toggle::make('is_optional')->label('Opțional')->live()->columnSpan(2)->inline(false),
                            Toggle::make('is_selected')->label('Inclus în total')->default(true)->visible(fn (Get $get) => (bool) $get('is_optional'))->columnSpan(2)->inline(false),
                        ]),
                ]),

            Section::make('Discount, transport, montaj și condiții')->columns(3)->collapsible()->schema([
                Select::make('discount_type')->label('Discount')->options(['none' => 'Fără discount', 'percent' => 'Procent din subtotal', 'amount' => 'Sumă fixă'])->default('none')->live()
                    ->helperText('Se aplică pe subtotalul liniilor, înainte de TVA.'),
                $percent('discount_percent', 'Procent discount')->visible(fn (Get $get) => $get('discount_type') === 'percent'),
                $money('discount_amount', 'Valoare discount')->visible(fn (Get $get) => $get('discount_type') === 'amount'),
                $money('transport_amount', 'Transport (sumă)')->helperText('Opțional. Se adaugă după discount, înainte de TVA.'),
                $money('assembly_amount', 'Montaj (sumă)'),
                TextInput::make('delivery_terms')->label('Condiții de livrare')->maxLength(255)->placeholder('ex. EXW Răstolița'),
                Textarea::make('transport_note')->label('Mențiuni transport')->rows(2),
                Textarea::make('assembly_note')->label('Mențiuni montaj')->rows(2),
                Textarea::make('payment_terms')->label('Condiții de plată')->rows(2),
                TagsInput::make('annexes')->label('Anexe')->placeholder('Adaugă o anexă și apasă Enter')->columnSpan(2),
                Textarea::make('notes')->label('Mențiuni (apar la finalul documentului)')->rows(2)->columnSpanFull(),
            ]),

            Section::make('Secțiuni de text')->description('Descriere generală, elemente constructive, delimitarea obiectului, condiții, valabilitate, mențiuni finale. Detaliul financiar și recapitularea se inserează după numărul de secțiuni indicat.')
                ->collapsible()->schema([
                    TextInput::make('financial_after')->label('Detaliul financiar apare după secțiunea nr.')->numeric()->minValue(0)->maxValue(20)->default(3)->maxWidth('xs'),
                    Repeater::make('sections')->label('Secțiuni')->hiddenLabel()->addActionLabel('Adaugă secțiune')->reorderable()->collapsible()->collapsed()
                        ->itemLabel(fn (array $state) => $state['title'] ?? 'Secțiune nouă')->defaultItems(0)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('title')->label('Titlu')->required()->maxLength(255),
                            Textarea::make('body')->label('Text')->rows(5),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('lead'))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Offer $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('number')->label('Număr')->searchable()->sortable()->weight('bold')->formatStateUsing(fn (Offer $record) => $record->number.' v'.$record->version_no),
                TextColumn::make('lead.name')->label('Client')->searchable()->description(fn (Offer $r) => $r->lead?->reference),
                TextColumn::make('title')->label('Titlu')->limit(40)->searchable()->toggleable(),
                TextColumn::make('type')->label('Tip')->formatStateUsing(fn ($state) => OfferBuilder::TYPES[$state] ?? $state)->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => OfferEditor::STATUSES[$state] ?? $state)->color(fn ($state) => Crm::OFFER_STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('total_minor')->label('Total')->state(fn (Offer $r) => $r->money('total')->format('ro', true))->alignEnd()->sortable(),
                TextColumn::make('client_response')->label('Răspuns client')->formatStateUsing(fn ($state) => ['interested' => 'Interesat', 'changes_requested' => 'Cere modificări'][$state] ?? $state)->placeholder('—')->toggleable(),
                TextColumn::make('sent_at')->label('Trimisă')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->placeholder('—')->sortable(),
                TextColumn::make('valid_until')->label('Valabilă până la')->date('d.m.Y')->placeholder('—')->sortable()->toggleable(),
                TextColumn::make('locale')->label('Limbă')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(OfferEditor::STATUSES)->multiple(),
                SelectFilter::make('type')->label('Tip')->options(OfferBuilder::TYPES),
                SelectFilter::make('locale')->label('Limbă')->options(Crm::LOCALES),
            ])
            ->recordActions([
                Action::make('open')->label('Deschide')->icon('heroicon-o-eye')->url(fn (Offer $record) => static::getUrl('view', ['record' => $record])),
                Action::make('editOffer')->label('Editează')->icon('heroicon-o-pencil')->visible(fn (Offer $record) => static::canEdit($record))->url(fn (Offer $record) => static::getUrl('edit', ['record' => $record])),
            ])
            ->emptyStateHeading('Nicio ofertă')
            ->emptyStateDescription('Ofertele se creează din fișa unei cereri, cu butonul „Creează deviz”.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOffers::route('/'),
            'view' => Pages\ViewOffer::route('/{record}'),
            'edit' => Pages\EditOffer::route('/{record}/editeaza'),
        ];
    }
}
