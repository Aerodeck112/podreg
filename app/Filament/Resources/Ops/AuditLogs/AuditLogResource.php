<?php

namespace App\Filament\Resources\Ops\AuditLogs;

use App\Domain\Ops\Security\OpsAccess;
use App\Models\AuditLog;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Jurnal de audit — doar citire (autentificări, acțiuni sensibile, actualizări, backup, date personale). */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Jurnal de audit';

    protected static ?string $modelLabel = 'înregistrare de audit';

    protected static ?string $pluralModelLabel = 'jurnal de audit';

    protected static ?string $slug = 'jurnal-audit';

    public const GROUPS = [
        'auth.' => 'Autentificare',
        'user.' => 'Utilizatori',
        'update.' => 'Actualizări',
        'backup.' => 'Backup',
        'privacy.' => 'Date personale',
        'install.' => 'Instalare',
    ];

    public static function canAccess(): bool
    {
        return OpsAccess::can('audit');
    }

    public static function canViewAny(): bool
    {
        return OpsAccess::can('audit');
    }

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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        $json = fn ($state) => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—';

        return $schema->components([
            TextEntry::make('created_at')->label('Moment')->dateTime('d.m.Y H:i:s', (string) config('podreg.display_timezone')),
            TextEntry::make('action')->label('Acțiune'),
            TextEntry::make('user.name')->label('Utilizator')->placeholder('sistem / neautentificat'),
            TextEntry::make('ip')->label('IP')->placeholder('—'),
            TextEntry::make('subject_type')->label('Obiect')->formatStateUsing(fn ($state, AuditLog $record) => $state ? class_basename($state).' #'.$record->subject_id : '—')->placeholder('—'),
            TextEntry::make('user_agent')->label('Browser')->placeholder('—')->columnSpanFull(),
            TextEntry::make('before')->label('Înainte')->getStateUsing(fn (AuditLog $record) => $json($record->before))->fontFamily('mono')->columnSpanFull(),
            TextEntry::make('after')->label('După / detalii')->getStateUsing(fn (AuditLog $record) => $json($record->after))->fontFamily('mono')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('Moment')->dateTime('d.m.Y H:i:s', (string) config('podreg.display_timezone'))->sortable(),
                TextColumn::make('action')->label('Acțiune')->badge()->searchable()
                    ->color(fn (string $state) => match (true) {
                        str_contains($state, 'failed') || str_contains($state, 'rejected') || str_contains($state, 'lockout') || str_contains($state, 'rollback') => 'danger',
                        str_starts_with($state, 'auth.') => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('user.name')->label('Utilizator')->placeholder('—'),
                TextColumn::make('subject_type')->label('Obiect')->formatStateUsing(fn ($state, AuditLog $record) => $state ? class_basename($state).' #'.$record->subject_id : '')->placeholder('—'),
                TextColumn::make('ip')->label('IP')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('group')->label('Categorie')->options(self::GROUPS)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('action', 'like', $data['value'].'%') : $query),
                SelectFilter::make('user_id')->label('Utilizator')->relationship('user', 'name'),
                Filter::make('period')->schema([
                    DatePicker::make('from')->label('De la'),
                    DatePicker::make('until')->label('Până la'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()->label('Detalii')]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
