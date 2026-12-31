<x-layouts.public :action-bar="false" :title="__('Case de 22 m² pentru pensiuni și comenzi multiple')" :description="__('Pentru pensiuni, campinguri și proiecte cu mai multe unități nu folosim coșul. Spune-ne ce plănuiești și revenim cu o propunere pe etape.')" :canonical="\App\Domain\Shop\ShopUrl::abs('tiny-house-22/pensiuni-comenzi-multiple/')" body-class="shop-page">
    <x-slot:head>@include('shop.partials.head')</x-slot:head>
    <div class="shop">
    <section class="section section--paper section--tight">
        <div class="wrap shop-grid-2">
            <div class="stack" id="cerere">
                <p class="small"><a href="{{ lpath('tiny-house-22/') }}">← {{ $name }}</a></p>
                <h1 class="shop-h1">{{ __('Mai multe case, o singură discuție') }}</h1>
                <p class="lead">{{ __('Pentru pensiuni, campinguri și proiecte cu mai multe unități nu folosim coșul. Spune-ne ce plănuiești și revenim cu o propunere pe etape.') }}</p>
                @if(session('shop_inquiry_ref'))
                    <div class="notice notice--ok" role="status" tabindex="-1" data-error-summary>
                        <p><strong>{{ __('Am înregistrat cererea ta.') }}</strong> {{ __('Referința este') }} <strong>{{ session('shop_inquiry_ref') }}</strong>. {{ __('Te contactăm pe e-mailul sau telefonul lăsat.') }}</p>
                    </div>
                @else
                    @include('shop.partials.errors', ['only' => ['name', 'email', 'phone', 'units', 'message', 'privacy', 'idempotency_key']])
                    @include('shop.partials.contact-form', ['action' => lpath('tiny-house-22/informare/'), 'kind' => 'b2b', 'submit' => __('Trimite cererea'), 'idem' => $idem, 'messageLabel' => __('Spune-ne despre proiect')])
                @endif
            </div>
            <aside class="panel stack">
                <h2 class="shop-h3">{{ __('Ce stabilim împreună') }}</h2>
                <ul class="ticks small">
                    <li>{{ __('Câte unități și în ce ordine le dorești') }}</li>
                    <li>{{ __('Accesul și pregătirea terenului pentru fiecare amplasament') }}</li>
                    <li>{{ __('Calendarul de livrare, în funcție de capacitatea confirmată') }}</li>
                    <li>{{ __('Condițiile comerciale, în ofertă scrisă') }}</li>
                </ul>
                <p class="small muted">{{ __('Nu promitem termene sau prețuri de volum înainte de analiza cererii.') }}</p>
            </aside>
        </div>
    </section>
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
