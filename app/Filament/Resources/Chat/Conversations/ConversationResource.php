<?php

namespace App\Filament\Resources\Chat\Conversations;

use App\Models\Chat\Conversation;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * „Conversații”: acces controlat (ai.manage), doar citire. Lista nu arată niciun text; în detaliu, e-mailul, telefonul
 * și numele sunt mascate implicit, iar afișarea lor în clar este o acțiune confirmată și trecută în jurnalul de audit.
 */
class ConversationResource extends Resource
{
    protected static ?string $model = Conversation::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|\UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Conversații';

    protected static ?string $modelLabel = 'conversație';

    protected static ?string $pluralModelLabel = 'Conversații';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'asistent/conversatii';

    public static function canAccess(): bool
    {
        return Gate::allows('ai.manage');
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('ai.manage');
    }

    public static function canView(Model $record): bool
    {
        return Gate::allows('ai.manage');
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

    public static function table(Table $table): Table
    {
        $tz = (string) config('podreg.display_timezone');

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['item', 'lead']))
            ->columns([
                TextColumn::make('id')->label('Nr.')->sortable(),
                TextColumn::make('last_activity_at')->label('Ultima activitate')->dateTime('d.m.Y H:i', $tz)->sortable()->placeholder('—'),
                TextColumn::make('locale')->label('Limbă')->badge()->formatStateUsing(fn ($state) => strtoupper((string) $state)),
                TextColumn::make('item_title')->label('Model în context')->getStateUsing(fn (Conversation $r) => $r->item?->t('title', 'ro'))->placeholder('—'),
                TextColumn::make('user_messages')->label('Mesaje')->alignEnd()->sortable(),
                TextColumn::make('unanswered')->label('Fără răspuns la rând')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('escalated_at')->label('Transfer')->boolean()->getStateUsing(fn (Conversation $r) => $r->escalated_at !== null || $r->lead_id !== null),
                TextColumn::make('lead.reference')->label('Cerere')->placeholder('—'),
                TextColumn::make('cost_micro')->label('Cost estimat')->alignEnd()->formatStateUsing(fn ($state) => number_format(((int) $state) / 1_000_000, 4, ',', '.').' USD')->toggleable(),
            ])
            ->filters([
                Filter::make('with_lead')->label('Cu cerere trimisă')->query(fn (Builder $query) => $query->whereNotNull('lead_id')),
                Filter::make('external')->label('Cu furnizor extern')->query(fn (Builder $query) => $query->where('cost_micro', '>', 0)),
                SelectFilter::make('locale')->label('Limbă')->options(['ro' => 'RO', 'en' => 'EN', 'fr' => 'FR', 'bg' => 'BG']),
            ])
            ->recordActions([
                Action::make('open')->label('Deschide')->icon('heroicon-o-eye')->url(fn (Conversation $r) => self::getUrl('view', ['record' => $r])),
            ])
            ->recordUrl(fn (Conversation $r) => self::getUrl('view', ['record' => $r]));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConversations::route('/'),
            'view' => Pages\ViewConversation::route('/{record}'),
        ];
    }
}
