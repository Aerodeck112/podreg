<?php

namespace App\Filament\Resources\Shop\Terms;

use App\Domain\Shop\Audit;
use App\Filament\Resources\Shop\Support\Shop;
use App\Filament\Resources\Shop\Support\ShopAccess;
use App\Models\Shop\TermsVersion;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Termeni și condiții versionați. O versiune aprobată nu se mai editează; comenzile rețin versiunea acceptată. */
class TermsVersionResource extends Resource
{
    use ShopAccess;

    protected static ?string $model = TermsVersion::class;

    protected static ?string $slug = 'magazin/termeni';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Termeni și condiții';

    protected static ?string $modelLabel = 'versiune de termeni';

    protected static ?string $pluralModelLabel = 'versiuni de termeni';

    protected static ?int $navigationSort = 60;

    public const CODES = ['shop_terms' => 'Termeni de vânzare', 'conditional_reservation' => 'Rezervare condiționată'];

    public const STATUSES = ['draft' => 'Ciornă', 'approved' => 'Aprobată', 'retired' => 'Retrasă'];

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && Gate::allows('shop.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('code')->label('Tip')->options(self::CODES)->required()->default('shop_terms'),
            Select::make('locale')->label('Limbă')->options(['ro' => 'Română', 'en' => 'English', 'fr' => 'Français', 'bg' => 'Български'])->required()->default('ro'),
            TextInput::make('title')->label('Titlu')->required()->maxLength(190)->columnSpanFull(),
            Textarea::make('body')->label('Text')->required()->rows(18)->columnSpanFull()
                ->helperText('Text simplu, un paragraf pe rând. Textul juridic se redactează și se aprobă de proprietar; nu se generează automat.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('Tip')->formatStateUsing(fn (string $state) => self::CODES[$state] ?? $state),
                TextColumn::make('locale')->label('Limbă')->formatStateUsing(fn (string $state) => strtoupper($state)),
                TextColumn::make('version')->label('Vers.')->prefix('v'),
                TextColumn::make('title')->label('Titlu')->wrap(),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['approved' => 'success', 'retired' => 'gray'][$state] ?? 'warning'),
                TextColumn::make('approved_at')->label('Aprobată')->state(fn (TermsVersion $r) => Shop::dt($r->approved_at)),
            ])
            ->recordActions([
                EditAction::make()->label('Editează'),
                Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (TermsVersion $r) => $r->status === 'draft' && Gate::allows('shop.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('Versiunea aprobată devine cea afișată la checkout și nu mai poate fi editată. Versiunea aprobată anterior este retrasă (comenzile vechi o păstrează).')
                    ->action(function (TermsVersion $record): void {
                        DB::transaction(function () use ($record) {
                            TermsVersion::where('code', $record->code)->where('locale', $record->locale)->where('status', 'approved')->update(['status' => 'retired']);
                            $record->forceFill(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()])->save();
                            Audit::log('shop.terms.approved', $record, null, ['code' => $record->code, 'version' => $record->version, 'sha256' => $record->body_sha256], auth()->id());
                        });
                        Notification::make()->success()->title('Versiune aprobată')->send();
                    }),
            ])
            ->emptyStateHeading('Nicio versiune de termeni')
            ->emptyStateDescription('Fără termeni aprobați nu se pot plasa comenzi.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTerms::route('/')];
    }
}
