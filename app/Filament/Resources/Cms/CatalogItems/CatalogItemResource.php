<?php

namespace App\Filament\Resources\Cms\CatalogItems;

use App\Domain\Cms\DuplicateModel;
use App\Filament\Resources\Cms\CatalogItems\Schemas\CatalogItemForm;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsResourceAccess;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\CatalogItem;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CatalogItemResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'cms/modele';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Modele';

    protected static ?string $modelLabel = 'model';

    protected static ?string $pluralModelLabel = 'modele';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'code';

    public const STATUSES = ['draft' => 'Ciornă', 'published' => 'Publicat', 'archived' => 'Arhivat'];

    /** Edit form: the same steps as the wizard, as tabs, with the publish checklist on top. */
    public static function form(Schema $schema): Schema
    {
        $tabs = [];
        foreach (CatalogItemForm::steps(creating: false) as $key => $step) {
            $tabs[] = Tab::make($step['label'])->key($key)->icon($step['icon'])->schema($step['schema']);
        }

        return $schema->columns(1)->components([
            View::make('filament.cms.checklist')->viewData(fn (?CatalogItem $record) => ['record' => $record])->visible(fn (?CatalogItem $record) => (bool) $record?->exists),
            Tabs::make('Model')->key('model-tabs')->tabs($tabs)->persistTabInQueryString('pas'),
            View::make('filament.cms.autosave')->visible(fn (?CatalogItem $record) => (bool) $record?->exists),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'media', 'prices']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                ImageColumn::make('thumb')->label('')->state(fn (CatalogItem $r) => self::thumb($r))->square()->imageSize(56),
                TextColumn::make('title')->label('Model')->state(fn (CatalogItem $r) => $r->t('title', 'ro') ?: '(fără titlu)')
                    ->description(fn (CatalogItem $r) => $r->category?->t('title', 'ro'))->weight('medium')->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['published' => 'success', 'archived' => 'gray'][$state] ?? 'warning'),
                TextColumn::make('published_locales')->label('Limbi')->badge()->state(fn (CatalogItem $r) => $r->status === 'published' ? array_map('strtoupper', $r->published_locales ?? []) : [])
                    ->placeholder('—'),
                TextColumn::make('price_state')->label('Preț')->state(fn (CatalogItem $r) => self::priceState($r)[0])->badge()->color(fn (CatalogItem $r) => self::priceState($r)[1]),
                TextColumn::make('updated_at')->label('Modificat')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Categorie')->options(fn () => Category::orderBy('position')->get()->mapWithKeys(fn ($c) => [$c->id => $c->t('title', 'ro')])->all()),
                SelectFilter::make('status')->label('Stare')->options(self::STATUSES),
                TrashedFilter::make()->label('Șterse'),
            ])
            ->recordActions([
                EditAction::make()->label(fn () => Cms::canEdit() ? 'Editează' : 'Traduce'),
                ActionGroup::make([
                    Action::make('preview')->label('Previzualizare')->icon('heroicon-o-eye')
                        ->url(fn (CatalogItem $record) => self::getUrl('preview', ['record' => $record])),
                    self::duplicateAction(),
                    DeleteAction::make()->visible(fn (Model $record) => self::canDelete($record) && ! (method_exists($record, 'trashed') && $record->trashed()))->label('Șterge')->modalHeading('Ștergi modelul?')
                        ->modalDescription('Modelul dispare de pe site. Îl poți recupera din filtrul „Șterse”.'),
                ]),
            ])
            ->emptyStateHeading('Niciun model încă')
            ->emptyStateDescription('Apasă „Adaugă model” și urmează pașii.')
            ->stackedOnMobile();
    }

    public static function duplicateAction(): Action
    {
        return Action::make('duplicate')->label('Duplică model')->icon('heroicon-o-document-duplicate')
            ->visible(fn () => Cms::canEdit())
            ->requiresConfirmation()
            ->modalHeading('Duplici modelul?')
            ->modalDescription('Se creează o ciornă cu același conținut, fotografii și opțiuni. NU se copiază codul de produs (SKU), stocul, publicarea și aprobările de preț.')
            ->modalSubmitActionLabel('Duplică')
            ->action(function (CatalogItem $record) {
                abort_unless(Cms::canEdit(), 403);
                $copy = app(DuplicateModel::class)->handle($record, Cms::user());
                Notification::make()->success()->title('Model duplicat')->body('Lucrezi acum pe copie (ciornă).')->send();

                return redirect(self::getUrl('edit', ['record' => $copy]));
            });
    }

    public static function thumb(CatalogItem $r): ?string
    {
        $m = $r->media->first(fn ($m) => $m->pivot->collection === 'hero' && str_starts_with((string) $m->mime, 'image/'))
            ?? $r->media->first(fn ($m) => str_starts_with((string) $m->mime, 'image/') && $m->pivot->collection !== 'plan');

        return $m?->url(480);
    }

    /** @return array{0:string,1:string} label, color */
    public static function priceState(CatalogItem $r): array
    {
        $base = $r->prices->where('kind', 'base');
        if ($base->contains(fn ($p) => $p->approval_status !== 'retired' && filled($p->ambiguity))) {
            return ['De verificat', 'danger'];
        }
        if ($approved = $base->where('approval_status', 'approved')->sortByDesc('version')->first()) {
            return [($approved->is_from ? 'de la ' : '').($approved->money()?->format('ro') ?? '—'), $r->price_display === 'public' ? 'success' : 'gray'];
        }
        if ($base->where('approval_status', 'draft')->isNotEmpty()) {
            return ['Așteaptă aprobare', 'warning'];
        }

        return [$r->price_display === 'email_only' ? 'Doar e-mail' : 'Necesită ofertă', 'gray'];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\MediaRelationManager::class,
            RelationManagers\PricesRelationManager::class,
            RelationManagers\OptionsRelationManager::class,
            RevisionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCatalogItems::route('/'),
            'create' => Pages\CreateCatalogItem::route('/adauga'),
            'edit' => Pages\EditCatalogItem::route('/{record}/editeaza'),
            'preview' => Pages\PreviewCatalogItem::route('/{record}/previzualizare'),
        ];
    }
}
