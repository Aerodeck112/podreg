<?php

namespace App\Domain\Shop;

use App\Models\Shop\Sku;
use App\Models\Shop\SkuChecklistItem;
use App\Models\User;

/**
 * Checklist de publicare (mandat §7). „presentation” = date de prezentare (suficiente pentru campania informativă);
 * „commercial” = tot ce e necesar pentru a accepta comenzi și transfer bancar.
 */
final class SkuChecklist
{
    /** key => [group, label, hint] */
    public const ITEMS = [
        'name' => ['presentation', 'Numele produsului', 'Denumirea comercială aprobată a casei de 22 m².'],
        'distinct_name' => ['presentation', 'Nume distinct față de celelalte case mici', 'Numele se deosebește clar de „Tiny House Caransebeș” (kit de automontaj, 22,04 m²) și de „Tiny House 23” — de decis de proprietar.'],
        'area_nature' => ['presentation', 'Natura celor 22 m²', 'Suprafață utilă sau construită — conform planului semnat.'],
        'plan' => ['presentation', 'Planul', 'Plan real, cu cote, al produsului livrat.'],
        'transport_dimensions' => ['presentation', 'Dimensiunile de transport', 'Lungime, lățime, înălțime și masă la transport.'],
        'images' => ['presentation', 'Imagini reale', 'Fotografii ale produsului real (fără randări prezentate ca fotografii), cu drepturi de folosire.'],
        'equipment' => ['presentation', 'Dotări', 'Lista exactă a ceea ce vine cu casa.'],
        'insulation' => ['presentation', 'Izolație', 'Alcătuirea pereților, pardoselii și acoperișului.'],
        'heating' => ['presentation', 'Încălzire', 'Soluția de încălzire livrată sau pregătită.'],
        'furniture' => ['presentation', 'Mobilier', 'Ce mobilier este inclus și ce nu.'],
        'consumption' => ['presentation', 'Consumuri validate', 'Consumuri măsurate sau calculate, cu sursă.'],
        'connections' => ['presentation', 'Cerințe de racordare validate', 'Apă, curent, evacuare: ce pregătește clientul.'],
        'warranty' => ['commercial', 'Garanție', 'Durată și condiții, conform documentelor.'],
        'zones' => ['commercial', 'Zone de livrare', 'Țări/zone deservite, definite în „Zone de livrare”.'],
        'costs' => ['commercial', 'Costuri de transport, macara și montaj', 'Costuri pe zonă sau „necesită cotare”.'],
        'capacity' => ['commercial', 'Capacitate', 'Câte unități pot fi livrate și în ce ritm.'],
        'availability' => ['commercial', 'Disponibilitate', 'Stocul curent și termenul primei etape.'],
        'price' => ['commercial', 'Preț', 'Preț aprobat, cu valabilitate.'],
        'tax' => ['commercial', 'Tratament fiscal', 'TVA inclus/exclus și cota aplicabilă, confirmate de contabilitate.'],
        'deposit' => ['commercial', 'Avans', 'Regula de avans (fix/procentual/integral) și termenul de rezervare.'],
        'terms' => ['commercial', 'Condiții', 'Termeni și condiții de vânzare, versiune aprobată.'],
        'beneficiary' => ['commercial', 'Beneficiar', 'Denumirea exactă a beneficiarului plății.'],
        'iban' => ['commercial', 'IBAN', 'Cont bancar activ, aprobat, în moneda de plată.'],
    ];

    public function ensure(Sku $sku): void
    {
        $pos = 0;
        foreach (self::ITEMS as $key => [$group]) {
            SkuChecklistItem::firstOrCreate(['sku_id' => $sku->id, 'key' => $key], ['group' => $group, 'is_required' => true, 'position' => ++$pos]);
        }
    }

    public function complete(SkuChecklistItem $item, User $user, ?string $note): void
    {
        $before = $item->only(['value_note', 'completed_by', 'completed_at', 'validated_by', 'validated_at']);
        // o modificare a conținutului anulează validarea anterioară
        $item->forceFill(['value_note' => $note, 'completed_by' => $user->id, 'completed_at' => now(), 'validated_by' => null, 'validated_at' => null])->save();
        Audit::log('shop.checklist.completed', $item, $before, $item->only(array_keys($before)), $user->id);
    }

    public function validate(SkuChecklistItem $item, User $user): void
    {
        if (! $user->allows('shop.manage')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să validezi puncte din checklist.'));
        }
        if (! $item->completed_at) {
            throw new ShopException('not_completed', __('Punctul trebuie completat înainte de validare.'));
        }
        $item->forceFill(['validated_by' => $user->id, 'validated_at' => now()])->save();
        Audit::log('shop.checklist.validated', $item, null, ['key' => $item->key], $user->id);
    }

    public function invalidate(SkuChecklistItem $item, User $user): void
    {
        $item->forceFill(['validated_by' => null, 'validated_at' => null])->save();
        Audit::log('shop.checklist.invalidated', $item, null, ['key' => $item->key], $user->id);
        app(SkuReadiness::class)->enforce($item->sku);
    }

    /** @return string[] chei obligatorii nevalidate din grup (sau din toate grupurile) */
    public function pending(Sku $sku, ?string $group = null): array
    {
        $this->ensure($sku);

        return $sku->checklist()->where('is_required', true)->whereNull('validated_at')
            ->when($group, fn ($q) => $q->where('group', $group))->pluck('key')->all();
    }
}
