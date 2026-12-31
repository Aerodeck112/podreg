<?php

namespace App\Filament\Pages\Crm;

use App\Domain\Offers\Import\OfferImporter;
use App\Domain\Offers\Import\TextExtractor;
use App\Domain\Offers\OfferEditor;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Filament\Resources\Crm\Support\Crm;
use App\Models\Lead;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

/**
 * Import of an existing quote: XLSX/CSV with column mapping and total checks, or PDF / pasted text turned into
 * regex proposals marked „de validat". Differences are shown and travel with the offer — never silently corrected.
 */
class ImportOffer extends Page
{
    protected static ?string $slug = 'crm/import-deviz';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Import deviz';

    protected static ?string $title = 'Importă un deviz existent';

    protected static ?int $navigationSort = 54;

    protected string $view = 'filament.crm.import-offer';

    public ?array $data = [];

    /** Parsed source kept between steps: headers + raw rows (strings exactly as in the file). */
    public array $headers = [];

    public array $rows = [];

    public array $mapping = [];

    public ?array $analysis = null;

    public array $unparsed = [];

    public bool $fromText = false;

    public ?string $sourceName = null;

    public static function canAccess(): bool
    {
        return Gate::allows('offers.edit');
    }

    public function mount(): void
    {
        $this->form->fill(['mode' => 'file', 'currency' => 'EUR', 'lead_id' => request()->integer('lead') ?: null]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('1. Sursa')->columns(2)->schema([
                Select::make('lead_id')->label('Cererea pentru care se creează oferta')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Lead::whereNull('quarantine')->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%"))->latest('id')->limit(20)->get()->mapWithKeys(fn ($l) => [$l->id => "{$l->reference} — {$l->name}"])->all())
                    ->getOptionLabelUsing(fn ($value) => ($l = Lead::find($value)) ? "{$l->reference} — {$l->name}" : null),
                Select::make('currency')->label('Moneda din document')->options(OfferEditor::CURRENCIES)->required()->helperText('Fără conversie: sumele se preiau în moneda documentului.'),
                Select::make('mode')->label('Tipul sursei')->options(['file' => 'Tabel XLSX sau CSV', 'text' => 'PDF sau text lipit (propuneri „de validat”)'])->required()->live(),
                TextInput::make('declared_total')->label('Totalul scris în document (fără TVA)')->maxLength(30)->helperText('Opțional. Se compară cu suma liniilor; diferența este semnalată, nu corectată.'),
                FileUpload::make('file')->label(fn (Get $get) => $get('mode') === 'text' ? 'PDF cu text (opțional)' : 'Fișier XLSX / CSV')->storeFiles(false)->maxSize(10240)->columnSpanFull()
                    ->required(fn (Get $get) => $get('mode') === 'file')
                    ->helperText(fn (Get $get) => $get('mode') === 'text' ? 'Textul se extrage doar dacă serverul are utilitarul pdftotext; altfel lipește textul mai jos. PDF-urile scanate nu au text.' : 'Primul rând completat este considerat antet.'),
                Textarea::make('text')->label('Text lipit din document')->rows(8)->columnSpanFull()->visible(fn (Get $get) => $get('mode') === 'text')
                    ->helperText('Câte o linie de deviz pe rând: descriere, cantitate, UM, preț unitar, valoare. Nu se folosește AI: liniile sunt recunoscute prin tipare și trebuie verificate de om.'),
            ]),
        ]);
    }

    /** Step 1 → 2: read the source and propose a column mapping. */
    public function readSource(): void
    {
        abort_unless(Gate::allows('offers.edit'), 403);
        $s = $this->form->getState();
        $this->reset('headers', 'rows', 'mapping', 'analysis', 'unparsed');
        $file = is_array($s['file'] ?? null) ? reset($s['file']) : ($s['file'] ?? null);
        $this->fromText = $s['mode'] === 'text';
        try {
            if ($this->fromText) {
                $extractor = app(TextExtractor::class);
                $text = trim((string) ($s['text'] ?? ''));
                if ($text === '' && $file) {
                    $text = (string) $extractor->pdfToText($file->getRealPath());
                    if (trim($text) === '') {
                        Notification::make()->title('Nu am putut extrage text din PDF')->body('Serverul nu are utilitarul pdftotext sau PDF-ul este scanat. Lipește textul în câmpul de mai jos.')->warning()->persistent()->send();

                        return;
                    }
                }
                if ($text === '') {
                    $this->addError('data.text', 'Lipește textul sau încarcă un PDF cu text.');

                    return;
                }
                $proposal = $extractor->propose($text);
                $converted = $extractor->toRows($proposal);
                $this->headers = $converted['headers'];
                $this->rows = $converted['rows'];
                $this->mapping = $converted['mapping'];
                $this->unparsed = array_slice($proposal['unparsed'], 0, 60);
                $this->sourceName = $file ? $file->getClientOriginalName() : 'text lipit';
                if (blank($s['declared_total'] ?? null) && $proposal['declared_total']) {
                    $this->data['declared_total'] = $proposal['declared_total'];
                }
            } else {
                $ext = strtolower($file->getClientOriginalExtension());
                if (! in_array($ext, ['xlsx', 'csv'], true)) {
                    $this->addError('data.file', 'Sunt acceptate doar fișiere XLSX sau CSV.');

                    return;
                }
                $read = app(OfferImporter::class)->read($file->getRealPath(), $ext);
                $this->headers = $read['headers'];
                $this->rows = array_slice(array_map(fn ($r) => array_map(fn ($c) => $c === null ? null : (string) $c, $r), $read['rows']), 0, 2000);
                $this->mapping = app(OfferImporter::class)->suggestMapping($this->headers);
                $this->sourceName = $file->getClientOriginalName();
            }
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Fișierul nu a putut fi citit')->body('Verifică formatul (XLSX, CSV sau PDF cu text).')->danger()->send();

            return;
        }
        if (! $this->rows) {
            Notification::make()->title('Nu am găsit nicio linie de deviz în sursă')->warning()->send();

            return;
        }
        $this->analyze();
    }

    /** Step 2: (re)check with the current mapping. */
    public function analyze(): void
    {
        $map = [];
        foreach (array_keys(OfferImporter::FIELDS) as $f) {
            $v = $this->mapping[$f] ?? null;
            $map[$f] = ($v === null || $v === '') ? null : (int) $v;
        }
        if ($map['description'] === null) {
            $this->analysis = null;
            Notification::make()->title('Alege coloana pentru „Descriere”')->warning()->send();

            return;
        }
        $this->analysis = app(OfferImporter::class)->analyze($this->rows, $map, $this->data['currency'] ?? 'EUR', filled($this->data['declared_total'] ?? null) ? (string) $this->data['declared_total'] : null);
    }

    public function updatedMapping(): void
    {
        $this->analyze();
    }

    /** Step 3: create the draft offer. */
    public function import(): void
    {
        abort_unless(Gate::allows('offers.edit'), 403);
        $this->analyze();
        $lead = Lead::find($this->data['lead_id'] ?? null);
        if (! $this->analysis || ! $lead) {
            Notification::make()->title('Alege cererea și verifică maparea coloanelor')->warning()->send();

            return;
        }
        try {
            $offer = app(OfferImporter::class)->import($lead, $this->analysis, ['source' => $this->sourceName, 'needs_validation' => $this->fromText]);
        } catch (\InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        $n = count($this->analysis['issues']);
        Notification::make()->title("Oferta {$offer->number} a fost creată ca ciornă")
            ->body(($n ? "{$n} diferențe semnalate — verifică-le în ofertă. " : '').($this->fromText ? 'Liniile sunt „de validat”: oferta nu poate fi trimisă până nu le confirmi.' : ''))
            ->{$n || $this->fromText ? 'warning' : 'success'}()->persistent()->send();
        $this->redirect(OfferResource::getUrl('view', ['record' => $offer]));
    }
}
