<?php

namespace App\Filament\Resources\Cms\CatalogItems\RelationManagers;

use App\Domain\Cms\HtmlSanitizer;
use App\Domain\Cms\PriceWorkflow;
use App\Filament\Forms\Translatable;
use App\Filament\Resources\Cms\CatalogItems\Schemas\CatalogItemForm;
use App\Filament\Support\Cms;
use App\Models\ItemOption;
use App\Models\Price;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Options of a model: included / optional / requires quote; structural changes always require a quote. */
class OptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'options';

    protected static ?string $title = 'Opțiuni';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Opțiuni')
            ->description('O opțiune fără preț aprobat nu se adună niciodată la total: apare ca „Necesită ofertă”.')
            ->reorderable('position', fn () => Cms::canEdit())
            ->defaultSort('position')
            ->modifyQueryUsing(fn ($query) => $query->with('prices'))
            ->columns([
                TextColumn::make('title')->label('Opțiune')->state(fn (ItemOption $r) => $r->t('title', 'ro'))->weight('medium')->wrap()
                    ->description(fn (ItemOption $r) => $r->group),
                TextColumn::make('kind')->label('Tip')->badge()
                    ->formatStateUsing(fn (string $state) => CatalogItemForm::OPTION_KINDS[$state] ?? $state)
                    ->color(fn (string $state) => ['included' => 'success', 'quote_required' => 'warning'][$state] ?? 'info'),
                IconColumn::make('is_structural')->label('Structurală')->boolean(),
                TextColumn::make('price')->label('Preț')->state(fn (ItemOption $r) => self::priceLabel($r)),
                IconColumn::make('is_active')->label('Activă')->boolean(),
            ])
            ->headerActions([
                Action::make('addOption')->modalSubmitActionLabel('Salvează')->label('Adaugă opțiune')->icon('heroicon-o-plus')
                    ->visible(fn () => Cms::canEdit())
                    ->fillForm(['kind' => 'optional', 'is_active' => true])
                    ->schema(fn () => $this->optionForm(null))
                    ->action(function (array $data) {
                        abort_unless(Cms::canEdit(), 403);
                        $this->saveOption(new ItemOption(['catalog_item_id' => $this->getOwnerRecord()->id]), $data);
                    }),
            ])
            ->recordActions([
                Action::make('editOption')->modalSubmitActionLabel('Salvează')->label(fn () => Cms::canEdit() ? 'Editează' : 'Traduce')->icon('heroicon-o-pencil-square')
                    ->visible(fn () => Cms::canEdit() || Cms::canTranslate())
                    ->fillForm(fn (ItemOption $record) => $record->only(['title', 'description', 'kind', 'is_structural', 'group', 'incompatible_with', 'is_active']))
                    ->schema(fn (ItemOption $record) => $this->optionForm($record))
                    ->action(fn (ItemOption $record, array $data) => $this->saveOption($record, $data)),
                ActionGroup::make([
                    Action::make('optionPrice')->modalSubmitActionLabel('Salvează')->label('Preț opțiune')->icon('heroicon-o-banknotes')
                        ->visible(fn (ItemOption $record) => Cms::canEdit() && ! $record->is_structural)
                        ->modalHeading('Prețul opțiunii (ciornă)')
                        ->modalDescription('Folosește aceeași monedă și același regim de TVA ca prețul de bază. Ciorna se aprobă din butonul „Aprobă prețul opțiunii”.')
                        ->fillForm(function (ItemOption $record) {
                            $latest = $record->prices()->where('approval_status', '!=', 'retired')->orderByDesc('version')->first();
                            $base = $this->getOwnerRecord()->prices()->where('kind', 'base')->orderByDesc('version')->first();

                            return $latest ? app(PriceWorkflow::class)->toForm($latest)
                                : ['currency' => $base?->currency ?? 'EUR', 'vat_mode' => $base?->vat_mode ?? 'unknown', 'basis' => 'fixed', 'is_public' => (bool) $base?->is_public];
                        })
                        ->schema(PricesRelationManager::priceForm())
                        ->action(function (ItemOption $record, array $data) {
                            $latest = $record->prices()->where('approval_status', '!=', 'retired')->orderByDesc('version')->first();
                            PricesRelationManager::guard(fn () => $latest
                                ? app(PriceWorkflow::class)->revise($latest, $data, Cms::user())
                                : app(PriceWorkflow::class)->draft($record, $data, Cms::user()), 'Ciornă de preț salvată');
                        }),
                    Action::make('approveOptionPrice')->label('Aprobă prețul opțiunii')->icon('heroicon-o-check-badge')->color('success')
                        ->visible(fn (ItemOption $record) => Cms::canApprovePrices() && $record->prices->contains('approval_status', 'draft'))
                        ->requiresConfirmation()
                        ->modalDescription(fn (ItemOption $record) => PricesRelationManager::amountLabel($record->prices->where('approval_status', 'draft')->sortByDesc('version')->first()))
                        ->action(function (ItemOption $record) {
                            $draft = $record->prices()->where('approval_status', 'draft')->orderByDesc('version')->first();
                            PricesRelationManager::guard(fn () => app(PriceWorkflow::class)->approve($draft, Cms::user()), 'Preț aprobat');
                        }),
                    Action::make('deleteOption')->label('Șterge')->icon('heroicon-o-trash')->color('danger')
                        ->visible(fn () => Cms::canEdit() && Cms::canDelete())
                        ->requiresConfirmation()->modalHeading('Ștergi opțiunea?')
                        ->action(function (ItemOption $record) {
                            abort_unless(Cms::canEdit() && Cms::canDelete(), 403);
                            Price::where('priceable_type', $record->getMorphClass())->where('priceable_id', $record->id)->delete();
                            $record->delete();
                        }),
                ]),
            ])
            ->emptyStateHeading('Nicio opțiune')
            ->stackedOnMobile();
    }

    private function optionForm(?ItemOption $record): array
    {
        return [
            Translatable::make('title', 'Denumire', fn (string $l) => TextInput::make($l)->maxLength(190), required: true),
            Translatable::make('description', 'Descriere', fn (string $l) => Textarea::make($l)->rows(2)->maxLength(1000)),
            Translatable::editorOnly([
                Select::make('kind')->label('Tip')->options(CatalogItemForm::OPTION_KINDS)->required()->selectablePlaceholder(false),
                Toggle::make('is_structural')->label('Modificare structurală')->inline(false)
                    ->helperText('O modificare structurală cere întotdeauna ofertă; nu se calculează automat.'),
                TextInput::make('group')->label('Grup')->maxLength(60)->placeholder('ex. Terasă, Acoperiș'),
                Select::make('incompatible_with')->label('Incompatibilă cu')->multiple()
                    ->options(fn () => $this->getOwnerRecord()->options()->when($record, fn ($q) => $q->whereKeyNot($record->id))->get()
                        ->mapWithKeys(fn (ItemOption $o) => [$o->code => (string) $o->t('title', 'ro')])->all())
                    ->helperText('Clientul nu le poate alege împreună.'),
                Toggle::make('is_active')->label('Activă')->inline(false),
            ], 2),
        ];
    }

    private function saveOption(ItemOption $option, array $data): void
    {
        foreach (['title', 'description'] as $field) {
            if (! is_array($data[$field] ?? null)) {
                continue;
            }
            $value = (array) $option->getAttribute($field);
            foreach ($data[$field] as $locale => $text) {
                if (isset(Cms::locales()[$locale]) && Cms::canEditLocale($locale)) {
                    $value[$locale] = filled($text) ? HtmlSanitizer::text((string) $text) : null;
                }
            }
            $option->setAttribute($field, array_filter($value, fn ($v) => filled($v)));
        }
        if (Cms::canEdit()) {
            $structural = (bool) ($data['is_structural'] ?? false);
            $option->fill([
                'kind' => $structural ? 'quote_required' : ($data['kind'] ?? 'optional'),
                'is_structural' => $structural,
                'group' => filled($data['group'] ?? null) ? $data['group'] : null,
                'incompatible_with' => array_values((array) ($data['incompatible_with'] ?? [])) ?: null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            if (! $option->exists) {
                $code = Str::limit(Str::slug((string) ($option->title['ro'] ?? 'optiune')) ?: 'optiune', 70, '');
                $base = $code;
                $i = 2;
                while (ItemOption::where('catalog_item_id', $option->catalog_item_id)->where('code', $code)->exists()) {
                    $code = $base.'-'.$i++;
                }
                $option->code = $code;
                $option->position = ((int) ItemOption::where('catalog_item_id', $option->catalog_item_id)->max('position')) + 1;
            }
        } elseif (! $option->exists) {
            abort(403);
        }
        $option->save();
        Notification::make()->success()->title('Opțiune salvată')->send();
    }

    public static function priceLabel(ItemOption $r): string
    {
        if ($r->is_structural || $r->kind === 'quote_required') {
            return 'Necesită ofertă';
        }
        if ($r->kind === 'included') {
            return 'Inclus în preț';
        }
        $approved = $r->prices->where('approval_status', 'approved')->sortByDesc('version')->first();
        $draft = $r->prices->where('approval_status', 'draft')->sortByDesc('version')->first();

        return match (true) {
            $approved && $draft => $approved->money()?->format('ro').' (ciornă nouă de aprobat)',
            (bool) $approved => (string) $approved->money()?->format('ro'),
            (bool) $draft => PricesRelationManager::amountLabel($draft).' — de aprobat',
            default => 'Fără preț → necesită ofertă',
        };
    }
}
