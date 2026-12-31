<?php

namespace App\Filament\Resources\Cms\CatalogItems\RelationManagers;

use App\Domain\Cms\PriceWorkflow;
use App\Filament\Support\Cms;
use App\Models\Price;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\HtmlString;
use Filament\Schemas\Components\Text;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

/** Versioned prices of a model: draft → approved (only `pricing.approve`) → retired. */
class PricesRelationManager extends RelationManager
{
    protected static string $relationship = 'prices';

    protected static ?string $title = 'Prețuri';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $n = $ownerRecord->prices()->where('approval_status', 'draft')->count();

        return $n ? $n.' de aprobat' : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'warning';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Prețuri (cu versiuni)')
            ->description('Pe site apare doar prețul APROBAT și marcat „public”. Modificarea unui preț aprobat creează o versiune nouă; cea veche se retrage când noua versiune este aprobată.')
            ->defaultSort('version', 'desc')
            ->columns([
                TextColumn::make('version')->label('Vers.')->prefix('v'),
                TextColumn::make('amount_minor')->label('Sumă')->weight('medium')
                    ->state(fn (Price $r) => self::amountLabel($r))
                    ->description(fn (Price $r) => (filled($r->ambiguity) ? '⚠ '.$r->ambiguity : (PriceWorkflow::BASES[$r->basis] ?? $r->basis))
                        .(filled($r->raw_source_value) && $r->amount_minor !== null ? ' · pe site: „'.$r->raw_source_value.'”' : ''))
                    ->color(fn (Price $r) => filled($r->ambiguity) ? 'danger' : null)->wrap(),
                TextColumn::make('vat_mode')->label('TVA')
                    ->formatStateUsing(fn (string $state, Price $r) => ['excluded' => 'fără TVA', 'included' => 'cu TVA inclus', 'unknown' => 'necunoscut'][$state].($r->vat_rate_bp !== null ? ' ('.rtrim(rtrim(number_format($r->vat_rate_bp / 100, 2, ',', ''), '0'), ',').'%)' : '')),
                IconColumn::make('is_public')->label('Public')->boolean(),
                TextColumn::make('valid_until')->label('Valabil până la')->date('d.m.Y')->placeholder('nelimitat')
                    ->color(fn (Price $r) => $r->valid_until?->isPast() ? 'danger' : null),
                TextColumn::make('approval_status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => PriceWorkflow::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['approved' => 'success', 'retired' => 'gray'][$state] ?? 'warning')
                    ->description(fn (Price $r) => $r->approved_at ? 'aprobat '.$r->approved_at->timezone(config('podreg.display_timezone'))->format('d.m.Y') : null),
                TextColumn::make('source')->label('Sursă')->wrap()->limit(70)->toggleable(),
            ])
            ->headerActions([
                Action::make('newPrice')->modalSubmitActionLabel('Salvează')->label('Preț nou')->icon('heroicon-o-plus')
                    ->visible(fn () => Cms::canEdit())
                    ->modalHeading('Preț nou (ciornă)')
                    ->modalDescription('Prețul rămâne ciornă până îl aprobă un administrator.')
                    ->fillForm(fn () => ['currency' => 'EUR', 'vat_mode' => 'unknown', 'basis' => 'fixed', 'is_public' => $this->getOwnerRecord()->price_display === 'public',
                        'delivery_terms' => $this->getOwnerRecord()->package?->delivery_terms])
                    ->schema(self::priceForm())
                    ->action(function (array $data) {
                        self::guard(fn () => app(PriceWorkflow::class)->draft($this->getOwnerRecord(), $data, Cms::user()), 'Ciornă de preț creată');
                    }),
            ])
            ->recordActions(self::priceActions())
            ->emptyStateHeading('Niciun preț')
            ->emptyStateDescription('Fără preț aprobat, modelul apare cu „Necesită ofertă”.')
            ->stackedOnMobile();
    }

    /** @return list<Action> actions usable on any Price record (model or option) */
    public static function priceActions(): array
    {
        return [
            Action::make('revise')->modalSubmitActionLabel('Salvează')->label(fn (Price $record) => $record->approval_status === 'draft' ? 'Modifică' : 'Versiune nouă')
                ->icon('heroicon-o-pencil-square')->color('gray')
                ->visible(fn () => Cms::canEdit())
                ->modalHeading(fn (Price $record) => $record->approval_status === 'draft' ? 'Modifică ciorna' : 'Creează o versiune nouă')
                ->modalDescription(fn (Price $record) => $record->approval_status === 'draft' ? null
                    : 'Prețul aprobat nu se modifică direct. Salvezi o versiune nouă (ciornă); după aprobarea ei, versiunea veche se retrage automat.')
                ->fillForm(fn (Price $record) => app(PriceWorkflow::class)->toForm($record))
                ->schema(fn (Price $record) => self::priceForm(amountLocked: filled($record->ambiguity), rawSource: $record->raw_source_value))
                ->action(function (Price $record, array $data) {
                    self::guard(fn () => app(PriceWorkflow::class)->revise($record, $data, Cms::user()),
                        $record->approval_status === 'draft' ? 'Ciornă salvată' : 'Versiune nouă creată — așteaptă aprobarea');
                }),
            Action::make('confirmAmount')->modalSubmitActionLabel('Confirmă suma')->label('Confirmă suma')->icon('heroicon-o-exclamation-triangle')->color('danger')
                ->visible(fn (Price $record) => Cms::canApprovePrices() && $record->approval_status === 'draft' && filled($record->ambiguity))
                ->modalHeading('Confirmă manual suma')
                ->modalDescription(fn (Price $record) => 'Valoarea găsită: „'.$record->raw_source_value.'”. '.$record->ambiguity.' Verifică documentul sursă și scrie suma corectă, fără separator de mii.')
                ->schema(fn (Price $record) => [
                    ...self::rawSourceNote($record->raw_source_value),
                    TextInput::make('amount')->label('Suma corectă')->required()->inputMode('decimal')
                        ->rule('regex:/^\d{1,9}([.,]\d{1,2})?$/')->validationMessages(['regex' => 'Fără separator de mii (ex. 44875 sau 44,88).']),
                    Select::make('currency')->label('Monedă')->options(PriceWorkflow::CURRENCIES)->default($record->currency)->required()->selectablePlaceholder(false),
                    Toggle::make('checked')->label('Am verificat suma în documentul sursă')->accepted()->validationMessages(['accepted' => 'Confirmă că ai verificat sursa.']),
                ])
                ->action(function (Price $record, array $data) {
                    self::guard(fn () => app(PriceWorkflow::class)->confirmAmount($record, (string) $data['amount'], Cms::user(), $data['currency']), 'Sumă confirmată. Acum prețul poate fi aprobat.');
                }),
            Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (Price $record) => Cms::canApprovePrices() && $record->approval_status === 'draft')
                ->disabled(fn (Price $record) => app(PriceWorkflow::class)->approvalBlocker($record) !== null)
                ->tooltip(fn (Price $record) => app(PriceWorkflow::class)->approvalBlocker($record))
                ->requiresConfirmation()
                ->modalHeading('Aprobi prețul?')
                ->modalDescription(fn (Price $record) => self::amountLabel($record).' · '.(PriceWorkflow::VAT_MODES[$record->vat_mode] ?? '').'. După aprobare, prețul poate apărea pe site și în devize. Versiunea aprobată anterior se retrage.')
                ->modalSubmitActionLabel('Aprobă prețul')
                ->action(function (Price $record) {
                    self::guard(fn () => app(PriceWorkflow::class)->approve($record, Cms::user()), 'Preț aprobat');
                }),
            Action::make('retire')->label('Retrage')->icon('heroicon-o-archive-box-x-mark')->color('gray')
                ->visible(fn (Price $record) => Cms::canEdit() && $record->approval_status !== 'retired')
                ->requiresConfirmation()->modalHeading('Retragi prețul?')
                ->modalDescription('Prețul nu mai apare pe site și nu mai intră în calcule. Rămâne în istoric.')
                ->action(function (Price $record) {
                    self::guard(fn () => app(PriceWorkflow::class)->retire($record, Cms::user()), 'Preț retras');
                }),
        ];
    }

    /** The exact string found on the old site, shown next to the amount being confirmed. Never editable. */
    public static function rawSourceNote(?string $raw): array
    {
        if (blank($raw)) {
            return [];
        }

        return [Text::make(new HtmlString('<strong>Pe site scrie exact:</strong> „'.e($raw).'” <span style="opacity:.7">— text preluat de pe site, nu se modifică. Suma de mai jos este cea confirmată de tine.</span>'))
            ->columnSpanFull()];
    }

    public static function priceForm(bool $amountLocked = false, ?string $rawSource = null): array
    {
        return [
            ...self::rawSourceNote($rawSource),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('amount')->label('Sumă')->inputMode('decimal')->placeholder('ex. 56960')
                    ->rule('regex:/^\d{1,9}([.,]\d{1,2})?$/')->validationMessages(['regex' => 'Scrie suma fără separator de mii (ex. 56960 sau 56960,50).'])
                    ->disabled($amountLocked)
                    ->helperText($amountLocked ? 'Valoare ambiguă: suma se stabilește cu „Confirmă suma”.' : 'Fără punct sau virgulă pentru mii. Gol = necunoscut.'),
                Select::make('currency')->label('Monedă')->options(PriceWorkflow::CURRENCIES)->required()->selectablePlaceholder(false),
                Select::make('basis')->label('Bază de calcul')->options(PriceWorkflow::BASES)->required()->selectablePlaceholder(false),
                Select::make('vat_mode')->label('Regim TVA')->options(PriceWorkflow::VAT_MODES)->required()->selectablePlaceholder(false),
                TextInput::make('vat_rate_percent')->label('Cota TVA (%)')->inputMode('decimal')->rule('regex:/^\d{1,2}([.,]\d{1,2})?$/')->placeholder('necunoscută')
                    ->helperText('Nu presupunem o cotă. Completeaz-o doar dacă este confirmată.'),
                TextInput::make('delivery_terms')->label('Condiții de livrare')->maxLength(120)->placeholder('ex. EXW Răstolița'),
                Toggle::make('is_from')->label('Preț „de la”'),
                Toggle::make('is_public')->label('Poate apărea public pe site')->helperText('Debifat = doar în devizul trimis prin e-mail.'),
                DatePicker::make('valid_from')->label('Valabil de la'),
                DatePicker::make('valid_until')->label('Valabil până la')->afterOrEqual('valid_from'),
                TextInput::make('source')->label('Sursa prețului')->required()->maxLength(500)->columnSpanFull()->placeholder('ex. listă de prețuri 2027, ofertă semnată'),
            ]),
        ];
    }

    public static function amountLabel(Price $r): string
    {
        if ($r->amount_minor === null) {
            return $r->raw_source_value ? '„'.$r->raw_source_value.'” (neconfirmat)' : 'necunoscut';
        }

        return ($r->is_from ? 'de la ' : '').$r->money()->format('ro');
    }

    /** run a workflow call and turn domain errors into a readable notification */
    public static function guard(\Closure $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (\DomainException|AuthorizationException $e) {
            Notification::make()->danger()->title('Nu s-a putut salva')->body($e->getMessage())->persistent()->send();
        }
    }
}
