{{-- Strat peste conținutul original: tipul construcției, stadiul (doar confirmat) și prețul, pentru modelul la care trimite butonul. --}}
@props(['item'])
@use('App\View\ItemPresenter')
@php $price = ItemPresenter::price($item); @endphp
<p class="item-meta">
    @if($item->construction_type)<span class="chip"><span class="sr-only">{{ __('Tip construcție') }}: </span>{{ __($item->construction_type->label()) }}</span>@endif
    @if(ItemPresenter::stageConfirmed($item))<span class="chip chip--stage"><span class="sr-only">{{ __('Stadiu livrare') }}: </span>{{ __($item->delivery_stage->label()) }}</span>@endif
    @if($price['state'] === 'public')
        <span>@if($price['from']){{ __('de la') }} @endif<strong class="nums">{{ $price['amount'] }}</strong> <span class="small muted">{{ $price['vat'] }}@if($price['terms']), {{ $price['terms'] }}@endif</span></span>
    @elseif($price['state'] === 'raw')
        <span><strong class="nums" data-price-raw>{{ $price['amount'] }}</strong> <span class="small muted">{{ __('preț afișat ca pe site') }}</span></span>
    @endif
</p>
