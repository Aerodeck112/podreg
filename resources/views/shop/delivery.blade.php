@use('App\Domain\Shop\DeliveryResolver')
@php
    $sales = $mode === 'sales';
    $known = $check && $check->result === 'known' && $totals?->isComplete;
@endphp
<x-layouts.public :action-bar="false" :title="__('Verifică livrarea').' — '.$name" :noindex="true" body-class="shop-page">
    <x-slot:head>@include('shop.partials.head')</x-slot:head>
    <div class="shop">
    <section class="section section--paper section--tight">
        <div class="wrap stack-lg">
            <div class="stack">
                <p class="small"><a href="{{ lpath('tiny-house-22/') }}">← {{ $name }}</a></p>
                <h1 class="shop-h1">{{ __('Verifică livrarea la terenul tău') }}</h1>
                <p class="lead">{{ __('Trei răspunsuri despre locul casei. Dacă nu știi ceva, alege „Nu știu” — verificăm noi.') }}</p>
            </div>
            @if(session('shop_notice'))<div class="notice notice--warn" role="status"><p>{{ session('shop_notice') }}</p></div>@endif
            <div class="shop-box">@include('shop.partials.delivery-form', ['check' => $check])</div>
        </div>
    </section>

    @if($check)
    <section class="section section--tight" id="rezultat" aria-labelledby="rezultat-t">
        <div class="wrap shop-grid-2">
            <div class="stack">
                @if($check->result === 'known' && $totals && $totals->isComplete)
                    <h2 class="shop-h2" id="rezultat-t">{{ __('Putem livra la :loc. Iată costul, pe componente.', ['loc' => $check->locality]) }}</h2>
                    @if($check->quoted_at)<p class="notice notice--ok">{{ __('Costurile de livrare au fost confirmate de echipa PODREG') }}@if($check->quote_valid_until) {{ __('și sunt valabile până la :d', ['d' => $check->quote_valid_until->format('d.m.Y')]) }}@endif.@if($check->quote_note) {{ $check->quote_note }}@endif</p>@endif
                    <div class="shop-box">@include('shop.partials.breakdown')</div>
                    <p class="small muted">{{ __('Calculul pornește de la răspunsurile tale. Dacă la fața locului accesul sau terenul diferă, costurile de livrare se reconfirmă înainte de programare.') }}</p>
                @elseif($check->result === 'known')
                    <h2 class="shop-h2" id="rezultat-t">{{ __('Livrarea la :loc este posibilă', ['loc' => $check->locality]) }}</h2>
                    <div class="notice notice--warn"><p>{{ __('Costurile de livrare sunt cunoscute, dar prețul produsului nu este încă publicat, așa că nu afișăm un total.') }}</p></div>
                @elseif($check->result === 'not_served')
                    <h2 class="shop-h2" id="rezultat-t">{{ __('Momentan nu livrăm în această zonă') }}</h2>
                    <p>{{ __('Dacă proiectul tău este special, scrie-ne și analizăm separat.') }} <a href="{{ lpath('tiny-house-22/') }}#informare">{{ __('Cere informații') }}</a></p>
                @else
                    <h2 class="shop-h2" id="rezultat-t">{{ __('Avem nevoie de o confirmare logistică') }}</h2>
                    <div class="notice notice--warn stack">
                        <p><strong>{{ __('Nu îți putem arăta încă un total final.') }}</strong> {{ __('Cel puțin un cost obligatoriu trebuie stabilit de echipa de transport:') }}</p>
                        <ul style="margin:0;padding-left:1.1rem">@foreach($check->reasons ?? [] as $r)<li>{{ __(DeliveryResolver::REASONS[$r] ?? $r) }}</li>@endforeach</ul>
                    </div>
                    @if($totals && $totals->product)<div class="shop-box">@include('shop.partials.breakdown')</div>@endif

                    @if($requestRef)
                        <div class="notice notice--ok" role="status" tabindex="-1" data-error-summary>
                            <p><strong>{{ __('Am înregistrat cererea de confirmare logistică.') }}</strong> {{ __('Referința este') }} <strong>{{ $requestRef }}</strong>.</p>
                            <p>{{ __('Coșul tău rămâne salvat. După ce stabilim costul, îți trimitem un link cu care reiei comanda exact de aici.') }}</p>
                        </div>
                    @else
                        <div class="shop-box stack" id="cerere">
                            <h3 class="shop-h3">{{ __('Cere confirmarea logistică') }}</h3>
                            <p class="small">{{ __('Verificăm accesul și costurile pentru adresa ta și îți trimitem un link de reluare. Nu plătești nimic pentru verificare.') }}</p>
                            @include('shop.partials.errors', ['only' => ['name', 'email', 'phone', 'message', 'privacy', 'idempotency_key']])
                            @include('shop.partials.contact-form', ['action' => lpath('tiny-house-22/livrare/cerere/'), 'kind' => 'logistics', 'submit' => __('Trimite cererea de confirmare'), 'idem' => $idem, 'messageLabel' => __('Detalii despre acces sau teren')])
                        </div>
                    @endif
                @endif
            </div>

            <aside class="shop-sticky stack">
                @if($known)
                    <div class="shop-buy">
                        <p class="shop-eyebrow">{{ __('Total la destinație') }}</p>
                        <p class="shop-total">{{ $totals->gross->format(app()->getLocale()) }} <span class="small">{{ __('TVA inclus') }}</span></p>
                        @if($sales)
                            <div class="shop-actions">
                                <form method="post" action="{{ lpath('cos/adauga/') }}">@csrf<input type="hidden" name="qty" value="1">
                                    <button class="btn btn--block" type="submit" name="intent" value="buy">{{ __('Comandă acum') }}</button>
                                    @unless($inCart)<button class="btn btn--ghost btn--block" type="submit" name="intent" value="cart">{{ __('Adaugă în coș') }}</button>@endunless
                                </form>
                            </div>
                            <p class="small muted">{{ __('Plata se face prin transfer bancar, după ce primești instrucțiunile.') }}</p>
                        @else
                            <p class="small">{{ __('Comanda online nu este deschisă încă.') }}</p>
                            <a class="btn btn--block" href="{{ lpath('tiny-house-22/') }}#informare">{{ __('Cere informații') }}</a>
                        @endif
                    </div>
                @endif
                <div class="panel stack">
                    <h3 class="shop-h3">{{ __('Fotografii care ne ajută') }}</h3>
                    <ul class="small" style="margin:0;padding-left:1.1rem">@foreach(array_slice(trans('shop.guide_photos'), 0, 4) as $ph)<li>{{ $ph }}</li>@endforeach</ul>
                    <p class="small"><a href="{{ lpath('tiny-house-22/ghid-amplasare.pdf') }}">{{ __('Descarcă ghidul (PDF)') }}</a></p>
                </div>
            </aside>
        </div>
    </section>
    @endif
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
