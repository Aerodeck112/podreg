{{-- Defalcare separată: produs, opțiuni, transport, macara, montaj, taxe, total. $totals: App\Domain\Shop\ShopTotals, $check: DeliveryCheck|null --}}
@php
    $l = app()->getLocale();
    $fmt = fn ($m) => $m?->format($l);
    $complete = $totals->isComplete;
    $deliveryKnown = $check && $check->result === 'known' && ! in_array('delivery', $totals->missing, true);
    $quote = '<span class="shop-quote">'.e(__('Necesită cotare')).'</span>';
    $na = '<span class="muted">'.e(__('nu se aplică')).'</span>';
    $separate = $totals->deliverySeparate;
@endphp
<div class="table-wrap">
<table class="breakdown">
    <caption>{{ $separate ? __('Prețul casei') : ($complete ? __('Cost la destinație') : __('Ce știm până acum')) }}</caption>
    <tbody>
        <tr><th scope="row">{{ $name }}@if($totals->qty > 1) × {{ $totals->qty }}@endif <span class="tag">{{ __('Produs') }}</span></th><td>{{ $fmt($totals->product) ?? '—' }}</td></tr>
        <tr><th scope="row">{{ __('Opțiuni') }} <span class="tag">{{ __('nicio opțiune selectată') }}</span></th><td>{{ $totals->options ? $fmt($totals->options) : '—' }}</td></tr>
        @if($separate)
        <tr><th scope="row">{{ __('Transport și descărcare') }}</th><td><span class="shop-quote">{{ __('Se calculează separat') }}</span></td></tr>
        @else
        <tr><th scope="row">{{ __('Transport') }}@if($deliveryKnown && $check) <span class="tag">{{ $check->locality }}@if($check->postal_code), {{ $check->postal_code }}@endif</span>@endif</th><td>{!! $totals->transport ? e($fmt($totals->transport)) : $quote !!}</td></tr>
        <tr><th scope="row">{{ __('Macara / descărcare') }}</th><td>{!! $totals->crane ? e($fmt($totals->crane)) : ($deliveryKnown ? $na : $quote) !!}</td></tr>
        <tr><th scope="row">{{ __('Amplasare / montaj') }}</th><td>{!! $totals->assembly ? e($fmt($totals->assembly)) : ($deliveryKnown ? $na : $quote) !!}</td></tr>
        @endif
        @if($complete)
            @if($totals->vatMode === 'excluded')
                <tr class="shop-sub"><th scope="row">{{ __('Subtotal fără TVA') }}</th><td>{{ $fmt($totals->net) }}</td></tr>
                <tr class="shop-sub"><th scope="row">{{ __('TVA') }} ({{ rtrim(rtrim(number_format($totals->vatRateBp / 100, 2, ',', ''), '0'), ',') }}%)</th><td>{{ $fmt($totals->vat) }}</td></tr>
            @elseif($totals->vat)
                <tr class="shop-sub"><th scope="row">{{ __('din care TVA') }} ({{ rtrim(rtrim(number_format($totals->vatRateBp / 100, 2, ',', ''), '0'), ',') }}%)</th><td>{{ $fmt($totals->vat) }}</td></tr>
            @endif
        @endif
    </tbody>
    @if($complete)
    <tfoot>
        <tr><th scope="row">{{ $separate ? __('Total casă') : __('Total') }} <span class="tag">{{ __('TVA inclus') }}</span></th><td>{{ $fmt($totals->gross) }}</td></tr>
    </tfoot>
    @endif
</table>
</div>
@if($separate && $complete)
<p class="small muted" style="margin-top:.75rem">{{ __('Transportul și descărcarea nu sunt incluse în acest total: se calculează separat, în funcție de locație.') }}</p>
@endif
@unless($complete)
<p class="small muted" style="margin-top:.75rem">{{ __('Nu afișăm un total: lipsește cel puțin un cost obligatoriu. Suma de mai sus nu este prețul final.') }}</p>
@endunless
