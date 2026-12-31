<?php

namespace App\Filament\Resources\Crm\ContractTemplates;

use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\ContractTemplate;
use Filament\Actions\Action;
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
use Illuminate\Support\Facades\Storage;

/** DOCX contract templates with ${variables}; uploaded files stay on the private disk. */
class ContractTemplateResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'offers.view';

    public const EDIT = 'offers.edit';

    protected static ?string $model = ContractTemplate::class;

    protected static ?string $slug = 'crm/sabloane-contract';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Șabloane de contract';

    protected static ?string $modelLabel = 'șablon de contract';

    protected static ?string $pluralModelLabel = 'șabloane de contract';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 53;

    public static function canCreate(): bool
    {
        return false; // created by the upload action, which inspects the DOCX
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nume')->required()->maxLength(190),
            Select::make('locale')->label('Limbă')->options(Crm::LOCALES)->required(),
            Toggle::make('is_active')->label('Activ'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable()->weight('bold')->description(fn (ContractTemplate $r) => $r->original_name),
                TextColumn::make('locale')->label('Limbă'),
                TextColumn::make('vars')->label('Variabile')->state(fn (ContractTemplate $r) => count((array) $r->variables))
                    ->tooltip(fn (ContractTemplate $r) => implode(', ', array_map(fn ($v) => '${'.$v.'}', (array) $r->variables))),
                TextColumn::make('unknown')->label('Necunoscute')->state(fn (ContractTemplate $r) => $r->unknown_variables ? implode(', ', array_map(fn ($v) => '${'.$v.'}', (array) $r->unknown_variables)) : null)
                    ->placeholder('niciuna')->color('danger')->wrap(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                TextColumn::make('created_at')->label('Încărcat')->date('d.m.Y')->sortable(),
            ])
            ->recordActions([
                Action::make('download')->label('Descarcă')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->url(fn (ContractTemplate $record) => route('crm.files.contract-template', $record)),
                EditAction::make()->label('Editează'),
                DeleteAction::make()->label('Șterge')->modalDescription('Contractele deja generate rămân arhivate.')
                    ->after(fn (ContractTemplate $record) => Storage::disk($record->disk)->delete($record->path)),
            ])
            ->emptyStateHeading('Niciun șablon de contract')
            ->emptyStateDescription('Încarcă un DOCX care conține variabile de forma ${client_name}. La încărcare, variabilele necunoscute sunt semnalate.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageContractTemplates::route('/')];
    }
}
