{{-- Pagina de campanie „Casa de 22 m²”. Tot ce ține de produs vine din fișa aprobată; secțiunile fără date nu se afișează. --}}
@php
    $l = app()->getLocale();
    $title = $sku->c('headline') ?: __('Ai terenul? Vezi cum ajunge casa de 22 m² la tine.');
    $intro = $sku->c('intro');
    $rooms = array_filter(['plan' => [__('Planul'), $sku->c('plan')], 'sleeping' => [__('Locul pentru dormit'), $sku->c('sleeping')], 'kitchen' => [__('Bucătăria'), $sku->c('kitchen')], 'bathroom' => [__('Baia'), $sku->c('bathroom')]], fn ($r) => $r[1]);
    $cols = array_filter(['with' => [__('Vine cu casa'), $sku->c('comes_with'), ''], 'you' => [__('Pregătești tu'), $sku->c('you_prepare'), 'shop-col--you'], 'both' => [__('Confirmăm împreună'), $sku->c('confirm_together'), 'shop-col--both']], fn ($c) => $c[1]);
    $sales = $mode === 'sales';
@endphp
<x-layouts.public :action-bar="false" :title="$name.' — '.__('cum ajunge la tine')" :description="$intro ? \Illuminate\Support\Str::limit(strip_tags($intro), 155) : null" :canonical="$canonical" :alternates="$alternates" :noindex="$preview" body-class="shop-page">
    <x-slot:head>
        @include('shop.partials.head')
        @if($jsonLd)<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>@endif
    </x-slot:head>

    <div class="shop">
    @if($preview)
    <div class="shop-preview" role="status">
        <div class="wrap">
            <strong>{{ __('Previzualizare pentru administrator') }}</strong> — {{ __('pagina nu este indexată, iar formularele sunt dezactivate.') }}
            @if($previewNotes)<ul>@foreach($previewNotes as $n)<li>{{ $n }}</li>@endforeach</ul>@endif
            @if($previewPending)<p style="margin-top:.4rem">{{ __('Puncte de checklist nevalidate') }}: {{ implode(', ', array_map(fn ($k) => __(\App\Domain\Shop\SkuChecklist::ITEMS[$k][1] ?? $k), $previewPending)) }}</p>@endif
        </div>
    </div>
    @endif

    <section class="section section--paper section--tight">
        <div class="wrap shop-hero {{ $hero || $preview ? '' : 'shop-hero--solo' }}">
            @if($hero || $preview)
            <div class="shop-hero__media">
                @if($hero)
                    <div class="pic"><img src="{{ $hero->url(960) }}" @if($hero->srcset()) srcset="{{ $hero->srcset() }}" sizes="(min-width: 62rem) 50vw, 100vw" @endif alt="{{ $hero->t('alt') ?? '' }}" @if($hero->width) width="{{ $hero->width }}" height="{{ $hero->height }}" @endif fetchpriority="high" decoding="async"></div>
                    @if($gallery->count())
                    <div class="shop-thumbs">
                        @foreach($gallery->take(4) as $g)
                            <a class="pic" href="{{ $g->url() }}"><img src="{{ $g->url(480) }}" alt="{{ $g->t('alt') ?? '' }}" loading="lazy" decoding="async" @if($g->width) width="{{ $g->width }}" height="{{ $g->height }}" @endif></a>
                        @endforeach
                    </div>
                    @endif
                @elseif($preview)
                    <div class="pic pic--missing" style="aspect-ratio:4/3"><span>{{ __('Fotografiile reale ale produsului se adaugă înainte de publicare') }}</span></div>
                @endif
            </div>
            @endif
            <div class="stack">
                <p><span class="chip">{{ __('Produs finit') }}</span></p>
                <h1 class="shop-h1">{{ $title }}</h1>
                @if($intro)<p class="lead">{{ $intro }}</p>@endif

                <div class="shop-buy">
                    @if($price)
                        <div>
                            <p class="shop-eyebrow">{{ $name }}</p>
                            <p class="shop-price"><span class="shop-price__amount">@if($price['from'])<small style="font-size:.5em;font-weight:600">{{ __('de la') }}</small> @endif{{ $price['amount'] }}</span> <span class="shop-price__vat">{{ $price['vat'] }}</span></p>
                        </div>
                        <p class="small">{{ __('Prețul este al casei. Transportul, macaraua și amplasarea se calculează separat, după adresa ta.') }} @if($cols)<a href="#ce-primesti">{{ __('Ce vine cu casa și ce pregătești tu') }}</a>@endif</p>
                    @else
                        <p><strong>{{ __('Prețul nu este încă publicat.') }}</strong> {{ __('Lasă-ne datele tale și te anunțăm când este confirmat.') }}</p>
                    @endif
                    @if($sku->c('availability') || $sku->c('first_stage'))
                    <dl class="shop-facts">
                        @if($sku->c('availability'))<div><dt>{{ __('Disponibilitate') }}</dt><dd>{{ $sku->c('availability') }}</dd></div>@endif
                        @if($sku->c('first_stage'))<div><dt>{{ __('Prima etapă') }}</dt><dd>{{ $sku->c('first_stage') }}</dd></div>@endif
                    </dl>
                    @endif
                    <div class="shop-actions">
                        <a class="btn btn--block" href="{{ $preview ? '#livrare' : lpath('tiny-house-22/livrare/') }}">{{ __('Verifică livrarea') }}</a>
                        @if($sales && ! $preview)
                            <form method="post" action="{{ lpath('cos/adauga/') }}">@csrf<input type="hidden" name="qty" value="1">
                                <button class="btn btn--ghost btn--block" type="submit" name="intent" value="buy">{{ __('Comandă acum') }}</button>
                                <button class="btn btn--ghost btn--block" type="submit" name="intent" value="cart">{{ __('Adaugă în coș') }}</button>
                            </form>
                        @else
                            <a class="btn btn--ghost btn--block" href="#informare">{{ __('Cere informații') }}</a>
                        @endif
                    </div>
                    @if($sales)<p class="small muted">{{ __('Plata se face prin transfer bancar, după ce primești instrucțiunile. Nu există plată cu cardul pe site.') }}</p>@endif
                </div>
            </div>
        </div>
    </section>

    @if($rooms || $plan)
    <section class="section section--tight" aria-labelledby="fisa">
        <div class="wrap stack-lg">
            <h2 class="shop-h2" id="fisa">{{ __('Cum este împărțită casa') }}</h2>
            <div class="shop-grid-2">
                @if($plan)<div class="pic pic--contain"><img src="{{ $plan->url(960) }}" alt="{{ $plan->t('alt') ?? __('Planul casei') }}" loading="lazy" decoding="async" @if($plan->width) width="{{ $plan->width }}" height="{{ $plan->height }}" @endif></div>@endif
                <div class="stack">
                    @foreach($rooms as $r)
                        <div><h3 class="shop-h3">{{ $r[0] }}</h3><p>{{ $r[1] }}</p></div>
                    @endforeach
                    @if($sku->c('transport_dimensions'))<div><h3 class="shop-h3">{{ __('Dimensiuni de transport') }}</h3><p>{{ $sku->c('transport_dimensions') }}</p></div>@endif
                </div>
            </div>
        </div>
    </section>
    @endif

    @if($cols)
    <section class="section section--cream section--tight" id="ce-primesti" aria-labelledby="ce-primesti-t">
        <div class="wrap stack-lg">
            <div class="stack">
                <h2 class="shop-h2" id="ce-primesti-t">{{ __('Cine ce face') }}</h2>
                <p class="muted">{{ __('Ca să nu existe surprize la total: ce intră în preț, ce pregătești tu și ce stabilim împreună înainte de livrare.') }}</p>
            </div>
            <div class="shop-grid-3">
                @foreach($cols as $c)
                    <div class="shop-col {{ $c[2] }}"><h3>{{ $c[0] }}</h3><ul>@foreach((array) $c[1] as $li)<li>{{ $li }}</li>@endforeach</ul></div>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <section class="section section--paper section--tight" aria-labelledby="pasi">
        <div class="wrap shop-grid-2">
            <div class="stack">
                <h2 class="shop-h2" id="pasi">{{ __('De la camion până la predare') }}</h2>
                <ol class="shop-steps">
                    @foreach(trans('shop.steps') as $s)
                        <li><div><h3>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p></div></li>
                    @endforeach
                </ol>
            </div>
            <aside class="shop-sticky stack">
                <div class="panel stack">
                    <h3 class="shop-h3">{{ __('Ghid de amplasare') }}</h3>
                    <p class="small">{{ __('Un PDF scurt cu pașii, cu cine răspunde de fiecare și cu fotografiile pe care e bine să ni le trimiți.') }}</p>
                    <p><a class="btn btn--ghost" href="{{ lpath('tiny-house-22/ghid-amplasare.pdf') }}" @if($preview) aria-disabled="true" onclick="return false" @endif>{{ __('Descarcă ghidul (PDF)') }}</a></p>
                </div>
                <div class="notice notice--warn stack">
                    <p><strong>{{ __('Ce nu promitem') }}</strong></p>
                    <ul class="small" style="margin:0;padding-left:1.1rem">@foreach(trans('shop.no_promises') as $n)<li>{{ $n }}</li>@endforeach</ul>
                </div>
            </aside>
        </div>
    </section>

    <section class="section section--tight" id="livrare" aria-labelledby="livrare-t">
        <div class="wrap stack-lg">
            <div class="stack">
                <h2 class="shop-h2" id="livrare-t">{{ __('Verifică livrarea la terenul tău') }}</h2>
                <p class="muted">{{ __('Trei răspunsuri. Dacă putem calcula, vezi separat transportul, macaraua și amplasarea. Dacă nu, îți cerem acordul să verificăm și revenim cu o cotație.') }}</p>
            </div>
            <div class="shop-box">@include('shop.partials.delivery-form', ['check' => $check, 'disabled' => $preview])</div>
        </div>
    </section>

    <section class="section section--cream section--tight" id="informare" aria-labelledby="informare-t">
        <div class="wrap shop-grid-2">
            <div class="stack">
                <h2 class="shop-h2" id="informare-t">{{ $sales ? __('Ai o întrebare înainte de comandă?') : __('Cere informații despre casa de 22 m²') }}</h2>
                @unless($sales)<p>{{ __('Comanda online nu este deschisă încă. Momentan primim cereri de informare, fără nicio plată.') }}</p>@endunless
                @if(session('shop_notice'))<div class="notice notice--warn" role="status"><p>{{ session('shop_notice') }}</p></div>@endif
                @if(session('shop_inquiry_ref'))
                    <div class="notice notice--ok" role="status" tabindex="-1" data-error-summary>
                        <p><strong>{{ __('Am înregistrat cererea ta.') }}</strong> {{ __('Referința este') }} <strong>{{ session('shop_inquiry_ref') }}</strong>. {{ __('Te contactăm pe e-mailul sau telefonul lăsat.') }}</p>
                    </div>
                @else
                    @include('shop.partials.errors', ['only' => ['name', 'email', 'phone', 'units', 'message', 'privacy', 'idempotency_key']])
                    @include('shop.partials.contact-form', ['action' => lpath('tiny-house-22/informare/'), 'kind' => 'info', 'submit' => __('Trimite cererea'), 'idem' => $idem, 'disabled' => $preview])
                @endif
            </div>
            <aside class="stack">
                <div class="shop-box stack">
                    <h3 class="shop-h3">{{ __('Pentru pensiuni și comenzi multiple') }}</h3>
                    <p class="small">{{ __('Ai nevoie de mai multe case pentru o pensiune sau un proiect turistic? Discutăm separat cantitatea, etapele și logistica.') }}</p>
                    <p><a href="{{ lpath('tiny-house-22/pensiuni-comenzi-multiple/') }}">{{ __('Trimite o cerere dedicată') }}</a></p>
                </div>
                <p class="small"><a href="tel:{{ config('podreg.company.phone') }}">{{ __('Sună') }} {{ config('podreg.company.phone_display') }}</a></p>
            </aside>
        </div>
    </section>
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
