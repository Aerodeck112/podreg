@use('App\Domain\Seo\Urls')
@php
    $feeConfirmed = (bool) setting('process.study_fee_confirmed', false);
    $feeText = setting('process.study_fee_text', __('între 500 și 1.000 RON, în funcție de complexitatea proiectului și de volumul documentației'));
@endphp
<x-layouts.public :seo="$meta" body-class="page-process">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-7)">
            <h1 class="h1">{{ __('Cum ajungi de la o estimare la contract') }}</h1>
            <p class="lead muted">{{ __('Construcțiile PODREG nu sunt produse de catalog. Fiecare proiect trece prin aceiași pași, ca bugetul să fie realist de la început.') }}</p>
        </header>

        <div class="two-col" style="align-items:start">
            <ol class="steps">
                <li class="stack">
                    <h2>{{ __('Estimare preliminară gratuită') }}</h2>
                    <p>{{ __('Folosești configuratorul sau devizul rapid de pe pagina unui model. Afli dacă direcția proiectului și nivelul investiției se potrivesc cu ce construim.') }}</p>
                    <p><a href="{{ Urls::system('configurator') }}">{{ __('Deschide configuratorul') }}</a></p>
                </li>
                <li class="stack">
                    <h2>{{ __('Ne trimiți planurile') }}</h2>
                    <p>{{ __('Planuri de arhitectură, secțiuni și memoriu tehnic, dacă le ai. Dacă ai doar o schiță, pornim de la ea.') }}</p>
                </li>
                <li class="stack">
                    <h2>{{ __('Ofertă pentru studiul tehnico-financiar') }}</h2>
                    <p>{{ __('Analizăm structura și soluția constructivă, compatibilitatea cu sistemele noastre, materialele, detaliile de execuție și logistica.') }}</p>
                    <p>{{ __('Tariful de analiză: :fee.', ['fee' => $feeText]) }}
                        {{ __('La semnarea contractului de execuție, suma se deduce integral din avans.') }}
                        @unless($feeConfirmed)<span class="chip chip--amber">{{ __('de confirmat') }}</span>@endunless</p>
                    @unless($feeConfirmed)<p class="small muted">{{ __('Valorile se confirmă în oferta de studiu pe care o primești înainte de orice plată.') }}</p>@endunless
                </li>
                <li class="stack">
                    <h2>{{ __('Deviz detaliat') }}</h2>
                    <p>{{ __('După acceptarea ofertei de studiu și confirmarea plății, primești un deviz personalizat, pe capitole, cu ce este inclus și ce nu.') }}</p>
                </li>
                <li class="stack">
                    <h2>{{ __('Contract') }}</h2>
                    <p>{{ __('Dacă devizul ți se potrivește, semnăm contractul de execuție. Tariful studiului se scade o singură dată din avans.') }}</p>
                </li>
            </ol>
            <aside class="panel stack">
                <h2 class="h3">{{ __('De ce lucrăm așa') }}</h2>
                <p>{{ __('Estimările făcute doar „din metri pătrați” duc des la diferențe între așteptări și execuție. Preferăm cifre argumentate tehnic, ca să știi din fazele inițiale ce presupune proiectul tău.') }}</p>
                <h2 class="h3">{{ __('Ce schimbă costul real') }}</h2>
                <ul class="ticks">
                    <li>{{ __('Numărul de niveluri: mansarda sau etajul adaugă planșee, scări și structură de acoperiș.') }}</li>
                    <li>{{ __('Tipul de structură: lemn masiv, lemn profilat sau structură cu izolație.') }}</li>
                    <li>{{ __('Terenul și accesul: fundația și transportul depind de amplasament.') }}</li>
                </ul>
                <p class="small muted">{{ __('Nu aplicăm multiplicatori automați pentru acestea. Le calculăm pe proiect.') }}</p>
                <a class="btn" href="{{ Urls::system('contact') }}">{{ __('Trimite-ne planurile') }}</a>
            </aside>
        </div>
        <div style="margin-top:var(--s-7);max-width:48rem">@include('public.partials.faq', ['answers' => []])</div>
    </div>
</x-layouts.public>
