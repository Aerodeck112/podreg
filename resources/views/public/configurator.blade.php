@use('App\Domain\Seo\Urls')
<x-layouts.public :seo="$meta" body-class="page-configurator" :action-bar="false">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <div class="two-col" style="align-items:start">
            @if($sections)
                <div class="stack-lg">
                    <header><h1 class="h1">{{ $h1 }}</h1></header>
                    <div class="content content--side">@include('public.partials.content', ['sections' => $sections, 'galleryTitle' => $h1, 'formMode' => 'skip'])</div>
                </div>
            @else
            <div class="stack-lg">
                <header class="stack">
                    <h1 class="h1">{{ __('Configurator cabane și case din lemn') }}</h1>
                    <p class="lead muted">{{ __('Alege suprafața construită și primești pe e-mail o estimare orientativă. Gratuit și fără obligații.') }}</p>
                </header>
                <div class="stack">
                    <h2 class="h3">{{ __('Ce conține estimarea') }}</h2>
                    <ul class="ticks">
                        <li>{{ __('Pachetul de automontaj: materialele din lemn și manopera de premontaj din atelier.') }}</li>
                        <li>{{ __('Predare la Răstolița, județul Mureș (EXW).') }}</li>
                    </ul>
                    <h2 class="h3" style="margin-top:var(--s-5)">{{ __('Ce nu conține') }}</h2>
                    <ul class="crosses">
                        <li>{{ __('Transportul la amplasament și montajul pe teren.') }}</li>
                        <li>{{ __('Fundația, instalațiile și finisajele.') }}</li>
                    </ul>
                </div>
                <p class="notice small">{{ __('Estimarea pornește doar de la suprafață. Numărul de niveluri și tipul de structură schimbă costul real, de aceea le analizăm pe proiect, în pasul următor.') }}
                    <a href="{{ Urls::system('process') }}">{{ __('Vezi procesul complet') }}</a></p>
            </div>
            @endif
            <div class="panel">
                <h2 class="h3" style="margin-bottom:var(--s-4)">{{ __('Cere estimarea') }}</h2>
                @include('public.partials.lead-form', ['form' => 'configurator', 'item' => null])
            </div>
        </div>
    </div>
</x-layouts.public>
