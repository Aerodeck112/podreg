<?php

namespace App\Filament\Resources\Cms\CatalogItems\Schemas;

use App\Domain\Cms\PriceWorkflow;
use App\Enums\ConstructionType;
use App\Enums\DeliveryStage;
use App\Filament\Forms\BlockBuilder;
use App\Filament\Forms\HtmlField;
use App\Filament\Support\Cms;
use App\Filament\Forms\MediaField;
use App\Filament\Forms\SeoFields;
use App\Filament\Forms\Translatable;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Package;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/** The model form, defined once as steps: a wizard when adding, tabs when editing. */
final class CatalogItemForm
{
    public const TEMPLATES = [
        'premium_project' => 'Proiect premium (casă / cabană realizată)',
        'kit' => 'Kit pentru automontaj',
        'finished_product' => 'Produs finit (cu SKU)',
        'case_study' => 'Studiu de caz',
        'free' => 'Pagină liberă',
    ];

    public const PRICE_DISPLAY = [
        'public' => 'Preț public pe site (apare doar după aprobarea unui administrator)',
        'email_only' => 'Doar prin e-mail (clientul primește suma în deviz, nu apare pe site)',
        'none' => 'Necesită ofertă (fără preț afișat)',
    ];

    public const COUNTRIES = [
        'RO' => 'România', 'FR' => 'Franța', 'DE' => 'Germania', 'AT' => 'Austria', 'BE' => 'Belgia', 'CH' => 'Elveția', 'IT' => 'Italia',
        'ES' => 'Spania', 'NL' => 'Țările de Jos', 'LU' => 'Luxemburg', 'GB' => 'Marea Britanie', 'IE' => 'Irlanda', 'BG' => 'Bulgaria',
        'HU' => 'Ungaria', 'RS' => 'Serbia', 'MD' => 'Republica Moldova', 'GR' => 'Grecia', 'PT' => 'Portugalia', 'SE' => 'Suedia', 'NO' => 'Norvegia', 'DK' => 'Danemarca',
    ];

    /** category code → sensible construction type when the editor picks the category first */
    private const CATEGORY_DEFAULTS = ['cabane-case' => 'cabin', 'casute' => 'garden_house', 'scari' => 'stairs', 'terase-foisoare' => 'terrace'];

    /**
     * @return array<string, array{label:string, icon:string, description:string, schema:array}>
     */
    public static function steps(bool $creating): array
    {
        return [
            'tip' => ['label' => 'Tip și categorie', 'icon' => 'heroicon-o-squares-2x2', 'description' => 'Ce adaugi și unde apare', 'schema' => self::typeStep()],
            'media' => ['label' => 'Fotografii și video', 'icon' => 'heroicon-o-photo', 'description' => 'Trage fișierele aici', 'schema' => self::mediaStep($creating)],
            'date' => ['label' => 'Date tehnice', 'icon' => 'heroicon-o-clipboard-document-list', 'description' => 'Doar ce știi sigur', 'schema' => self::specsStep()],
            'descriere' => ['label' => 'Descriere', 'icon' => 'heroicon-o-document-text', 'description' => 'Text și blocuri', 'schema' => self::contentStep()],
            'cost' => ['label' => 'Cost și opțiuni', 'icon' => 'heroicon-o-banknotes', 'description' => 'Preț și variante', 'schema' => self::costStep($creating)],
            'seo' => ['label' => 'SEO și programare', 'icon' => 'heroicon-o-magnifying-glass', 'description' => 'Opțional', 'schema' => self::seoStep($creating)],
        ];
    }

    private static function typeStep(): array
    {
        return [
            Translatable::editorOnly([
                Radio::make('template')->label('Șablon')->options(self::TEMPLATES)->required()->default('premium_project')->live()
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        $set('delivery_stage', match ($state) {
                            'kit' => DeliveryStage::Kit->value, 'finished_product' => DeliveryStage::FinishedProduct->value, default => DeliveryStage::ExecutedProject->value,
                        });
                    })->columnSpanFull(),
                Select::make('category_id')->label('Categorie')->required()->live()
                    ->options(fn () => Category::orderBy('position')->get()->mapWithKeys(fn (Category $c) => [$c->id => (string) $c->t('title', 'ro')])->all())
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        $category = $state ? Category::find($state) : null;
                        if (! $category) {
                            return;
                        }
                        if (isset(self::CATEGORY_DEFAULTS[$category->code])) {
                            $set('construction_type', self::CATEGORY_DEFAULTS[$category->code]);
                        }
                        if (blank($get('package_id'))) {
                            $set('package_id', CatalogItem::where('category_id', $category->id)->whereNotNull('package_id')->latest('id')->value('package_id'));
                        }
                    }),
                Select::make('construction_type')->label('Tip de construcție')->required()
                    ->options(collect(ConstructionType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                Select::make('delivery_stage')->label('Stadiul livrării')->required()->default(DeliveryStage::ExecutedProject->value)->live()
                    ->options(collect(DeliveryStage::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all())
                    ->helperText('O fotografie din portofoliu nu înseamnă stoc.'),
                Select::make('package_id')->label('Pachet')
                    ->options(fn () => Package::all()->mapWithKeys(fn (Package $p) => [$p->id => (string) $p->t('title', 'ro')])->all())
                    ->helperText('Ce primește clientul (ex. kit de automontaj, EXW Răstolița).'),
                TextInput::make('sku')->label('Cod produs (SKU)')->maxLength(60)->unique(ignoreRecord: true)
                    ->visible(fn (Get $get) => $get('delivery_stage') === DeliveryStage::FinishedProduct->value)
                    ->helperText('Doar pentru produse finite. Nu se copiază la duplicare.'),
            ], 2),
            Translatable::make('title', 'Titlu', fn (string $l) => TextInput::make($l)->maxLength(190), required: true),
            Translatable::make('slug', 'Adresă (slug)', fn (string $l) => TextInput::make($l)->maxLength(120)->placeholder('se completează singură din titlu'),
                helperText: 'Partea din adresa paginii, fără spații și diacritice. Las-o goală și o generăm din titlu.'),
            Translatable::make('summary', 'Rezumat', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(400),
                helperText: 'Una-două propoziții care apar în liste și sub titlu.'),
        ];
    }

    private static function mediaStep(bool $creating): array
    {
        return [
            Translatable::editorOnly([
                MediaField::make('media_sets.hero', 'Imagine principală', MediaField::IMAGES, multiple: false)
                    ->helperText('Fotografia reală care reprezintă cel mai bine lucrarea.'),
                MediaField::make('media_sets.exterior', 'Exterior')->helperText('Poți trage mai multe fotografii odată și le poți reordona.'),
                MediaField::make('media_sets.interior', 'Interior'),
                MediaField::make('media_sets.plan', 'Planuri (imagine sau PDF)', MediaField::PLANS),
                MediaField::make('media_sets.video', 'Video (MP4 sau WebM)', MediaField::VIDEOS)->live(),
                MediaField::make('media_sets.video_poster', 'Imagine-poster pentru video', MediaField::IMAGES, multiple: false)
                    ->visible(fn (Get $get) => filled($get('media_sets.video')))
                    ->helperText('Se afișează până pornește filmul. Se aplică filmelor care nu au încă poster.'),
                TextInput::make('media_alt_default')->label('Text alternativ pentru fotografii (RO)')->maxLength(150)
                    ->helperText('Descrie pe scurt ce se vede (ex. „Cabană din lemn masiv cu terasă, vedere din față”). Se aplică fotografiilor care nu au încă text; îl poți rafina la fiecare fotografie după salvare.'),
            ]),
            Text::make($creating
                ? 'După salvare poți seta la fiecare fotografie: legenda, punctul focal, traducerile și sursa.'
                : 'Legenda, punctul focal, traducerile, posterul și subtitrările se editează în fila „Fișiere – detalii”.')->color('gray'),
        ];
    }

    private static function specsStep(): array
    {
        $spec = fn (string $field, string $label, bool $integer = false) => Grid::make(['default' => 1, 'sm' => 2])->schema([
            TextInput::make($field)->label($label)->inputMode($integer ? 'numeric' : 'decimal')
                ->rule($integer ? 'regex:/^\d{1,4}$/' : 'regex:/^\d{1,6}([.,]\d{1,2})?$/')
                ->validationMessages(['regex' => 'Scrie doar cifre'.($integer ? '.' : ' (cel mult două zecimale).')])
                ->dehydrateStateUsing(fn ($state) => filled($state) ? str_replace(',', '.', (string) $state) : null)
                ->placeholder('necunoscut'),
            TextInput::make("spec_sources.{$field}.source")->label('Sursa cifrei')->maxLength(250)->placeholder('ex. plan arhitect, măsurătoare proprie'),
        ])->columnSpanFull();

        return [
            Translatable::editorOnly([
                Text::make('Completează doar ce știi sigur. Un câmp necunoscut rămâne gol — nu scrie 0. Fiecare cifră are nevoie de sursă.')->color('gray'),
                TextInput::make('spec_source_default')->label('Sursa implicită a cifrelor')->maxLength(250)
                    ->helperText('Se aplică tuturor cifrelor de mai jos care nu au o sursă proprie.'),
                Section::make('Suprafețe (m²)')->schema([
                    $spec('area_useful_m2', 'Suprafață utilă'),
                    $spec('area_built_m2', 'Suprafață construită'),
                    $spec('area_gross_m2', 'Suprafață desfășurată'),
                    $spec('area_terrace_m2', 'Terasă'),
                    Select::make('terrace_is_optional')->label('Terasa este opțională?')->options([1 => 'Da, opțională', 0 => 'Nu, face parte din proiect'])
                        ->placeholder('Necunoscut')
                        ->formatStateUsing(fn ($state) => $state === null ? null : (int) $state)
                        ->dehydrateStateUsing(fn ($state) => ($state === null || $state === '') ? null : (bool) (int) $state),
                ])->compact(),
                Section::make('Alcătuire')->schema([
                    $spec('levels', 'Niveluri', true),
                    $spec('rooms', 'Camere', true),
                    TextInput::make('dimensions')->label('Dimensiuni')->maxLength(120)->placeholder('ex. 8 × 6 m'),
                    TextInput::make('wood_species')->label('Esența lemnului')->maxLength(120)->placeholder('ex. molid'),
                    TextInput::make('wood_sections')->label('Secțiuni')->maxLength(190)->placeholder('ex. grindă 15 × 20 cm'),
                ])->columns(['default' => 1, 'sm' => 3])->compact(),
                Section::make('Lucrarea')->schema([
                    $spec('project_year', 'Anul lucrării', true),
                    Select::make('project_country')->label('Țara lucrării')->options(self::COUNTRIES)->searchable(),
                    TextInput::make('project_location')->label('Locație')->maxLength(190),
                    Toggle::make('location_verified')->label('Locație validată')->helperText('Bifează doar dacă locația a fost confirmată de proprietar.'),
                ])->columns(['default' => 1, 'sm' => 3])->compact(),
            ]),
            Section::make('Descrieri tehnice')->schema([
                Translatable::make('walls', 'Pereți', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(1000)),
                Translatable::make('insulation', 'Izolație', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(1000)),
                Translatable::make('joinery', 'Tâmplărie', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(1000)),
                Translatable::make('finishes', 'Finisaje', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(1000)),
                Translatable::make('destination', 'Destinație', fn (string $l) => TextInput::make($l)->maxLength(250)->placeholder('ex. locuință permanentă, casă de vacanță')),
            ])->collapsible()->compact(),
        ];
    }

    private static function contentStep(): array
    {
        $list = fn (string $name, string $label, string $help) => Translatable::make($name, $label,
            fn (string $l) => Textarea::make($l)->rows(3)->maxLength(4000), helperText: $help);

        return [
            Translatable::make('description', 'Descriere', fn (string $l) => HtmlField::visual($l, BlockBuilder::TOOLBAR, "description_mode.{$l}")->maxLength(60000),
                helperText: 'Textul principal al paginii. Obligatoriu în fiecare limbă în care publici.',
                extra: fn (string $l) => [HtmlField::source("description_source.{$l}", "description_mode.{$l}")->label('Descriere ('.strtoupper($l).') — HTML')
                    ->maxLength(200000)->disabled(fn (): bool => ! Cms::canEditLocale($l))]),
            Section::make('Ce include oferta')->schema([
                $list('includes', 'Incluziuni', 'Un element pe rând.'),
                $list('excludes', 'Excluderi', 'Un element pe rând (ex. transport, montaj pe teren, fundație).'),
                $list('conditions', 'Condiții', 'Un element pe rând.'),
                Translatable::make('delivery', 'Livrare', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(1000)),
            ])->collapsible()->collapsed()->compact(),
            Section::make('Blocuri de conținut')->description('Galerii, tabele, întrebări frecvente, video, îndemnuri.')->schema([
                BlockBuilder::make('blocks'),
            ])->collapsible()->compact(),
        ];
    }

    private static function costStep(bool $creating): array
    {
        $schema = [
            Translatable::editorOnly([
                Radio::make('price_display')->label('Cum apare prețul')->options(self::PRICE_DISPLAY)->required()->live()
                    ->helperText('Alege explicit. Un preț neaprobat nu apare niciodată pe site.'),
                Toggle::make('configurator_enabled')->label('Deviz rapid în pagină (configurator)')
                    ->helperText('Funcționează doar cu un preț aprobat.'),
            ]),
        ];
        if (! $creating) {
            $schema[] = Text::make('Prețurile (cu versiuni și aprobare) și opțiunile se administrează în filele „Prețuri” și „Opțiuni” de sus.')->color('gray');

            return $schema;
        }
        $schema[] = Fieldset::make('Preț de bază (ciornă — îl aprobă un administrator)')->schema([
            TextInput::make('new_price.amount')->label('Sumă')->inputMode('decimal')->placeholder('ex. 56960')
                ->rule('regex:/^\d{1,9}([.,]\d{1,2})?$/')->validationMessages(['regex' => 'Scrie suma fără separator de mii (ex. 56960 sau 56960,50).'])
                ->helperText('Fără punct sau virgulă pentru mii.'),
            Select::make('new_price.currency')->label('Monedă')->options(PriceWorkflow::CURRENCIES)->default('EUR')->selectablePlaceholder(false),
            Select::make('new_price.vat_mode')->label('TVA')->options(PriceWorkflow::VAT_MODES)->default('unknown')->selectablePlaceholder(false),
            TextInput::make('new_price.vat_rate_percent')->label('Cota TVA (%)')->inputMode('decimal')->rule('regex:/^\d{1,2}([.,]\d{1,2})?$/')->placeholder('necunoscută'),
            Select::make('new_price.basis')->label('Bază de calcul')->options(PriceWorkflow::BASES)->default('fixed')->selectablePlaceholder(false),
            Toggle::make('new_price.is_from')->label('Preț „de la”'),
            TextInput::make('new_price.delivery_terms')->label('Condiții de livrare')->maxLength(120)->placeholder('ex. EXW Răstolița'),
            TextInput::make('new_price.source')->label('Sursa prețului')->maxLength(500)->placeholder('ex. ofertă semnată, listă de prețuri 2027')
                ->requiredWith('new_price.amount')->validationMessages(['required_with' => 'Spune de unde vine prețul.']),
        ])->columns(['default' => 1, 'sm' => 2])->visible(fn (Get $get) => in_array($get('price_display'), ['public', 'email_only'], true));
        $schema[] = Repeater::make('new_options')->label('Opțiuni')->schema([
            TextInput::make('title')->label('Denumire (RO)')->required()->maxLength(190)->columnSpan(2),
            Select::make('kind')->label('Tip')->options(self::OPTION_KINDS)->default('optional')->required()->selectablePlaceholder(false),
            Toggle::make('is_structural')->label('Modificare structurală')->inline(false)->helperText('Cere întotdeauna ofertă.'),
        ])->columns(['default' => 1, 'sm' => 4])->defaultItems(0)->addActionLabel('Adaugă opțiune')->reorderableWithButtons()
            ->helperText('Ex. „Terasă 30 m²”, „Vreau să modific planul”. Prețurile opțiunilor se adaugă după salvare.');

        return $schema;
    }

    public const OPTION_KINDS = ['included' => 'Inclus', 'optional' => 'Opțional', 'quote_required' => 'Necesită ofertă'];

    private static function seoStep(bool $creating): array
    {
        return [
            SeoFields::make(),
            Translatable::editorOnly([
                DateTimePicker::make('publish_at')->label('Apare pe site începând cu')->seconds(false)->timezone(config('podreg.display_timezone'))
                    ->helperText('Gol = imediat după publicare.'),
                DateTimePicker::make('unpublish_at')->label('Dispare de pe site la')->seconds(false)->timezone(config('podreg.display_timezone'))->after('publish_at'),
                Toggle::make('is_featured')->label('Evidențiat pe prima pagină'),
                TextInput::make('position')->label('Ordine în listă')->numeric()->minValue(0)->default(0),
            ], 2),
            Text::make($creating
                ? 'După „Salvează modelul” vezi previzualizarea și lista „Ce mai lipsește”, apoi apeși „Publică”.'
                : 'Publicarea pe limbi se face din butonul „Publică” de sus.')->color('gray'),
        ];
    }
}
