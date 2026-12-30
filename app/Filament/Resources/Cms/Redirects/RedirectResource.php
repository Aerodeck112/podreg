<?php

namespace App\Filament\Resources\Cms\Redirects;

use App\Domain\Cms\RedirectValidator;
use App\Filament\Support\Cms;
use App\Filament\Support\CmsResourceAccess;
use App\Models\Redirect;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/** 301 / 410 redirects. Saved only through RedirectValidator: no loops, no chains. */
class RedirectResource extends Resource
{
    use CmsResourceAccess;

    protected static ?string $model = Redirect::class;

    protected static ?string $slug = 'cms/redirecturi';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Redirecturi';

    protected static ?string $modelLabel = 'redirect';

    protected static ?string $pluralModelLabel = 'redirecturi';

    protected static ?int $navigationSort = 80;

    protected static function isTranslatableResource(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('from_path')->label('Adresa veche')->required()->maxLength(500)->placeholder('/pagina-veche/')
                ->helperText('Calea de pe acest site, așa cum apărea înainte.'),
            Select::make('status')->label('Ce se întâmplă')->required()->default(301)->live()->selectablePlaceholder(false)
                ->options([301 => '301 — pagina s-a mutat la altă adresă', 410 => '410 — pagina a fost ștearsă definitiv']),
            TextInput::make('to_path')->label('Adresa nouă')->maxLength(500)->placeholder('/pagina-noua/')
                ->visible(fn (Get $get) => (int) $get('status') === 301)
                ->helperText('Dacă adresa nouă este ea însăși redirecționată, salvăm direct destinația finală (fără lanțuri).'),
            TextInput::make('note')->label('Notă')->maxLength(255),
            Toggle::make('is_active')->label('Activ')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('from_path')->label('De la')->searchable()->wrap()->weight('medium'),
                TextColumn::make('to_path')->label('Către')->searchable()->wrap()->placeholder('— (șters definitiv)'),
                TextColumn::make('status')->label('Cod')->badge()->color(fn (int $state) => $state === 410 ? 'danger' : 'info'),
                TextColumn::make('hits')->label('Accesări')->numeric()->sortable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->filters([SelectFilter::make('status')->label('Cod')->options([301 => '301', 410 => '410'])])
            ->recordActions([
                EditAction::make()->label('Editează')->visible(fn () => Cms::canEdit())
                    ->using(fn (Redirect $record, array $data) => self::save($data, $record)),
                DeleteAction::make()->label('Șterge')->visible(fn () => Cms::canEdit() && Cms::canDelete())->modalHeading('Ștergi redirectul?'),
            ])
            ->emptyStateHeading('Niciun redirect')
            ->emptyStateDescription('Adaugă un redirect când schimbi sau ștergi adresa unei pagini.')
            ->stackedOnMobile();
    }

    public static function save(array $data, ?Redirect $record = null): Redirect
    {
        abort_unless(Cms::canEdit(), 403);
        try {
            return app(RedirectValidator::class)->save($data, $record);
        } catch (ValidationException $e) {
            // re-key the errors to the modal form fields
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['mountedActions.0.data.'.$k => $m])->all());
        }
    }

    public static function headerActions(): array
    {
        return [
            Action::make('test')->label('Test rapid')->icon('heroicon-o-play')->color('gray')
                ->modalHeading('Testează o adresă')
                ->modalDescription('Vezi ce se întâmplă când un vizitator deschide adresa.')
                ->modalSubmitActionLabel('Testează')
                ->schema([TextInput::make('path')->label('Adresă')->required()->placeholder('/pagina-veche/')])
                ->action(function (array $data) {
                    $r = app(RedirectValidator::class)->resolve((string) $data['path']);
                    $n = Notification::make()->persistent();
                    match (true) {
                        ! $r['matched'] => $n->info()->title('Niciun redirect')->body('Adresa nu este redirecționată: se afișează pagina de la această adresă (sau 404 dacă nu există).'),
                        $r['loop'] => $n->danger()->title('Buclă de redirecturi')->body('Redirecturile se învârt în cerc. Corectează-le.'),
                        $r['status'] === 410 => $n->warning()->title('410 — ștearsă definitiv')->body('Vizitatorul vede mesajul „pagina nu mai există”.'),
                        default => $n->success()->title('301 → '.$r['target'])->body($r['hops'] > 1 ? 'Atenție: '.$r['hops'].' salturi. Salvează din nou redirectul pentru a-l scurta.' : 'Un singur salt.'),
                    };
                    $n->send();
                }),
            CreateAction::make()->label('Adaugă redirect')->icon('heroicon-o-plus')->visible(fn () => Cms::canEdit())->createAnother(false)
                ->using(fn (array $data) => self::save($data)),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRedirects::route('/')];
    }
}
