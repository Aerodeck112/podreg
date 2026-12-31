<?php

namespace App\Filament\Resources\Crm\Contacts;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Models\Contact;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ContactResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'crm.view';

    public const EDIT = 'crm.edit';

    protected static ?string $model = Contact::class;

    protected static ?string $slug = 'crm/contacte';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Contacte';

    protected static ?string $modelLabel = 'contact';

    protected static ?string $pluralModelLabel = 'contacte';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    /** Contacts are created by LeadIntake together with a request; history must not be deleted from here. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Persoană')->columns(2)->schema([
                Select::make('type')->label('Tip')->options(['person' => 'Persoană fizică', 'company' => 'Firmă'])->required(),
                TextInput::make('name')->label('Nume')->required()->maxLength(190),
                TextInput::make('email')->label('E-mail')->email()->maxLength(190),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(80),
                Select::make('preferred_channel')->label('Canal preferat')->options(Crm::CHANNELS),
                Select::make('locale')->label('Limbă')->options(Crm::LOCALES)->required(),
                TextInput::make('locality')->label('Localitate')->maxLength(190),
                TextInput::make('country')->label('Țară (cod ISO)')->maxLength(2),
            ]),
            Section::make('Date de facturare (apar pe oferte și contracte)')->columns(3)->schema([
                TextInput::make('company_name')->label('Denumire firmă')->maxLength(190),
                TextInput::make('company_tax_id')->label('CUI')->maxLength(60),
                TextInput::make('company_reg_no')->label('Nr. Reg. Com.')->maxLength(60),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('leads'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable()->sortable()->weight('bold')->description(fn (Contact $r) => $r->company_name),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('phone')->label('Telefon')->searchable(),
                TextColumn::make('locality')->label('Localitate')->toggleable(),
                TextColumn::make('country')->label('Țară')->toggleable(),
                TextColumn::make('locale')->label('Limbă')->toggleable(),
                TextColumn::make('leads_count')->label('Cereri')->badge()->sortable(),
                TextColumn::make('marketing_consent_at')->label('Acord marketing')->state(fn (Contact $r) => $r->marketing_consent_at && ! $r->marketing_consent_revoked_at ? 'Da' : 'Nu')->toggleable(),
                TextColumn::make('created_at')->label('Din')->date('d.m.Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('locale')->label('Limbă')->options(Crm::LOCALES),
                SelectFilter::make('country')->label('Țară')->options(fn () => Contact::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country', 'country')->all()),
                TernaryFilter::make('marketing')->label('Acord marketing')->queries(
                    true: fn (Builder $query) => $query->whereNotNull('marketing_consent_at')->whereNull('marketing_consent_revoked_at'),
                    false: fn (Builder $query) => $query->where(fn ($x) => $x->whereNull('marketing_consent_at')->orWhereNotNull('marketing_consent_revoked_at')),
                ),
            ])
            ->recordActions([
                Action::make('leads')->label('Cereri')->icon('heroicon-o-inbox-arrow-down')
                    ->modalHeading(fn (Contact $record) => 'Cererile contactului '.$record->name)->modalSubmitAction(false)->modalCancelActionLabel('Închide')
                    ->modalContent(fn (Contact $record) => view('filament.crm.contact-leads', ['leads' => $record->leads()->with('item')->get(), 'url' => fn ($l) => LeadResource::getUrl('view', ['record' => $l])])),
                EditAction::make()->label('Editează'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContacts::route('/'),
            'edit' => Pages\EditContact::route('/{record}/editeaza'),
        ];
    }
}
