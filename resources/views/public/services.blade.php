@use('App\Domain\Seo\Urls')
<x-layouts.public :seo="$meta" body-class="page-services">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-7)">
            <h1 class="h1">{{ __('Ce facem la PODREG') }}</h1>
            <p class="lead muted">{{ __('Producem în atelierul din Răstolița construcții din lemn masiv și le pregătim pentru montaj, în România și în Europa.') }}</p>
        </header>
        <div class="two-col">
            <section class="stack">
                <h2 class="h3">{{ __('Producție și premontaj') }}</h2>
                <p>{{ __('Debităm, profilăm și îmbinăm lemnul în atelier. Structura este asamblată de probă, marcată și pregătită pentru transport.') }}</p>
            </section>
            <section class="stack">
                <h2 class="h3">{{ __('Kituri pentru automontaj') }}</h2>
                <p>{{ __('Primești elementele din lemn pregătite, cu predare la Răstolița (EXW). Transportul și montajul pe teren se calculează separat.') }}</p>
            </section>
            <section class="stack">
                <h2 class="h3">{{ __('Proiecte personalizate') }}</h2>
                <p>{{ __('Pornim de la planurile tale sau de la un model existent și facem analiza tehnico-financiară înainte de deviz.') }}
                    <a href="{{ Urls::system('process') }}">{{ __('Vezi pașii') }}</a></p>
            </section>
            <section class="stack">
                <h2 class="h3">{{ __('Ce construim') }}</h2>
                <ul class="ticks">@foreach($categories as $c)<li><a href="{{ Urls::url($c) }}">{{ \App\View\Nav::categoryName($c) }}</a></li>@endforeach</ul>
            </section>
        </div>
        <div class="cta-block on-dark" style="margin-top:var(--s-8)">
            <div class="stack"><h2 class="h3">{{ __('Ai un proiect sau o schiță?') }}</h2><p>{{ __('Trimite-le și îți spunem ce putem face și în ce pași.') }}</p></div>
            <a class="btn btn--lime" href="{{ Urls::system('contact') }}">{{ __('Scrie-ne') }}</a>
        </div>
    </div>
</x-layouts.public>
