<?php

namespace App\Filament\Resources\Crm\Contracts;

use App\Domain\Offers\Contracts\ContractService;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Offers\OfferResource;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\Contract;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ContractResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'offers.view';

    public const EDIT = 'offers.edit';

    public const STATUSES = ['draft' => 'Ciornă', 'generated' => 'Generat', 'signed' => 'Semnat', 'cancelled' => 'Anulat'];

    protected static ?string $model = Contract::class;

    protected static ?string $slug = 'crm/contracte';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Contracte';

    protected static ?string $modelLabel = 'contract';

    protected static ?string $pluralModelLabel = 'contracte';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 52;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lead', 'offer']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Număr')->searchable()->sortable()->weight('bold'),
                TextColumn::make('lead.name')->label('Client')->searchable()->description(fn (Contract $r) => $r->lead?->reference)
                    ->url(fn (Contract $r) => $r->lead && Gate::allows('crm.view') ? LeadResource::getUrl('view', ['record' => $r->lead]) : null),
                TextColumn::make('offer.number')->label('Ofertă')->formatStateUsing(fn (Contract $record) => $record->offer ? $record->offer->number.' v'.$record->offer->version_no : null)->placeholder('—')
                    ->url(fn (Contract $r) => $r->offer ? OfferResource::getUrl('view', ['record' => $r->offer]) : null),
                TextColumn::make('origin')->label('Origine')->formatStateUsing(fn ($state) => ['generated' => 'Generat din șablon', 'received' => 'Primit ca PDF'][$state] ?? $state),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => static::STATUSES[$state] ?? $state)->color(fn ($state) => ['signed' => 'success', 'generated' => 'primary', 'cancelled' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('total_minor')->label('Total')->state(fn (Contract $r) => $r->total_minor === null ? null : money($r->total_minor, $r->currency, 'ro'))->placeholder('—')->alignEnd(),
                TextColumn::make('advance_minor')->label('Avans')->state(fn (Contract $r) => $r->advance_minor === null ? null : money($r->advance_minor, $r->currency, 'ro'))->placeholder('—')->alignEnd()
                    ->description(fn (Contract $r) => $r->study_fee_deducted_minor ? 'taxă de studiu dedusă: '.money($r->study_fee_deducted_minor, $r->currency, 'ro') : null),
                TextColumn::make('warnings')->label('Avertismente')->state(fn (Contract $r) => count((array) $r->warnings) ?: null)->placeholder('—')->color('warning')
                    ->tooltip(fn (Contract $r) => implode("\n", (array) $r->warnings)),
                TextColumn::make('signed_at')->label('Semnat')->dateTime('d.m.Y', config('podreg.display_timezone'))->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(static::STATUSES)])
            ->recordActions([
                Action::make('docx')->label('DOCX')->icon('heroicon-o-arrow-down-tray')->color('gray')->visible(fn (Contract $record) => filled($record->document_path))
                    ->url(fn (Contract $record) => route('crm.files.contract', [$record, 'document'])),
                Action::make('signed')->label('PDF semnat')->icon('heroicon-o-arrow-down-tray')->color('success')->visible(fn (Contract $record) => filled($record->signed_path))
                    ->url(fn (Contract $record) => route('crm.files.contract', [$record, 'semnat'])),
                Action::make('attachSigned')->label(fn (Contract $record) => $record->signed_path ? 'Înlocuiește PDF-ul semnat' : 'Atașează PDF semnat')->icon('heroicon-o-paper-clip')
                    ->visible(fn (Contract $record) => Gate::allows('offers.edit') && $record->status !== 'cancelled')
                    ->modalDescription('PDF-ul semnat se arhivează privat (descărcare doar autentificat) și apare și în fișierele cererii.')
                    ->schema([FileUpload::make('file')->label('PDF semnat')->required()->storeFiles(false)->acceptedFileTypes(['application/pdf'])->maxSize(20480)])
                    ->action(function (Contract $record, array $data) {
                        $file = is_array($data['file']) ? reset($data['file']) : $data['file'];
                        try {
                            app(ContractService::class)->attachSigned($record, $file);
                            Notification::make()->title('PDF semnat arhivat')->success()->send();
                        } catch (ValidationException $e) {
                            Notification::make()->title(collect($e->errors())->flatten()->implode(' '))->danger()->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Niciun contract')
            ->emptyStateDescription('Contractele se generează din versiunea acceptată a unei oferte sau se înregistrează când sosesc gata semnate, ca PDF.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContracts::route('/')];
    }
}
