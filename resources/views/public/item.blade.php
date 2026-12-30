@use('App\View\ItemPresenter')
@use('App\Domain\Seo\Urls')
@php
    $title = $item->t('title');
    $area = ItemPresenter::headlineArea($item);
    $collections = $gallery->pluck('collection')->map(fn ($c) => in_array($c, ['interior', 'plan'], true) ? $c : 'exterior')->unique()->values();
    $colLabel = ['exterior' => __('Exterior'), 'interior' => __('Interior'), 'plan' => __('Plan')];
    $colOf = fn ($img) => in_array($img->collection, ['interior', 'plan'], true) ? $img->collection : 'exterior';
    $package = $item->package;
    $includes = ItemPresenter::list($item->t('includes')) ?: ItemPresenter::list($package?->t('includes'));
    $excludes = ItemPresenter::list($item->t('excludes')) ?: ItemPresenter::list($package?->t('excludes'));
    $isCase = $template === 'case_study';
    $showConfig = $item->configurator_enabled;
    $staff = auth()->check();
    $i18n = [
        'package' => __('Pachet'), 'included' => __('Inclus în pachet'), 'optional' => __('Opțional, bifat'), 'needsOffer' => __('Necesită ofertă'),
        'includedValue' => __('inclus'), 'byEmail' => __('pe e-mail'), 'from' => __('de la'), 'total' => __('Total orientativ'), 'totalKnown' => __('Total cunoscut'),
        'vat' => ['excluded' => __('fără TVA'), 'included' => __('TVA inclus'), 'unknown' => __('regim TVA de confirmat')],
        'emailOnly' => __('Pentru acest model trimitem suma doar prin e-mail, împreună cu ce include.'),
        'blocked' => __('Pentru acest model prețul se stabilește prin ofertă, după ce vedem ce îți dorești.'),
        'partial' => __('Suma nu include elementele marcate „Necesită ofertă”. Pe acelea le calculăm separat, fără estimări proporționale.'),
        'validUntil' => __('Preț valabil până la :date.'), 'disclaimer' => __('Deviz orientativ, nu ofertă fermă.'),
        'captionStandard' => __('Configurația standard'), 'captionCustom' => __('Configurația ta'),
        'statusUpdated' => __('Devizul a fost actualizat.'), 'statusPartial' => __('Devizul a fost actualizat. Unele elemente necesită ofertă.'),
        'statusError' => __('Devizul nu s-a putut actualiza. Încearcă din nou.'),
    ];
@endphp
<x-layouts.public :seo="$meta" body-class="page-item page-item--{{ $template }}">
    <div class="wrap" style="padding-top:var(--s-4)">
        <header class="stack" style="margin-bottom:var(--s-5)">
            <div class="chips">
                @if($item->construction_type)<span class="chip"><span class="sr-only">{{ __('Tip construcție') }}: </span>{{ __($item->construction_type->label()) }}</span>@endif
                @if($item->delivery_stage)<span class="chip chip--stage"><span class="sr-only">{{ __('Stadiu livrare') }}: </span>{{ __($item->delivery_stage->label()) }}</span>@endif
                @if($isCase && $item->project_country)<span class="chip chip--stage">{{ ItemPresenter::country($item->project_country) }}@if($item->project_year), {{ $item->project_year }}@endif</span>@endif
            </div>
            <h1 class="h1">{{ $title }}@if($area)<span class="muted" style="font-weight:500">, {{ $area['value'] }} {{ $area['suffix'] }}</span>@endif</h1>
            @if($item->t('summary'))<p class="lead">{{ $item->t('summary') }}</p>@endif
        </header>

        <div class="model">
            <div class="model__gallery">
                {{-- Galerie: exterior / interior / plan --}}
                <section class="gallery" data-gallery aria-label="{{ __('Fotografii și plan') }}"
                         data-txt-dialog="{{ __('Galerie foto') }}: {{ $title }}" data-txt-prev="{{ __('Fotografia anterioară') }}" data-txt-next="{{ __('Fotografia următoare') }}"
                         data-txt-zoom="{{ __('Mărește') }}" data-txt-zoom-out="{{ __('Micșorează') }}" data-txt-close="{{ __('Închide') }}">
                    @if($gallery->isNotEmpty())
                        @if($collections->count() > 1)
                            <div class="gallery__tabs" role="group" aria-label="{{ __('Alege ce vezi') }}" data-gallery-tabs hidden>
                                <button type="button" class="filter" data-tab="all" aria-pressed="true">{{ __('Toate') }}</button>
                                @foreach($collections as $c)<button type="button" class="filter" data-tab="{{ $c }}" aria-pressed="false">{{ $colLabel[$c] }}</button>@endforeach
                            </div>
                        @endif
                        @php $first = $gallery->first(); @endphp
                        <div class="gallery__main {{ $colOf($first) === 'plan' ? 'is-plan' : '' }}" data-gallery-main>
                            <a href="{{ $first->full ?? $first->src }}" aria-label="{{ __('Mărește fotografia') }}">
                                <picture>
                                    @if($first->webpSrcset)<source type="image/webp" srcset="{{ $first->webpSrcset }}" sizes="(min-width: 64rem) 60vw, 100vw">@endif
                                    <img src="{{ $first->src }}" alt="{{ $first->alt }}" @if($first->w) width="{{ $first->w }}" height="{{ $first->h }}" @endif fetchpriority="high">
                                </picture>
                            </a>
                            <span class="gallery__zoom" aria-hidden="true">{{ __('Mărește') }}</span>
                        </div>
                        @if($gallery->count() > 1)
                            <ul class="gallery__thumbs" data-gallery-thumbs>
                                @foreach($gallery as $img)
                                    @php
                                        $sets = array_filter(array_map('trim', explode(',', (string) $img->webpSrcset)));
                                        $thumb = $sets ? explode(' ', $sets[0])[0] : $img->src;
                                    @endphp
                                    <li>
                                        <a href="{{ $img->full ?? $img->src }}" data-collection="{{ $colOf($img) }}" data-src="{{ $img->full ?? $img->src }}" data-srcset="{{ $img->webpSrcset }}" data-alt="{{ $img->alt }}"
                                           aria-current="{{ $loop->first ? 'true' : 'false' }}" aria-label="{{ $colLabel[$colOf($img)] }}: {{ $img->alt ?: __('fotografia :n', ['n' => $loop->iteration]) }}">
                                            <img src="{{ $thumb }}" alt="" width="176" height="132" loading="lazy" decoding="async">
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <x-pic :img="null" ratio="3x2" />
                    @endif
                </section>
            </div>

            <div class="model__details stack-lg">
                @foreach($videos as $video)
                    @php $tracks = collect($video->subtitles ?? [])->map(fn ($src, $lang) => ['kind' => 'subtitles', 'srclang' => $lang, 'src' => $src])->values()->toJson(); @endphp
                    <div class="video" data-video data-src="{{ $video->url() }}" data-title="{{ $video->t('caption') ?: $title }}" data-tracks="{{ $tracks }}">
                        <button type="button" data-video-play aria-label="{{ __('Pornește filmul') }}: {{ $video->t('caption') ?: $title }}">
                            @if($video->poster)<img src="{{ $video->poster->url() }}" alt="" loading="lazy">@endif
                            <span class="video__play">▶ {{ __('Pornește filmul') }}</span>
                        </button>
                        <noscript><a href="{{ $video->url() }}">{{ __('Deschide filmul') }}</a></noscript>
                    </div>
                @endforeach

                @if($item->t('description'))
                    <section class="prose" aria-label="{{ __('Descriere') }}">{!! class_exists(\App\Domain\Cms\HtmlSanitizer::class) ? \App\Domain\Cms\HtmlSanitizer::clean($item->t('description')) : e(strip_tags($item->t('description'))) !!}</section>
                @endif

                @if($specs)
                    <section aria-labelledby="fisa-title" class="stack">
                        <h2 class="h2" id="fisa-title">{{ __('Fișa tehnică') }}</h2>
                        <table class="specs">
                            <tbody>
                            @foreach($specs as $row)
                                <tr>
                                    <th scope="row">{{ $row['label'] }}</th>
                                    <td>{{ $row['value'] }}@if($staff && $row['source'])<span class="source">{{ __('Sursa (vizibilă doar echipei)') }}: {{ $row['source'] }}</span>@endif</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        <p class="small muted">{{ __('Afișăm doar datele confirmate. Ce lipsește din fișă se stabilește la analiza tehnică.') }}</p>
                    </section>
                @endif

                @if($includes || $excludes)
                    <section aria-labelledby="pachet-title" class="stack">
                        <h2 class="h2" id="pachet-title">{{ $package ? $package->t('title') : __('Ce primești') }}</h2>
                        @if($package?->t('summary'))<p>{{ $package->t('summary') }}</p>@endif
                        <div class="two-col">
                            @if($includes)<div class="stack"><h3 class="h3">{{ __('Ce primești') }}</h3><ul class="ticks">@foreach($includes as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
                            @if($excludes)<div class="stack"><h3 class="h3">{{ __('Ce pregătești sau comanzi separat') }}</h3><ul class="crosses">@foreach($excludes as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
                        </div>
                    </section>
                @endif

                @include('public.partials.blocks', ['blocks' => $blocks])

                @if($item->faqs->where('is_active', true)->isNotEmpty())
                    <section class="faq stack" aria-labelledby="faq-title">
                        <h2 class="h2" id="faq-title">{{ __('Întrebări frecvente') }}</h2>
                        @foreach($item->faqs->where('is_active', true) as $faq)
                            @if($faq->t('question', null, false) || app()->getLocale() === 'ro')
                                <details><summary>{{ $faq->t('question') }}</summary><div class="prose">{!! class_exists(\App\Domain\Cms\HtmlSanitizer::class) ? \App\Domain\Cms\HtmlSanitizer::clean($faq->t('answer')) : e($faq->t('answer')) !!}</div></details>
                            @endif
                        @endforeach
                    </section>
                @endif
            </div>

            {{-- Configurator inline: rezumat permanent, opțiuni compatibile, deviz rapid în pagină --}}
            <aside class="model__aside" aria-label="{{ __('Configurație și deviz') }}">
                <form class="panel" method="get" action="{{ Urls::url($item) }}#deviz" @if($showConfig) data-configurator data-item="{{ $item->id }}" @endif>
                    <script type="application/json" data-i18n>@json($i18n)</script>
                    <div class="summary">
                        <x-pic :img="$cover" ratio="1x1" sizes="72px" />
                        <dl>
                            <dt>{{ $title }}</dt>
                            @if($area)<dd>{{ $area['value'] }} {{ $area['suffix'] }}</dd>@endif
                            @if($package)<dd>{{ $package->t('title') }}</dd>@endif
                        </dl>
                    </div>

                    <div class="price" aria-live="polite">
                        @if($price['state'] === 'public')
                            @if($quote['is_from'])<span class="price__from">{{ __('de la') }}</span>@endif
                            <span class="price__amount" data-price-amount>{{ $quote['known'] }}</span>
                            <span class="price__meta">{{ ItemPresenter::vatLabel($quote['vat_mode']) }}@if($quote['delivery_terms']) · {{ $quote['delivery_terms'] }}@endif</span>
                            <span class="price__meta" data-price-note @if(! $quote['requires_offer']) hidden @endif>{{ __('Fără elementele marcate „Necesită ofertă”.') }}</span>
                        @elseif($price['state'] === 'email')
                            <span class="price__amount" style="font-size:var(--fs-lg)">{{ __('Deviz pe e-mail') }}</span>
                            <span class="price__meta">{{ __('Pentru acest model trimitem suma doar prin e-mail.') }}</span>
                        @else
                            <span class="price__amount" style="font-size:var(--fs-lg)">{{ __('Preț prin ofertă') }}</span>
                            <span class="price__meta">{{ __('Îți calculăm prețul pe configurația ta, fără estimări automate.') }}</span>
                        @endif
                    </div>

                    @if($showConfig && $options->isNotEmpty())
                        <fieldset class="options">
                            <legend class="legend">{{ __('Opțiuni compatibile') }}</legend>
                            @foreach($options as $opt)
                                <label class="check">
                                    <input type="checkbox" name="opt[]" value="{{ $opt->id }}" @checked(in_array($opt->id, $selected, true))>
                                    <span><strong>{{ $opt->t('title') }}</strong>
                                        @if($opt->t('description'))<span class="hint" style="display:block">{{ $opt->t('description') }}</span>@endif</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <p data-nojs><button type="submit" class="btn btn--ghost btn--block">{{ __('Actualizează devizul') }}</button></p>
                    @endif

                    @if($showConfig)
                        <details class="quote" id="deviz" data-quote @if($quoteOpen) open @endif>
                            <summary class="btn btn--block" data-track="cta_click" data-track-params='{"cta":"quick_quote"}'>
                                <span class="when-closed">{{ __('Vezi devizul rapid') }}</span><span class="when-open">{{ __('Ascunde devizul') }}</span>
                            </summary>
                            <div class="quote__body" data-quote-body>@include('public.partials.breakdown', ['quote' => $quote])</div>
                        </details>
                        <p class="sr-only" role="status" data-quote-status></p>
                        <div class="cta-row">
                            <a class="btn btn--ghost" href="#cerere-model" data-intent="send_quote">{{ __('Trimite-mi devizul') }}</a>
                            <a class="btn btn--ghost" href="#cerere-model" data-intent="modify">{{ __('Vreau să modific proiectul') }}</a>
                        </div>
                    @else
                        <div class="cta-row"><a class="btn" href="#cerere-model">{{ $isCase ? __('Vreau un proiect asemănător') : __('Cere o ofertă') }}</a></div>
                    @endif

                    <div class="card__tools" style="padding:var(--s-3) 0 0">
                        <button type="button" class="tool-btn" data-fav data-id="{{ $item->id }}" data-title="{{ $title }}" data-url="{{ Urls::url($item) }}" aria-pressed="false">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z" stroke-linejoin="round"/></svg>{{ __('Salvează') }}
                        </button>
                        <button type="button" class="tool-btn" data-compare data-id="{{ $item->id }}" data-title="{{ $title }}" aria-pressed="false">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 4v16M16 4v16M4 8h8M12 16h8" stroke-linecap="round"/></svg>{{ __('Compară') }}
                        </button>
                    </div>
                </form>
            </aside>
        </div>
    </div>

    @if($item->delivery_stage?->value !== 'finished_product')
        <section class="section section--cream" style="margin-top:var(--s-8)" aria-labelledby="kit-title">
            <div class="wrap two-col">
                <div class="stack">
                    <h2 class="h2" id="kit-title">{{ __('Prețul de mai sus este pentru kit, nu pentru casa la cheie') }}</h2>
                    <p>{{ __('Ca să nu compari mere cu pere: kitul este pachetul de lemn pregătit în atelier. Costul complet al casei depinde de teren, de fundație și de finisajele alese.') }}</p>
                </div>
                <div class="versus">
                    <div class="stack"><h3 class="h3">{{ __('Kit') }}</h3><p class="small">{{ __('Elementele din lemn, prelucrate și premontate la Răstolița. Predare la atelier (EXW).') }}</p></div>
                    <div class="stack"><h3 class="h3">{{ __('Cost complet') }}</h3><p class="small">{{ __('Kit + fundație, transport, montaj, învelitoare, tâmplărie, instalații, finisaje. Se stabilește prin ofertă.') }}</p></div>
                </div>
            </div>
        </section>
    @endif

    <section class="section wrap" aria-labelledby="cerere-title">
        <div class="two-col" style="align-items:start">
            <div class="stack">
                <h2 class="h2" id="cerere-title">{{ $isCase ? __('Vrei un proiect asemănător?') : __('Trimite cererea pentru :model', ['model' => $title]) }}</h2>
                <p class="lead muted">{{ __('Completezi o singură dată. Configurația aleasă mai sus pleacă împreună cu cererea.') }}</p>
                <p>{{ __('Preferi să vorbim?') }} <a href="tel:{{ config('podreg.company.phone') }}" data-track="phone_click" data-track-params='{"place":"item_form"}'>{{ config('podreg.company.phone_display') }}</a></p>
            </div>
            <div>@include('public.partials.lead-form', ['form' => 'model', 'item' => $item])</div>
        </div>
    </section>

    @if($related->isNotEmpty())
        <section class="section section--tight wrap" aria-labelledby="similare-title">
            <h2 class="h2" id="similare-title" style="margin-bottom:var(--s-5)">{{ __('Alte modele din aceeași categorie') }}</h2>
            <div class="grid-cards">@foreach($related as $r)<x-item-card :item="$r" />@endforeach</div>
        </section>
    @endif

    <x-slot:actionBar>
        <div class="action-bar__info">
            @if($price['state'] === 'public')<strong class="nums">@if($quote['is_from']){{ __('de la') }} @endif<span data-price-amount>{{ $quote['known'] }}</span></strong>{{ ItemPresenter::vatLabel($quote['vat_mode']) }}
            @else<strong>{{ $price['label'] }}</strong>@endif
        </div>
        @if($showConfig)
            <a class="btn" href="#deviz" onclick="var d=document.getElementById('deviz');if(d)d.open=true" data-track="cta_click" data-track-params='{"cta":"bar_quick_quote"}'>{{ __('Vezi devizul rapid') }}</a>
        @else
            <a class="btn" href="#cerere-model">{{ __('Cere o ofertă') }}</a>
        @endif
    </x-slot:actionBar>
</x-layouts.public>
