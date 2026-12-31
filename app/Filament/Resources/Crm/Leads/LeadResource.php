<?php

namespace App\Filament\Resources\Crm\Leads;

use App\Domain\Crm\LeadPipeline;
use App\Enums\LeadStatus;
use App\Enums\ProjectStage;
use App\Filament\Resources\Crm\Support\Crm;
use App\Filament\Resources\Crm\Support\CrmResourceAccess;
use App\Filament\Resources\Crm\Support\LeadActions;
use App\Models\Lead;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LeadResource extends Resource
{
    use CrmResourceAccess;

    public const VIEW = 'crm.view';

    public const EDIT = 'crm.edit';

    protected static ?string $model = Lead::class;

    protected static ?string $slug = 'crm/cereri';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static string|\UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Cereri';

    protected static ?string $modelLabel = 'cerere';

    protected static ?string $pluralModelLabel = 'cereri';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationBadge(): ?string
    {
        $n = Lead::whereNull('quarantine')->where('status', 'new')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Cereri noi';
    }

    /** Requests are created only through LeadIntake (see CreateLead); deletion is reserved for confirmed spam. */
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'name', 'email', 'phone'];
    }

    /** Edit form: request details only. Status, assignee, priority and files change through audited actions. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Client')->columns(2)->schema([
                TextInput::make('name')->label('Nume')->required()->maxLength(190),
                Select::make('preferred_channel')->label('Canal preferat')->options(Crm::CHANNELS),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(80),
                TextInput::make('email')->label('E-mail')->email()->maxLength(190),
                TextInput::make('location')->label('Localitate')->maxLength(190),
                TextInput::make('country')->label('Țară (cod ISO, ex. RO)')->maxLength(2)->extraInputAttributes(['style' => 'text-transform:uppercase']),
                Select::make('locale')->label('Limba de comunicare')->options(Crm::LOCALES)->required()->default('ro'),
                Toggle::make('wants_call')->label('Solicită discuție telefonică'),
            ]),
            Section::make('Proiect')->columns(2)->schema([
                Select::make('catalog_item_id')->label('Model')->options(fn () => Crm::modelOptions())->searchable(),
                TextInput::make('sqm')->label('Suprafață (m²)')->numeric()->minValue(0)->maxValue(100000),
                Select::make('project_stage')->label('Stadiu')->options(collect(ProjectStage::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                Select::make('timeline')->label('Termen')->options(Crm::TIMELINES),
                Select::make('land_status')->label('Teren')->options(Crm::LAND),
                TextInput::make('levels')->label('Niveluri')->numeric()->minValue(1)->maxValue(5),
                TextInput::make('structure_type')->label('Tip de structură')->maxLength(60),
                Textarea::make('access_notes')->label('Acces și utilități')->rows(2),
                Textarea::make('message')->label('Mesajul clientului')->rows(4)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['item', 'assignee']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Lead $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')->label('Referință')->searchable()->sortable()->weight('bold'),
                TextColumn::make('created_at')->label('Primită')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->sortable(),
                TextColumn::make('name')->label('Client')->searchable(['name', 'email', 'phone'])
                    ->description(fn (Lead $r) => trim(($r->phone ?? '').' · '.($r->email ?? ''), ' ·')),
                TextColumn::make('item.code')->label('Model')->formatStateUsing(fn (Lead $record) => $record->item?->t('title', 'ro'))->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => Crm::statusLabel($state))
                    ->color(fn ($state) => Crm::STATUS_COLORS[$state instanceof LeadStatus ? $state->value : $state] ?? 'gray')->sortable(),
                TextColumn::make('priority')->label('Prioritate')->badge()->state(fn (Lead $r) => $r->effectivePriority())
                    ->formatStateUsing(fn (string $state, Lead $record) => Crm::priority($state).($record->priority_override ? ' ✎' : ''))
                    ->color(fn (string $state) => Crm::PRIORITY_COLORS[$state] ?? 'gray')
                    ->tooltip(fn (Lead $r) => $r->priority_override ? 'Corectată manual (scor calculat: '.$r->score.')' : 'Scor: '.$r->score),
                TextColumn::make('score')->label('Scor')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')->label('Sursă')->formatStateUsing(fn ($state) => Crm::source($state))->toggleable(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('⚠ fără responsabil')->color(fn (Lead $r) => $r->assigned_to ? null : 'danger')->toggleable(),
                TextColumn::make('next_action_at')->label('Următoarea acțiune')->dateTime('d.m.Y H:i', config('podreg.display_timezone'))->description(fn (Lead $r) => $r->next_action)->placeholder('—')->sortable()->toggleable(),
                TextColumn::make('estimate_total_minor')->label('Estimare')->state(fn (Lead $r) => $r->estimate()?->format('ro'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('intent')->label('Intenție')->formatStateUsing(fn ($state) => Crm::INTENTS[$state] ?? $state)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('country')->label('Țară')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('locale')->label('Limbă')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(LeadStatus::options())->multiple(),
                SelectFilter::make('source')->label('Sursă')->options(fn () => Crm::SOURCES + Lead::query()->distinct()->pluck('source', 'source')->all()),
                SelectFilter::make('priority')->label('Prioritate')->options(LeadPipeline::PRIORITIES)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->where(fn ($q) => $q->where('priority_override', $data['value'])->orWhere(fn ($q2) => $q2->whereNull('priority_override')->where('priority', $data['value'])))
                        : $query),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => Crm::staffOptions())->searchable(),
                Filter::make('unassigned')->label('Fără responsabil')->query(fn (Builder $query) => $query->whereNull('assigned_to'))->toggle(),
                SelectFilter::make('locale')->label('Limbă')->options(Crm::LOCALES),
                SelectFilter::make('country')->label('Țară')->options(fn () => Lead::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country', 'country')->all()),
                SelectFilter::make('catalog_item_id')->label('Model')->options(fn () => Crm::modelOptions())->searchable(),
                SelectFilter::make('intent')->label('Intenție')->options(Crm::INTENTS),
                Filter::make('needs_human')->label('Cere om (apel / comandă)')->query(fn (Builder $query) => $query->where('needs_human', true))->toggle(),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('open')->label('Deschide fișa')->icon('heroicon-o-eye')->url(fn (Lead $record) => static::getUrl('view', ['record' => $record])),
                    LeadActions::changeStatus(),
                    LeadActions::assign(),
                    LeadActions::createOffer(),
                    LeadActions::notSpam(),
                    LeadActions::discardSpam(),
                ]),
            ])
            ->emptyStateHeading('Nicio cerere')
            ->emptyStateDescription('Cererile din formulare, configurator, asistent, comenzi și API-ul vechi apar aici.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeads::route('/'),
            'create' => Pages\CreateLead::route('/adauga'),
            'view' => Pages\ViewLead::route('/{record}'),
            'edit' => Pages\EditLead::route('/{record}/editeaza'),
        ];
    }
}
