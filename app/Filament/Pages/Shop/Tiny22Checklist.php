<?php

namespace App\Filament\Pages\Shop;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\ShopException;
use App\Domain\Shop\SkuChecklist;
use App\Domain\Shop\SkuReadiness;
use App\Filament\Resources\Shop\Support\Shop;
use App\Models\Shop\Sku;
use App\Models\Shop\SkuChecklistItem;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/**
 * „Tiny 22 — checklist”: cele 22 de puncte care trebuie completate și validate înainte de activarea vânzării.
 * Activarea este refuzată cât timp lipsește un punct obligatoriu sau o condiție de sistem (preț, TVA, IBAN, termeni, stoc).
 */
class Tiny22Checklist extends Page
{
    protected static ?string $slug = 'magazin/tiny-22-checklist';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|\UnitEnum|null $navigationGroup = Shop::GROUP;

    protected static ?string $navigationLabel = 'Tiny 22 — checklist';

    protected static ?string $title = 'Tiny 22 — checklist de publicare';

    protected static ?int $navigationSort = 5;

    protected string $view = 'shop.filament.checklist';

    /** @var array<int,string> note în curs de editare, pe id de punct */
    public array $notes = [];

    public static function canAccess(): bool
    {
        return Gate::allows('shop.view');
    }

    public static function getNavigationBadge(): ?string
    {
        $sku = Sku::tiny22();
        if (! $sku) {
            return null;
        }
        $n = count(app(SkuChecklist::class)->pending($sku));

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Puncte nevalidate';
    }

    public function mount(): void
    {
        $sku = $this->sku();
        if ($sku) {
            app(SkuChecklist::class)->ensure($sku);
            $this->notes = $sku->checklist()->pluck('value_note', 'id')->map(fn ($v) => (string) $v)->all();
        }
    }

    protected function sku(): ?Sku
    {
        return Sku::tiny22();
    }

    public function canManage(): bool
    {
        return Gate::allows('shop.manage');
    }

    private function item(int $id): SkuChecklistItem
    {
        return SkuChecklistItem::where('sku_id', $this->sku()->id)->findOrFail($id);
    }

    private function guarded(\Closure $fn, string $ok): void
    {
        abort_unless($this->canManage(), 403);
        Shop::run($fn, $ok);
        app(CampaignGate::class)->sync();
    }

    public function saveNote(int $id): void
    {
        $note = trim((string) ($this->notes[$id] ?? ''));
        if ($note === '') {
            Notification::make()->warning()->title('Scrie ce s-a completat și unde este documentul')->send();

            return;
        }
        $this->guarded(fn () => app(SkuChecklist::class)->complete($this->item($id), auth()->user(), mb_substr($note, 0, 2000)), 'Punct completat — așteaptă validarea');
    }

    public function validateItem(int $id): void
    {
        $this->guarded(fn () => app(SkuChecklist::class)->validate($this->item($id), auth()->user()), 'Punct validat');
    }

    public function invalidateItem(int $id): void
    {
        $this->guarded(fn () => app(SkuChecklist::class)->invalidate($this->item($id), auth()->user()), 'Validare retrasă');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('activate')->label('Activează vânzarea')->icon('heroicon-o-bolt')->color('success')
                ->visible(fn () => $this->canManage() && $this->sku()?->status !== 'active')
                ->requiresConfirmation()
                ->modalDescription('Din acest moment clienții pot plasa comenzi cu transfer bancar. Activarea este refuzată dacă lipsește un punct obligatoriu.')
                ->action(function (): void {
                    try {
                        app(SkuReadiness::class)->activate($this->sku(), auth()->user());
                        app(CampaignGate::class)->sync();
                        Notification::make()->success()->title('Vânzarea este activă')->send();
                    } catch (ShopException $e) {
                        Notification::make()->danger()->title('Activare blocată')->body($e->getMessage())->persistent()->send();
                    }
                }),
            Action::make('pause')->label('Oprește vânzarea')->icon('heroicon-o-pause')->color('danger')
                ->visible(fn () => $this->canManage() && $this->sku()?->status === 'active')
                ->requiresConfirmation()
                ->modalDescription('Pagina rămâne vizibilă ca informare; nu se mai pot plasa comenzi. Comenzile existente nu sunt afectate.')
                ->action(fn () => $this->guarded(fn () => app(SkuReadiness::class)->pause($this->sku(), auth()->user()), 'Vânzare oprită')),
            Action::make('infoOn')->label('Pornește campania informativă')->icon('heroicon-o-information-circle')->color('gray')
                ->visible(fn () => $this->canManage() && $this->sku() && ! $this->sku()->info_campaign_enabled && $this->sku()->status === 'draft')
                ->requiresConfirmation()
                ->modalDescription('Pagina devine publică FĂRĂ comandă și fără date de plată: doar prezentare, verificare de livrare și cerere de informare. Cere datele de prezentare validate.')
                ->action(fn () => $this->guarded(fn () => app(SkuReadiness::class)->setInfoCampaign($this->sku(), auth()->user(), true), 'Campanie informativă pornită')),
            Action::make('infoOff')->label('Oprește campania informativă')->color('gray')
                ->visible(fn () => $this->canManage() && (bool) $this->sku()?->info_campaign_enabled)
                ->requiresConfirmation()
                ->action(fn () => $this->guarded(fn () => app(SkuReadiness::class)->setInfoCampaign($this->sku(), auth()->user(), false), 'Campanie informativă oprită')),
            Action::make('preview')->label('Previzualizare')->icon('heroicon-o-eye')->color('gray')
                ->visible(fn () => $this->sku() !== null)
                ->url(fn () => URL::temporarySignedRoute('shop.preview', now()->addHours(2)))->openUrlInNewTab(),
        ];
    }

    protected function getViewData(): array
    {
        $sku = $this->sku();
        if (! $sku) {
            return ['sku' => null];
        }
        $readiness = app(SkuReadiness::class);
        $items = $sku->checklist()->with(['completedBy', 'validatedBy'])->orderBy('position')->get();

        return [
            'sku' => $sku,
            'groups' => ['presentation' => 'Date de prezentare (necesare și pentru campania informativă)', 'commercial' => 'Date comerciale (necesare pentru comandă)'],
            'items' => $items,
            'labels' => SkuChecklist::ITEMS,
            'done' => $items->whereNotNull('validated_at')->count(),
            'mode' => $readiness->mode($sku, 'ro'),
            'blockers' => $readiness->transferBlockers($sku, 'ro', true),
            'presentationReady' => $readiness->presentationReady($sku),
            'canManage' => $this->canManage(),
        ];
    }
}
