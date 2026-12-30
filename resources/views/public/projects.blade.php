@use('App\View\ItemPresenter')
@use('App\Domain\Seo\Urls')
@php $base = Urls::system('projects'); $q = fn (array $p) => $base.(array_filter($p) ? '?'.http_build_query(array_filter($p)) : ''); @endphp
<x-layouts.public :seo="$meta" body-class="page-projects">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-6)">
            <h1 class="h1">{{ __('Proiecte din lemn masiv, în România și în Europa') }}</h1>
            <p class="lead muted">{{ __('Lucrări documentate, cu țara și tipul construcției. Sunt exemple de ce am construit, nu produse pe stoc.') }}</p>
        </header>

        <div class="stack" style="margin-bottom:var(--s-6)">
            @if($countries->count() > 0)
                <nav class="filters" aria-label="{{ __('Filtrează după țară') }}">
                    <a class="filter" href="{{ $q(['tip' => $activeType]) }}" @if($activeCountry === '') aria-current="true" @endif>{{ __('Toate țările') }}</a>
                    @foreach($countries as $c)<a class="filter" rel="nofollow" href="{{ $q(['tara' => $c, 'tip' => $activeType]) }}" @if($activeCountry === $c) aria-current="true" @endif>{{ ItemPresenter::country($c) }}</a>@endforeach
                </nav>
            @endif
            @if($types->count() > 1)
                <nav class="filters" aria-label="{{ __('Filtrează după tipul construcției') }}">
                    <a class="filter" href="{{ $q(['tara' => $activeCountry]) }}" @if($activeType === '') aria-current="true" @endif>{{ __('Toate tipurile') }}</a>
                    @foreach($types as $t)<a class="filter" rel="nofollow" href="{{ $q(['tara' => $activeCountry, 'tip' => $t->value]) }}" @if($activeType === $t->value) aria-current="true" @endif>{{ __($t->label()) }}</a>@endforeach
                </nav>
            @endif
        </div>

        @if($projects->isNotEmpty())
            <div class="grid-cards">@foreach($projects as $item)<x-item-card :item="$item" heading="h2" />@endforeach</div>
        @else
            <p class="notice">{{ __('Niciun proiect nu se potrivește cu filtrele alese.') }} <a href="{{ $base }}">{{ __('Arată toate proiectele') }}</a></p>
        @endif

        @if($pins->isNotEmpty())
            <section class="stack" style="margin-top:var(--s-8)" data-map aria-labelledby="harta-title">
                <h2 class="h2" id="harta-title">{{ __('Pe hartă') }}</h2>
                <p class="muted">{{ __('Apar doar lucrările cu locația verificată. Harta se încarcă la cerere, de la OpenStreetMap.') }}</p>
                <script type="application/json" data-pins>@json($pins)</script>
                <p><button type="button" class="btn btn--ghost" data-map-load data-label="{{ __('Harta proiectelor') }}">{{ __('Arată harta') }}</button></p>
                <noscript><ul>@foreach($pins as $p)<li><a href="{{ $p['url'] }}">{{ $p['title'] }}</a></li>@endforeach</ul></noscript>
            </section>
        @endif
    </div>
</x-layouts.public>
