<?php

namespace App\Filament\Resources\Cms\Media;

use App\Domain\Cms\MediaLibrary;
use App\Filament\Forms\MediaField;
use App\Filament\Forms\MediaForm;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsResourceAccess;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\View;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reusable media library: search, where a file is used, rights/source, authenticity flag. */
class MediaResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Media::class;

    protected static ?string $slug = 'cms/media';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Bibliotecă media';

    protected static ?string $modelLabel = 'fișier';

    protected static ?string $pluralModelLabel = 'bibliotecă media';

    protected static ?int $navigationSort = 50;

    public const KINDS = ['image' => 'Imagini', 'video' => 'Video', 'pdf' => 'PDF / planuri'];

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('poster')
                ->addSelect(['uses_count' => DB::table('mediables')->selectRaw('count(*)')->whereColumn('mediables.media_id', 'media.id')]))
            ->columns([
                ImageColumn::make('preview')->label('')->square()->imageSize(72)
                    ->state(fn (Media $r) => str_starts_with((string) $r->mime, 'image/') ? $r->url(isset($r->variants['480']) ? 480 : null) : $r->poster?->url()),
                TextColumn::make('original_name')->label('Fișier')->wrap()->weight('medium')
                    ->description(fn (Media $r) => trim((self::KINDS[$r->kind] ?? $r->kind).' · '.($r->width ? "{$r->width}×{$r->height} px · " : '').number_format($r->size / 1048576, 1, ',', '.').' MB'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('original_name', 'like', "%{$search}%")
                        ->orWhere('alt', 'like', "%{$search}%")->orWhere('caption', 'like', "%{$search}%")->orWhere('rights_note', 'like', "%{$search}%"))),
                TextColumn::make('alt')->label('Text alternativ')->state(fn (Media $r) => $r->t('alt', 'ro', false))->wrap()->limit(70)
                    ->placeholder('lipsește')->color(fn (Media $r) => blank($r->t('alt', 'ro', false)) && $r->kind === 'image' ? 'danger' : null),
                TextColumn::make('uses_count')->label('Folosită')->badge()->formatStateUsing(fn ($state) => $state ? $state.' loc'.($state == 1 ? '' : 'uri') : 'nefolosită')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                IconColumn::make('is_authentic')->label('Autentică')->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Tip')->options(self::KINDS),
                TernaryFilter::make('is_authentic')->label('Fotografie autentică'),
                Filter::make('no_alt')->label('Fără text alternativ')->query(fn (Builder $query) => $query->where('kind', 'image')->where(fn ($w) => $w->whereNull('alt')->orWhereNull('alt->ro'))),
                Filter::make('unused')->label('Nefolosite')->query(fn (Builder $query) => $query->whereNotIn('media.id', DB::table('mediables')->select('media_id'))),
            ])
            ->recordActions([
                Action::make('details')->modalSubmitActionLabel('Salvează')->label(fn () => Cms::canEdit() ? 'Detalii' : 'Traduce')->icon('heroicon-o-pencil-square')
                    ->visible(fn () => Cms::canEdit() || Cms::canTranslate())
                    ->modalHeading(fn (Media $record) => $record->original_name)->slideOver()
                    ->fillForm(fn (Media $record) => MediaForm::fill($record))
                    ->schema(fn (Media $record) => array_merge(
                        [View::make('filament.cms.media-usages')->viewData(['usages' => app(MediaLibrary::class)->usages($record), 'media' => $record])],
                        MediaForm::schema(),
                    ))
                    ->action(function (Media $record, array $data) {
                        MediaForm::save($record, $data);
                        Notification::make()->success()->title('Salvat')->send();
                    }),
                Action::make('delete')->label('Șterge')->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn () => Cms::canEdit() && Cms::canDelete())
                    ->requiresConfirmation()->modalHeading('Ștergi fișierul definitiv?')
                    ->modalDescription('Fișierul și variantele lui sunt șterse de pe server. Nu se poate șterge un fișier folosit într-o pagină.')
                    ->action(function (Media $record) {
                        abort_unless(Cms::canEdit() && Cms::canDelete(), 403);
                        try {
                            app(MediaLibrary::class)->delete($record);
                            Notification::make()->success()->title('Fișier șters')->send();
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Nu se poate șterge')->body(collect($e->errors())->flatten()->first())->persistent()->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Biblioteca este goală')
            ->emptyStateDescription('Încarcă fotografii reale ale lucrărilor. Contractele și documentele clienților NU se încarcă aici.')
            ->stackedOnMobile();
    }

    public static function headerActions(): array
    {
        return [
            Action::make('upload')->modalSubmitActionLabel('Încarcă')->label('Încarcă fișiere')->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => Cms::canEdit())
                ->modalHeading('Încarcă în biblioteca media')
                ->modalDescription('Imagini JPG/PNG/WebP, video MP4/WebM, PDF. Aici ajung doar fișiere publice: contractele și dovezile de plată se încarcă în CRM.')
                ->schema([
                    MediaField::make('files', 'Fișiere', MediaLibrary::acceptedMimes())->required(),
                    TextInput::make('rights_note')->label('Drepturi / autor')->maxLength(255)->placeholder('ex. fotografii proprii PODREG'),
                    Toggle::make('is_authentic')->label('Fotografii autentice ale lucrărilor')->default(true)
                        ->helperText('Debifează pentru randări, imagini de stoc sau generate.'),
                ])
                ->action(function (array $data) {
                    abort_unless(Cms::canEdit(), 403);
                    $ids = MediaField::ids($data['files'] ?? []);
                    Media::whereIn('id', $ids)->where('created_at', '>=', now()->subMinutes(10))->update(array_filter([
                        'rights_note' => $data['rights_note'] ?? null,
                    ]) + ['is_authentic' => (bool) ($data['is_authentic'] ?? true)]);
                    Notification::make()->success()->title(count($ids).' fișiere în bibliotecă')->body('Completează textul alternativ din „Detalii”.')->send();
                }),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMedia::route('/')];
    }
}
