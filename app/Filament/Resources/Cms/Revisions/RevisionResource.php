<?php

namespace App\Filament\Resources\Cms\Revisions;

use App\Filament\Support\Cms;
use App\Filament\Support\CmsResourceAccess;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\Revision;
use Filament\Resources\Resource;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** "Revizie editorială": text proposals (from the import or from editors) waiting for an explicit decision. */
class RevisionResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Revision::class;

    protected static ?string $slug = 'cms/revizie-editoriala';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Revizie editorială';

    protected static ?string $modelLabel = 'propunere';

    protected static ?string $pluralModelLabel = 'propuneri de revizuit';

    protected static ?int $navigationSort = 90;

    public static function getNavigationBadge(): ?string
    {
        $n = Revision::where('kind', 'editorial_proposal')->where('status', 'pending_review')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return RevisionsRelationManager::configure($table, withSubject: true)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('kind', 'editorial_proposal')->with(['revisable', 'user']))
            ->filters([SelectFilter::make('status')->label('Stare')->options(RevisionsRelationManager::STATUSES)->default('pending_review')])
            ->emptyStateHeading('Nimic de revizuit')
            ->emptyStateDescription('Propunerile de text aduse de import sau de editori apar aici. Originalul rămâne mereu recuperabil.');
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

    public static function headerActions(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRevisions::route('/')];
    }
}
