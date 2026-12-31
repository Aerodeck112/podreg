{{-- Pagina de campanie „Casa de 22 m²”. Tot ce ține de produs vine din fișa aprobată; secțiunile fără date nu se afișează. --}}
@php
    $l = app()->getLocale();
    $title = $sku->c('headline') ?: ($separate ? $name : __('Ai terenul? Vezi cum ajunge casa de 22 m² la tine.'));
    $intro = $sku->c('intro');
    $rooms = array_filter(['plan' => [$separate ? __('Compartimentare orientativă') : __('Planul'), $sku->c('plan')], 'sleeping' => [__('Locul pentru dormit'), $sku->c('sleeping')], 'kitchen' => [__('Bucătăria'), $sku->c('kitchen')], 'bathroom' => [__('Baia'), $sku->c('bathroom')]], fn ($r) => $r[1]);
    $cols = array_filter([
        'with' => [$sku->c('not_included') ? __('Ce include oferta') : __('Vine cu casa'), $sku->c('comes_with'), ''],
        'not' => [__('Nu este inclus în preț'), $sku->c('not_included'), 'shop-col--you'],
        'you' => [__('Pregătești tu'), $sku->c('you_prepare'), 'shop-col--you'],
        'both' => [__('Confirmăm împreună'), $sku->c('confirm_together'), 'shop-col--both'],
    ], fn ($c) => $c[1]);
    $sales = $mode === 'sales';
    $launchOpen = $launch && $launch['available'];
    $launchClosed = $launch && ! $launch['available'];
    $days = $sku->lead_time_days ? \App\Models\Shop\Sku::daysLabel($sku->lead_time_days) : null;
    // avansul din fișă (în moneda lui); apare în răspunsuri numai când comanda cu transfer este deschisă
    $advance = $sku->deposit_type === 'fixed' && $sku->deposit_fixed_minor
        ? \App\Support\Money::of($sku->deposit_fixed_minor, $sku->deposit_currency ?: ($sku->payment_currency ?: ($price['currency'] ?? 'RON')))->format($l) : null;
    $faq = collect($sku->c('faq') ?? [])->filter(fn ($f) => is_array($f) && ! empty($f['q']) && ! empty($f['a']) && (empty($f['launch']) || $launchOpen)
            && (empty($f['transfer']) || $sales) && ($days || ! str_contains($f['a'], ':termen')) && ($advance || ! str_contains($f['a'], ':avans')))
        ->map(fn ($f) => ['q' => $f['q'], 'a' => str_replace([':termen', ':avans'], [(string) $days, (string) $advance], $f['a'])])->values();
    $facts = array_filter([
        __('Disponibilitate') => $availability,
        __('Dimensiuni') => $sku->c('dimensions'),
        __('Suprafață construită') => $sku->c('area'),
        __('Livrare') => $separate ? __('Transportul și descărcarea se calculează separat, în funcție de locație.') : null,
        __('Prima etapă') => $sku->c('first_stage'),
    ]);
    $launchLine = $launchLeft = null;
    if ($launchOpen) {
        $n = $launch['limit'];
        $launchLine = $n === 1 ? __('Preț de lansare pentru primul contract')
            : ($n % 100 > 0 && $n % 100 < 20 ? __('Preț de lansare pentru primele :n contracte', ['n' => $n]) : __('Preț de lansare pentru primele :n de contracte', ['n' => $n]));
        $r = $launch['remaining']; // NULL dacă proprietarul nu a bifat afișarea
        $launchLeft = $r === null ? null : ($r === 1 ? __('a mai rămas un loc') : __('locuri rămase: :n', ['n' => $r]));
    }
    $requestLabel = $launchClosed ? __('Cere ofertă') : ($separate ? __('Cere planurile și detaliile') : __('Cere informații'));
    $wa = preg_replace('/\D+/', '', (string) config('podreg.company.phone'));
    $seoTitle = $separate ? $name.($sku->c('badge') ? ' — '.$sku->c('badge') : '') : $name.' — '.__('cum ajunge la tine');
@endphp
<x-layouts.public :action-bar="false" :title="$seoTitle" :description="$intro ? \Illuminate\Support\Str::limit(strip_tags($intro), 155) : null" :canonical="$canonical" :alternates="$alternates" :noindex="$preview" body-class="shop-page">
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
                    @include('shop.partials.pic', ['m' => $hero, 'sizes' => '(min-width: 62rem) 50vw, 100vw', 'eager' => true, 'class' => 'shop-hero__pic'])
                    @if($gallery->count() && ! $separate)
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
                <p class="chips"><span class="chip">{{ __('Produs finit') }}</span>@if($sku->c('badge') && ! $launchClosed) <span class="chip chip--amber">{{ $sku->c('badge') }}</span>@endif</p>
                <h1 class="shop-h1">{{ $title }}</h1>
                @if($intro)<p class="lead">{{ $intro }}</p>@endif

                <div class="shop-buy">
                    @if($price)
                        <div>
                            <p class="shop-eyebrow">{{ $launchOpen ? __('Preț de lansare') : $name }}</p>
                            <p class="shop-price"><span class="shop-price__amount">@if($price['from'])<small style="font-size:.5em;font-weight:600">{{ __('de la') }}</small> @endif{{ $price['amount'] }}</span> <span class="shop-price__vat">{{ $price['vat'] }}</span></p>
                            @if($launchOpen)
                                <p class="shop-launch">{{ $launchLine }}@if($launchLeft) · {{ $launchLeft }}@endif</p>
                            @endif
                        </div>
                        @if($separate)
                            <p class="small">{{ $price['vat_mode'] === 'excluded' ? __('Prețul este al casei, fără TVA.') : __('Prețul este al casei.') }} {{ __('Transportul și descărcarea se calculează separat, în funcție de locație.') }} @if($cols)<a href="#ce-primesti">{{ __('Ce include și ce nu include') }}</a>@endif</p>
                        @else
                            <p class="small">{{ __('Prețul este al casei. Transportul, macaraua și amplasarea se calculează separat, după adresa ta.') }} @if($cols)<a href="#ce-primesti">{{ __('Ce vine cu casa și ce pregătești tu') }}</a>@endif</p>
                        @endif
                    @elseif($launchClosed)
                        <p><strong>{{ __('Necesită ofertă.') }}</strong> {{ __('Contractele la preț de lansare au fost ocupate. Trimite o cerere și revenim cu o ofertă pentru această casă.') }}</p>
                    @else
                        <p><strong>{{ __('Prețul nu este încă publicat.') }}</strong> {{ __('Lasă-ne datele tale și te anunțăm când este confirmat.') }}</p>
                    @endif
                    @if($facts)
                    <dl class="shop-facts">
                        @foreach($facts as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach
                    </dl>
                    @endif
                    <div class="shop-actions">
                        @if($separate)
                            @if($sales && ! $preview)
                                <form method="post" action="{{ lpath('cos/adauga/') }}">@csrf<input type="hidden" name="qty" value="1">
                                    <button class="btn btn--block" type="submit" name="intent" value="buy">{{ __('Comandă cu transfer bancar') }}</button>
                                </form>
                                <a class="btn btn--ghost btn--block" href="#informare">{{ $requestLabel }}</a>
                            @else
                                <a class="btn btn--block" href="#informare">{{ $requestLabel }}</a>
                                <a class="btn btn--ghost btn--block" href="tel:{{ config('podreg.company.phone') }}">{{ __('Sună') }} {{ config('podreg.company.phone_display') }}</a>
                            @endif
                        @else
                        <a class="btn btn--block" href="{{ $preview ? '#livrare' : lpath('tiny-house-22/livrare/') }}">{{ __('Verifică livrarea') }}</a>
                        @if($sales && ! $preview)
                            <form method="post" action="{{ lpath('cos/adauga/') }}">@csrf<input type="hidden" name="qty" value="1">
                                <button class="btn btn--ghost btn--block" type="submit" name="intent" value="buy">{{ __('Comandă acum') }}</button>
                                <button class="btn btn--ghost btn--block" type="submit" name="intent" value="cart">{{ __('Adaugă în coș') }}</button>
                            </form>
                        @else
                            <a class="btn btn--ghost btn--block" href="#informare">{{ $requestLabel }}</a>
                        @endif
                        @endif
                    </div>
                    @if($sales)<p class="small muted">{{ __('Plata se face prin transfer bancar, după ce primești instrucțiunile. Nu există plată cu cardul pe site.') }}</p>
                    @elseif($separate && $price)<p class="small muted">{{ __('Rezervarea se face prin contract. După cerere urmează planurile și detaliile tehnice; pe site nu se face nicio plată.') }}</p>@endif
                </div>
            </div>
        </div>
    </section>

    @if($rooms || $plan || $sku->c('dimensions'))
    <section class="section section--tight" aria-labelledby="fisa">
        <div class="wrap stack-lg">
            <h2 class="shop-h2" id="fisa">{{ $separate ? __('Dimensiuni și plan') : __('Cum este împărțită casa') }}</h2>
            <div class="shop-grid-2 shop-grid-2--plan">
                @if($plan)@include('shop.partials.pic', ['m' => $plan, 'sizes' => '(min-width: 62rem) 45vw, 100vw', 'class' => 'pic--contain shop-plan', 'alt' => $plan->t('alt') ?? __('Planul casei')])@endif
                <div class="stack">
                    @if($sku->c('dimensions') || $sku->c('area'))
                    <dl class="shop-kv">
                        @if($sku->c('dimensions'))<div><dt>{{ __('Dimensiuni') }}</dt><dd>{{ $sku->c('dimensions') }}</dd></div>@endif
                        @if($sku->c('area'))<div><dt>{{ __('Suprafață construită') }}</dt><dd>{{ $sku->c('area') }}</dd></div>@endif
                    </dl>
                    @endif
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
                <h2 class="shop-h2" id="ce-primesti-t">{{ $sku->c('not_included') ? __('Ce include și ce nu include prețul') : __('Cine ce face') }}</h2>
                @if($sku->c('usage'))<p>{{ $sku->c('usage') }}</p>
                @else<p class="muted">{{ __('Ca să nu existe surprize la total: ce intră în preț, ce pregătești tu și ce stabilim împreună înainte de livrare.') }}</p>@endif
            </div>
            <div class="shop-grid-3 shop-grid-3--n{{ count($cols) }}">
                @foreach($cols as $c)
                    <div class="shop-col {{ $c[2] }}"><h3>{{ $c[0] }}</h3><ul>@foreach((array) $c[1] as $li)<li>{{ $li }}</li>@endforeach</ul></div>
                @endforeach
            </div>
            @if($sku->c('details'))
            <div class="stack">
                <h3 class="shop-h3">{{ __('Câteva detalii importante') }}</h3>
                <ul class="shop-list">@foreach((array) $sku->c('details') as $li)<li>{{ $li }}</li>@endforeach</ul>
            </div>
            @endif
        </div>
    </section>
    @endif

    @if($separate && $gallery->count())
    <section class="section section--paper section--tight" id="galerie" aria-labelledby="galerie-t">
        <div class="wrap stack-lg">
            <h2 class="shop-h2" id="galerie-t">{{ __('Galerie') }}</h2>
            <div class="shop-gallery">
                @foreach($gallery as $g)
                    <a href="{{ $g->url() }}" aria-label="{{ __('Deschide imaginea mare') }}: {{ $g->t('alt') ?? '' }}">@include('shop.partials.pic', ['m' => $g, 'fixed' => 480])</a>
                @endforeach
            </div>
            @if($sku->c('gallery_note'))<p class="small muted">{{ $sku->c('gallery_note') }}</p>@endif
        </div>
    </section>
    @endif

    @if($separate)
    <section class="section section--tight" id="livrare" aria-labelledby="livrare-t">
        <div class="wrap shop-grid-2">
            <div class="stack">
                <h2 class="shop-h2" id="livrare-t">{{ __('Livrare și amplasare') }}</h2>
                @if($sku->c('delivery'))<p>{{ $sku->c('delivery') }}</p>@endif
                <p><strong>{{ __('Transportul și descărcarea se calculează separat, în funcție de locație.') }}</strong> {{ __('Costul se confirmă pentru fiecare amplasament, pe baza localității din cerere, înainte de orice plată pentru transport.') }}</p>
            </div>
            <aside class="stack">
                <div class="notice notice--warn stack">
                    <p><strong>{{ __('Ce nu promitem') }}</strong></p>
                    <ul class="small shop-list">@foreach(trans('shop.no_promises') as $n)<li>{{ $n }}</li>@endforeach</ul>
                </div>
            </aside>
        </div>
    </section>

    @if($faq->count())
    <section class="section section--paper section--tight" aria-labelledby="faq-t">
        <div class="wrap stack-lg">
            <h2 class="shop-h2" id="faq-t">{{ __('Întrebări frecvente') }}</h2>
            <div class="faq">
                @foreach($faq as $f)
                    <details><summary>{{ $f['q'] }}</summary><div><p>{{ $f['a'] }}</p></div></details>
                @endforeach
            </div>
        </div>
    </section>
    @endif
    @else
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
                    <ul class="small shop-list">@foreach(trans('shop.no_promises') as $n)<li>{{ $n }}</li>@endforeach</ul>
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

    @endif

    <section class="section section--cream section--tight" id="informare" aria-labelledby="informare-t">
        <div class="wrap shop-grid-2">
            <div class="stack">
                @if($separate)
                    <h2 class="shop-h2" id="informare-t">{{ $launchClosed ? __('Cere o ofertă pentru această casă') : __('Cere planurile și detaliile tehnice') }}</h2>
                    <p>{{ $sku->c('contact_note') ?: __('Scrie-ne sau sună-ne pentru planuri și detalii tehnice.') }} {{ __('Cererea nu obligă la nimic și nu presupune nicio plată.') }}</p>
                @else
                <h2 class="shop-h2" id="informare-t">{{ $sales ? __('Ai o întrebare înainte de comandă?') : __('Cere informații despre casa de 22 m²') }}</h2>
                @unless($sales)<p>{{ __('Comanda online nu este deschisă încă. Momentan primim cereri de informare, fără nicio plată.') }}</p>@endunless
                @endif
                @if(session('shop_notice'))<div class="notice notice--warn" role="status"><p>{{ session('shop_notice') }}</p></div>@endif
                @if(session('shop_inquiry_ref'))
                    <div class="notice notice--ok" role="status" tabindex="-1" data-error-summary>
                        <p><strong>{{ __('Am înregistrat cererea ta.') }}</strong> {{ __('Referința este') }} <strong>{{ session('shop_inquiry_ref') }}</strong>. {{ __('Te contactăm pe e-mailul sau telefonul lăsat.') }}</p>
                    </div>
                @else
                    @include('shop.partials.errors', ['only' => ['name', 'email', 'phone', 'units', 'message', 'privacy', 'idempotency_key']])
                    @include('shop.partials.contact-form', ['action' => lpath('tiny-house-22/informare/'), 'kind' => 'info', 'submit' => __('Trimite cererea'), 'idem' => $idem, 'disabled' => $preview, 'site' => $separate])
                @endif
            </div>
            <aside class="stack">
                <div class="shop-box stack">
                    <h3 class="shop-h3">{{ __('Pentru pensiuni și comenzi multiple') }}</h3>
                    <p class="small">{{ __('Ai nevoie de mai multe case pentru o pensiune sau un proiect turistic? Discutăm separat cantitatea, etapele și logistica.') }}</p>
                    <p><a href="{{ lpath('tiny-house-22/pensiuni-comenzi-multiple/') }}">{{ __('Trimite o cerere dedicată') }}</a></p>
                </div>
                <div class="shop-box stack">
                    <h3 class="shop-h3">{{ __('Telefon / WhatsApp') }}</h3>
                    <p><a class="shop-phone" href="tel:{{ config('podreg.company.phone') }}">{{ config('podreg.company.phone_display') }}</a></p>
                    @if($wa)<p class="small"><a href="https://wa.me/{{ $wa }}" rel="noopener">{{ __('Scrie-ne pe WhatsApp') }}</a></p>@endif
                    @if($sku->c('tagline'))<p class="small muted">{{ $sku->c('tagline') }}</p>@endif
                </div>
            </aside>
        </div>
    </section>
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
