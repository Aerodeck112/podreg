<?php

namespace App\Filament\Resources\Shop\Skus\Pages;

use App\Domain\Offers\MoneyInput;
use App\Domain\Shop\Audit;
use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\SkuReadiness;
use App\Filament\Pages\Shop\Tiny22Checklist;
use App\Filament\Resources\Shop\Skus\SkuResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSku extends EditRecord
{
    protected static string $resource = SkuResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->c('name', 'ro') ?: $this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checklist')->label('Checklist de publicare')->icon('heroicon-o-clipboard-document-check')->color('gray')->url(Tiny22Checklist::getUrl()),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $sheet = $data['content']['ro'] ?? [];
        foreach (array_keys(SkuResource::LIST_FIELDS) as $key) {
            $sheet[$key] = implode("\n", (array) ($sheet[$key] ?? []));
        }
        $sheet['faq'] = implode("\n", array_map(fn ($f) => (empty($f['launch']) ? '' : '[lansare] ').(empty($f['transfer']) ? '' : '[transfer] ').($f['q'] ?? '').' | '.($f['a'] ?? ''), array_filter((array) ($sheet['faq'] ?? []), 'is_array')));
        $data['sheet'] = $sheet;
        $data['deposit_fixed'] = MoneyInput::fromMinor($data['deposit_fixed_minor'] ?? null);
        $data['deposit_percent'] = isset($data['deposit_percent_bp']) ? rtrim(rtrim(number_format($data['deposit_percent_bp'] / 100, 2, ',', ''), '0'), ',') : null;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $before = $record->only(['deposit_type', 'deposit_fixed_minor', 'deposit_currency', 'reservation_hours', 'reservation_no_expiry', 'launch_limit', 'launch_offline_contracts', 'launch_show_remaining', 'backorder_enabled', 'lead_time_days', 'delivery_mode', 'content', 'stock_qty', 'deposit_type', 'deposit_fixed_minor', 'deposit_percent_bp', 'payment_currency', 'reservation_hours', 'published_locales', 'allow_full_payment']);
        $sheet = [];
        foreach (array_keys(SkuResource::TEXT_FIELDS) as $key) {
            $value = trim((string) ($data['sheet'][$key] ?? ''));
            if ($value !== '') {
                $sheet[$key] = $value;
            }
        }
        foreach (array_keys(SkuResource::LIST_FIELDS) as $key) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['sheet'][$key] ?? '')))));
            if ($lines !== []) {
                $sheet[$key] = $lines;
            }
        }
        $faq = [];
        foreach (preg_split('/\R/', (string) ($data['sheet']['faq'] ?? '')) as $line) {
            [$q, $a] = array_map('trim', explode('|', $line, 2) + [1 => '']);
            $launchOnly = str_contains($q, '[lansare]');
            $transferOnly = str_contains($q, '[transfer]');
            $q = trim(str_replace(['[lansare]', '[transfer]'], '', $q));
            if ($q !== '' && $a !== '') {
                $faq[] = ($launchOnly ? ['launch' => true] : []) + ($transferOnly ? ['transfer' => true] : []) + ['q' => $q, 'a' => $a];
            }
        }
        if ($faq !== []) {
            $sheet['faq'] = $faq;
        }
        $int = fn (string $key) => ($data[$key] ?? null) === null || $data[$key] === '' ? null : (int) $data[$key];
        $content = $record->content ?? [];
        $content['ro'] = $sheet;
        $type = $data['deposit_type'] ?? null;

        $record->forceFill([
            'content' => $content,
            'published_locales' => array_values($data['published_locales'] ?? []),
            'launch_limit' => $int('launch_limit'),
            'launch_offline_contracts' => $int('launch_offline_contracts') ?? 0,
            'launch_show_remaining' => (bool) ($data['launch_show_remaining'] ?? false),
            'backorder_enabled' => (bool) ($data['backorder_enabled'] ?? false),
            'lead_time_days' => $int('lead_time_days'),
            'delivery_mode' => array_key_exists($data['delivery_mode'] ?? '', SkuResource::DELIVERY_MODES) ? $data['delivery_mode'] : 'zones',
            'stock_qty' => ($data['stock_qty'] ?? '') === '' || $data['stock_qty'] === null ? null : (int) $data['stock_qty'],
            'capacity_per_month' => ($data['capacity_per_month'] ?? null) === null || $data['capacity_per_month'] === '' ? null : (int) $data['capacity_per_month'],
            'capacity_note' => $data['capacity_note'] ?? null,
            'deposit_type' => $type,
            'deposit_fixed_minor' => $type === 'fixed' ? MoneyInput::toMinor($data['deposit_fixed'] ?? '', 'data.deposit_fixed', false) : null,
            'deposit_percent_bp' => $type === 'percent' ? MoneyInput::percentToBp($data['deposit_percent'] ?? '', 'data.deposit_percent') : null,
            'allow_full_payment' => (bool) ($data['allow_full_payment'] ?? true),
            'payment_currency' => $data['payment_currency'] ?? null,
            'deposit_currency' => $type === 'fixed' ? ($data['deposit_currency'] ?? null) : null,
            'reservation_no_expiry' => (bool) ($data['reservation_no_expiry'] ?? false),
            'reservation_hours' => ! empty($data['reservation_no_expiry']) || ($data['reservation_hours'] ?? null) === null || $data['reservation_hours'] === '' ? null : (int) $data['reservation_hours'],
        ])->save();

        Audit::log('shop.sku.updated', $record, $before, $record->only(array_keys($before)), auth()->id());
        // dacă o condiție obligatorie a dispărut, produsul activ trece automat pe „oprit” (pagina devine informativă)
        app(SkuReadiness::class)->enforce($record->fresh());
        app(CampaignGate::class)->sync();

        return $record;
    }
}
