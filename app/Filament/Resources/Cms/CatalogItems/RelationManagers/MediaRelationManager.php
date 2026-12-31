<?php

namespace App\Filament\Resources\Cms\CatalogItems\RelationManagers;

use App\Domain\Cms\MediaLibrary;
use App\Filament\Forms\MediaForm;
use App\Filament\Support\Cms;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/** Per-file details of a model's photos, plans and videos (alt, caption, focal point, poster, subtitles, replace, order). */
class MediaRelationManager extends RelationManager
{
    protected static string $relationship = 'media';

    protected static ?string $title = 'Fișiere – detalii';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) DB::table('mediables')->where('mediable_type', $ownerRecord->getMorphClass())->where('mediable_id', $ownerRecord->getKey())->count() ?: null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function getRelationship(): Relation|Builder
    {
        return $this->getOwnerRecord()->media()->withPivot('id');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Fotografii, planuri și video')
            ->description('Fișierele se încarcă în fila „Conținut” → „Fotografii și video”. Aici completezi textul alternativ, legenda, punctul focal și posterul.')
            ->allowDuplicates()
            ->modifyQueryUsing(fn (Builder $query) => $query->reorder()->orderBy('mediables.collection')->orderBy('mediables.position'))
            ->reorderable('position', fn () => Cms::canEdit())
            ->columns([
                ImageColumn::make('preview')->label('')->square()->imageSize(64)
                    ->state(fn (Media $r) => self::previewUrl($r)),
                TextColumn::make('original_name')->label('Fișier')->wrap()->limit(40)
                    ->description(fn (Media $r) => trim(($r->width ? "{$r->width}×{$r->height} px · " : '').number_format($r->size / 1048576, 1, ',', '.').' MB'
                        .(str_starts_with((string) $r->mime, 'video/') ? ($r->poster_media_id ? ' · are poster' : ' · FĂRĂ POSTER') : ''))),
                TextColumn::make('collection')->label('Secțiune')->badge()->formatStateUsing(fn (?string $state) => MediaLibrary::COLLECTIONS[$state] ?? $state),
                TextInputColumn::make('alt_ro')->label('Text alternativ (RO)')
                    ->getStateUsing(fn (Media $r) => $r->t('alt', 'ro', false))
                    ->updateStateUsing(function (Media $record, ?string $state) {
                        abort_unless(Cms::canEdit(), 403);
                        $media = Media::findOrFail($record->getKey());
                        MediaForm::save($media, ['alt' => ['ro' => $state]]);

                        return $state;
                    })
                    ->disabled(fn () => ! Cms::canEdit())
                    ->rules(['nullable', 'string', 'max:200'])
                    ->placeholder('descrie ce se vede'),
            ])
            ->headerActions([
                Action::make('attachExisting')->modalSubmitActionLabel('Salvează')->label('Alege din bibliotecă')->icon('heroicon-o-rectangle-stack')
                    ->visible(fn () => Cms::canEdit())
                    ->schema([
                        Select::make('media_ids')->label('Fișiere')->multiple()->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search) => Media::where('original_name', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%")
                                ->limit(30)->get()->mapWithKeys(fn (Media $m) => [$m->id => $m->original_name.' (#'.$m->id.')'])->all())
                            ->getOptionLabelsUsing(fn (array $values) => Media::whereIn('id', $values)->get()->mapWithKeys(fn (Media $m) => [$m->id => $m->original_name])->all())
                            ->helperText('Caută după numele fișierului sau textul alternativ.'),
                        Select::make('collection')->label('Secțiune')->options(MediaLibrary::COLLECTIONS)->default('exterior')->required()->selectablePlaceholder(false),
                    ])
                    ->action(function (array $data) {
                        abort_unless(Cms::canEdit(), 403);
                        foreach (Media::whereIn('id', $data['media_ids'])->get() as $media) {
                            app(MediaLibrary::class)->attach($this->getOwnerRecord(), $media, $data['collection']);
                        }
                        $this->dispatch('cms-content-restored');
                    }),
            ])
            ->recordActions([
                Action::make('details')->modalSubmitActionLabel('Salvează')->label(fn () => Cms::canEdit() ? 'Detalii' : 'Traduce')->icon('heroicon-o-pencil-square')
                    ->visible(fn () => Cms::canEdit() || Cms::canTranslate())
                    ->modalHeading(fn (Media $record) => $record->original_name)
                    ->slideOver()
                    ->fillForm(fn (Media $record) => MediaForm::fill(Media::findOrFail($record->getKey()), $record->getAttribute('collection')))
                    ->record(fn (Media $record) => $record)
                    ->schema(MediaForm::schema(withCollection: true))
                    ->action(function (Media $record, array $data) {
                        MediaForm::save(Media::findOrFail($record->getKey()), $data);
                        if (Cms::canEdit() && filled($data['collection'] ?? null) && $record->getAttribute('pivot_id')) {
                            DB::table('mediables')->where('id', $record->getAttribute('pivot_id'))->update(['collection' => $data['collection']]);
                        }
                        Notification::make()->success()->title('Salvat')->send();
                        $this->dispatch('cms-content-restored');
                    }),
                Action::make('detach')->label('Scoate')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn () => Cms::canEdit())
                    ->requiresConfirmation()->modalHeading('Scoți fișierul din acest model?')
                    ->modalDescription('Fișierul rămâne în biblioteca media și poate fi folosit din nou.')
                    ->action(function (Media $record) {
                        abort_unless(Cms::canEdit(), 403);
                        $q = DB::table('mediables')->where('mediable_type', $this->getOwnerRecord()->getMorphClass())->where('mediable_id', $this->getOwnerRecord()->getKey());
                        $record->getAttribute('pivot_id') ? $q->where('id', $record->getAttribute('pivot_id'))->delete() : $q->where('media_id', $record->getKey())->delete();
                        $this->dispatch('cms-content-restored');
                    }),
            ])
            ->emptyStateHeading('Niciun fișier')
            ->emptyStateDescription('Încarcă fotografii în fila „Conținut” → „Fotografii și video”.')
            ->stackedOnMobile();
    }

    public static function previewUrl(Media $r): ?string
    {
        if (str_starts_with((string) $r->mime, 'image/')) {
            return $r->url(isset($r->variants['480']) ? 480 : null);
        }

        return $r->poster?->url(isset($r->poster->variants['480']) ? 480 : null);
    }
}
