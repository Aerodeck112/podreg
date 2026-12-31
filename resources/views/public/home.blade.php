@use('App\View\Img')
@use('App\Domain\Seo\Urls')
@php
    $housesUrl = ($c = $categories->firstWhere('code', 'cabane-case')) ? Urls::url($c) : Urls::system('projects');
    $smallUrl = ($c = $categories->firstWhere('code', 'casute')) ? Urls::url($c) : Urls::system('configurator');
@endphp
<x-layouts.public :seo="$meta" body-class="page-home" bar-hide-over=".doors">
    <section class="hero on-dark" aria-labelledby="hero-title">
        <div class="hero__media">
            @if($hero)
                <picture>
                    @if($hero->webpSrcset)<source type="image/webp" srcset="{{ $hero->webpSrcset }}" sizes="100vw">@endif
                    <img src="{{ $hero->src }}" alt="{{ $hero->alt }}" width="{{ $hero->w }}" height="{{ $hero->h }}" fetchpriority="high" decoding="async">
                </picture>
            @endif
        </div>
        <div class="wrap hero__body">
            <h1 class="display" id="hero-title">{{ __('Case din lemn masiv, făcute în Răstolița.') }}</h1>
            @if($heroLines)
                {{-- textul primului cadru din sliderul original --}}
                <p>@foreach($heroLines as $line){{ $line }}@if(! $loop->last)<br>@endif @endforeach</p>
            @else
            <p>
                @if($tinyActive)
                    {{ __('Alege un proiect pe care îl adaptăm terenului tău sau vezi ce presupune livrarea unei case de 22 m².') }}
                @else
                    {{ __('Alege un proiect pe care îl adaptăm terenului tău sau vezi modelele mici, pregătite ca kit pentru automontaj.') }}
                @endif
            </p>
            @endif
        </div>
    </section>

    <div class="wrap">
        <nav class="doors" aria-label="{{ __('De unde pornești') }}">
            <a class="door door--a on-dark" href="{{ $housesUrl }}" data-track="cta_click" data-track-params='{"cta":"hero_custom_project"}'>
                <span class="door__title">{{ __('Vreau o casă pe proiectul meu') }}</span>
                <span class="door__text">{{ __('Pornești de la un model sau de la schița ta și vezi estimarea direct în pagină.') }}</span>
                <span class="door__cta">{{ __('Explorează casele') }}</span>
                <span class="door__arrow" aria-hidden="true">→</span>
            </a>
            <a class="door door--b" href="{{ $tinyActive && $tinyUrl ? $tinyUrl : $smallUrl }}" data-track="cta_click" data-track-params='{"cta":"hero_ready_house"}'>
                <span class="door__title">{{ __('Am teren și caut o casă gata de livrare') }}</span>
                <span class="door__text">
                    @if($tinyActive){{ __('Ce primești, ce pregătești pe teren și cât costă la destinație.') }}
                    @else{{ __('Căsuțe și modele mici: ce primești în kit și ce pregătești pe teren.') }}@endif
                </span>
                <span class="door__cta">{{ $tinyActive ? __('Vezi Tiny House 22 m²') : __('Vezi modelele mici') }}</span>
                <span class="door__arrow" aria-hidden="true">→</span>
            </a>
        </nav>
    </div>

    @includeIf('shop.partials.home-card')

    @if($sections)
        {{-- Conținutul original al paginii de pornire, în ordinea de pe site. --}}
        <div class="wrap section content content--home">@include('public.partials.content', ['alternate' => true, 'sections' => $sections, 'galleryTitle' => 'PODREG', 'formMode' => 'home'])</div>
    @elseif($featured->isNotEmpty())
        <section class="section wrap" aria-labelledby="modele-title">
            <div class="stack" style="margin-bottom:var(--s-6)">
                <h2 class="h2" id="modele-title">{{ __('Modele de la care poți porni') }}</h2>
                <p class="lead muted">{{ __('Fiecare card arată separat ce fel de construcție este și în ce stadiu o livrăm: kit, proiect executat sau produs finit.') }}</p>
            </div>
            <div class="grid-cards">
                @foreach($featured as $item)<x-item-card :item="$item" />@endforeach
            </div>
        </section>
    @endif

    <section class="section scene on-dark" data-scene aria-labelledby="scena-title">
        <div class="wrap">
            <div class="scene__head">
                <div class="stack">
                    <h2 class="h2" id="scena-title">{{ __('Din atelier până la casa montată') }}</h2>
                    <p class="lead" style="color:var(--c-on-dark-muted)">{{ __('Același lemn, urmărit de la îmbinările din atelier până pe șantier.') }}</p>
                </div>
                <div class="scene__controls" role="group" aria-label="{{ __('Controlul prezentării') }}">
                    <span class="small nums" data-scene-count aria-live="polite"></span>
                    <button type="button" class="icon-btn" data-scene-prev aria-label="{{ __('Etapa anterioară') }}">←</button>
                    <button type="button" class="icon-btn" data-scene-next aria-label="{{ __('Etapa următoare') }}">→</button>
                    <button type="button" class="icon-btn" data-scene-pause aria-pressed="false" data-txt-pause="{{ __('Pauză') }}" data-txt-resume="{{ __('Reia') }}">{{ __('Pauză') }}</button>
                </div>
            </div>
            <div class="scene__layout">
                <ol class="scene__frames">
                    @foreach($scene as $frame)
                        <li class="frame" data-frame>
                            <x-pic :img="! empty($frame['img']) ? Img::fromStatic($frame['img'], $frame['alt'] ?? '') : null" ratio="4x3" sizes="(min-width: 60rem) 55vw, 100vw" />
                            <div class="frame__text">
                                <h3>{{ $frame['title'] }}</h3>
                                <p>{{ $frame['text'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <div class="scene__stage" data-scene-stage aria-hidden="true"></div>
            </div>
        </div>
    </section>

    @if($projects->isNotEmpty())
        <section class="section wrap" aria-labelledby="proiecte-title">
            <div class="stack" style="margin-bottom:var(--s-6)">
                <h2 class="h2" id="proiecte-title">{{ __('Proiecte din România și din Europa') }}</h2>
                <p class="lead muted">{{ __('Lucrări reale, cu țara și specificul tehnic al fiecăreia. O fotografie din portofoliu nu înseamnă un produs pe stoc.') }}</p>
            </div>
            <div class="grid-cards">
                @foreach($projects as $item)<x-item-card :item="$item" />@endforeach
            </div>
            <p style="margin-top:var(--s-6)"><a class="btn btn--ghost" href="{{ Urls::system('projects') }}">{{ __('Vezi toate proiectele, cu filtre') }}</a></p>
        </section>
    @endif

    @if($closing)
        <div class="wrap section content content--home">@include('public.partials.content', ['sections' => $closing, 'galleryTitle' => 'PODREG', 'formMode' => 'home'])</div>
    @endif

    @unless($sections)
    <section class="section section--cream" aria-labelledby="pasi-title">
        <div class="wrap two-col">
            <div class="stack">
                <h2 class="h2" id="pasi-title">{{ __('Kitul nu este costul complet al casei') }}</h2>
                <p class="lead">{{ __('Multe prețuri din piață arată doar pachetul de lemn. Noi le separăm din prima, ca să compari corect.') }}</p>
                <p><a class="btn" href="{{ Urls::system('process') }}">{{ __('Vezi cum ajungi la un deviz') }}</a></p>
            </div>
            <div class="versus">
                <div class="stack">
                    <h3 class="h3">{{ __('Ce înseamnă kit') }}</h3>
                    <p class="small">{{ __('Elementele din lemn, pregătite și premontate în atelier, predate la Răstolița (EXW). Le montezi tu sau echipa ta.') }}</p>
                </div>
                <div class="stack">
                    <h3 class="h3">{{ __('Ce se adaugă până la cheie') }}</h3>
                    <p class="small">{{ __('Fundație, transport, montaj pe teren, învelitoare, tâmplărie, instalații și finisaje. Le calculăm prin ofertă, pe proiectul tău.') }}</p>
                </div>
            </div>
        </div>
    </section>

    <section class="section wrap" aria-labelledby="estimare-title">
        <div class="cta-block on-dark">
            <div class="stack">
                <h2 class="h2" id="estimare-title">{{ __('Nu ai încă un model în minte?') }}</h2>
                <p>{{ __('Alege suprafața și primești pe e-mail o estimare orientativă pentru pachetul de automontaj. Gratuit, fără obligații.') }}</p>
            </div>
            <a class="btn btn--lime" href="{{ Urls::system('configurator') }}" data-track="cta_click" data-track-params='{"cta":"home_configurator"}'>{{ __('Deschide configuratorul') }}</a>
        </div>
    </section>
    @endunless
</x-layouts.public>
