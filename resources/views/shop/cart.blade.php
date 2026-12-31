<x-layouts.public :action-bar="false" :title="__('Coșul tău')" :noindex="true" body-class="shop-page">
    <x-slot:head>@include('shop.partials.head')</x-slot:head>
    <div class="shop">
    <section class="section section--paper section--tight">
        <div class="wrap stack-lg">
            <h1 class="shop-h1">{{ __('Coșul tău') }}</h1>
            @if(session('shop_notice'))<div class="notice notice--warn" role="status"><p>{{ session('shop_notice') }}</p></div>@endif
            @if(! $line)
                <div class="shop-box stack">
                    <p>{{ __('Coșul este gol.') }}</p>
                    <p><a class="btn" href="{{ lpath('tiny-house-22/') }}">{{ __('Vezi casa de 22 m²') }}</a></p>
                </div>
            @else
                <div class="shop-grid-2">
                    <div class="stack">
                        <div class="shop-box">@include('shop.partials.breakdown')</div>
                        <form method="post" action="{{ lpath('cos/goleste/') }}">@csrf<button class="link-btn" type="submit">{{ __('Golește coșul') }}</button></form>
                    </div>
                    <aside class="shop-buy">
                        @if($mode !== 'sales')
                            <p>{{ __('Comanda online nu este deschisă încă.') }}</p>
                            <a class="btn btn--block" href="{{ lpath('tiny-house-22/') }}#informare">{{ __('Cere informații') }}</a>
                        @elseif($totals->isComplete)
                            <p class="shop-eyebrow">{{ $totals->deliverySeparate ? __('Total casă, fără transport') : __('Total la destinație') }}</p>
                            <p class="shop-total">{{ $totals->gross->format(app()->getLocale()) }} <span class="small">{{ __('TVA inclus') }}</span></p>
                            <a class="btn btn--block" href="{{ lpath('finalizare-comanda/') }}">{{ __('Continuă spre comandă') }}</a>
                            <p class="small muted">{{ __('Fără cont. Plata se face prin transfer bancar.') }}</p>
                        @else
                            <p><strong>{{ __('Mai avem nevoie de verificarea livrării.') }}</strong> {{ __('Fără ea nu putem calcula totalul.') }}</p>
                            <a class="btn btn--block" href="{{ lpath('tiny-house-22/livrare/') }}">{{ __('Verifică livrarea') }}</a>
                        @endif
                    </aside>
                </div>
            @endif
        </div>
    </section>
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
