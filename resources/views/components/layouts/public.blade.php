{{--
  CONTRACT layout public (deținut de agentul UI; ceilalți doar îl folosesc):
    <x-layouts.public :title="..." :description="..." :noindex="false" :canonical="null" :alternates="[]" body-class="">
        <x-slot:head> ...meta/JSON-LD suplimentar... </x-slot:head>
        ...conținut...
    </x-layouts.public>
  $alternates = ['ro' => 'https://…', 'en' => 'https://…'] (doar limbile publicate ale aceleiași entități).

  Opțional (extensii compatibile):
    :seo="$meta"            App\Domain\Seo\Meta — completează title/description/canonical/alternates/OG/JSON-LD/breadcrumbs
    :image="..."            imagine Open Graph (URL absolut)
    <x-slot:actionBar>      conținutul barei unice de acțiune de pe mobil (implicit: telefon + estimare)
    :action-bar="false"     pagina nu vrea bară (ex. checkout)
    :tracking="false"      pagină privată (cod secret în adresă): niciun script Google, pentru că ar trimite adresa mai departe
    @push('head') / @push('scripts')   stive pentru module
  JS global: window.PodregSurfaces (straturi/suprafețe fixe), window.PodregConsent, window.podregTrack(event, params).
  CSS: tokens în resources/css/tokens.css (var(--c-forest) …) + utilitare Tailwind (bg-forest, text-muted …).
--}}
@props(['title' => null, 'description' => null, 'noindex' => false, 'canonical' => null, 'alternates' => [], 'bodyClass' => '', 'seo' => null, 'image' => null, 'actionBar' => null, 'tracking' => true, 'barHideOver' => '[data-lead-form]'])
@use('App\Domain\Google\GoogleTags')
@use('App\Domain\Seo\Meta')
@use('App\Domain\Seo\Urls')
@use('App\View\Nav')
@php
    $locale = app()->getLocale();
    $locales = config('podreg.locales');
    $title = $seo?->title ?? $title;
    $description = $seo?->description ?? Meta::clip($description);
    $noindex = $noindex || ($seo?->noindex ?? false);
    $canonical = $seo?->canonical ?? $canonical;
    $alternates = array_intersect_key(($seo?->alternates ?? []) ?: (array) $alternates, $locales);
    $image = $seo?->image ?? $image;
    $fullTitle = $title ? (str_contains($title, 'PODREG') ? $title : $title.' | PODREG') : 'PODREG';
    // Datele firmei vin din setări (CMS); config-ul e doar rezervă pentru telefon și localitate, cât timp setările sunt goale.
    $cfgCompany = config('podreg.company');
    $phone = (string) (setting('company.phone') ?: $cfgCompany['phone']);
    $company = [
        'phone' => preg_replace('/[^0-9+]/', '', $phone),
        'phone_display' => setting('company.phone') ?: $cfgCompany['phone_display'],
        'locality' => setting('company.locality') ?: $cfgCompany['locality'],
        'county' => setting('company.county') ?: $cfgCompany['county'],
    ];
    $siteText = fn (string $key) => is_array($v = setting('site.'.$key)) ? ($v[app()->getLocale()] ?? null) : (is_string($v) ? $v : null);
    $nav = Nav::main();
    $here = '/'.trim(request()->getPathInfo(), '/').'/';
    $here = $here === '//' ? '/' : $here;
    $query = request()->only(['opt']);
    $showBar = $actionBar !== false;
    $googleTags = $tracking ? GoogleTags::client() : null;
    $marketing = GoogleTags::needsMarketing();
    $legal = Nav::legal();
@endphp
<!doctype html>
<html lang="{{ $locales[$locale]['hreflang'] ?? $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle }}</title>
    @if($description)<meta name="description" content="{{ $description }}">@endif
    @if($noindex)<meta name="robots" content="noindex, nofollow">@endif
    @if($canonical)<link rel="canonical" href="{{ $canonical }}">@endif
    @if(! $noindex && count($alternates) > 0)
        @foreach($alternates as $l => $u)
            <link rel="alternate" hreflang="{{ $locales[$l]['hreflang'] }}" href="{{ $u }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ $alternates[config('podreg.default_locale')] ?? reset($alternates) }}">
    @endif
    <meta property="og:site_name" content="PODREG">
    <meta property="og:type" content="{{ $seo?->type === 'product' ? 'product' : 'website' }}">
    <meta property="og:title" content="{{ $title ?: 'PODREG' }}">
    @if($description)<meta property="og:description" content="{{ $description }}">@endif
    @if($canonical)<meta property="og:url" content="{{ $canonical }}">@endif
    <meta property="og:locale" content="{{ $locales[$locale]['og'] ?? 'ro_RO' }}">
    @foreach($alternates as $l => $u)
        @if($l !== $locale)<meta property="og:locale:alternate" content="{{ $locales[$l]['og'] }}">@endif
    @endforeach
    @if($image)
        <meta property="og:image" content="{{ $image }}">
        <meta name="twitter:card" content="summary_large_image">
    @endif
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if($v = GoogleTags::verificationCode(setting('google.site_verification')))<meta name="google-site-verification" content="{{ $v }}">@endif
    @if($v = GoogleTags::verificationCode(setting('bing.site_verification')))<meta name="msvalidate.01" content="{{ $v }}">@endif
    <meta name="theme-color" content="#173F2D">
    <link rel="icon" href="/favicon.png" type="image/png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @foreach(($seo?->allJsonLd() ?? []) as $node)
        <script type="application/ld+json">{!! Meta::encode($node) !!}</script>
    @endforeach
    @if($googleTags)<script type="application/json" id="google-tags">@json($googleTags)</script>@endif{{-- pornit doar după acord: resources/js/core/google.js --}}
    @stack('head')
    {{ $head ?? '' }}
</head>
<body class="{{ $bodyClass }}"
      data-txt-fav-on="{{ __('Salvat la favorite') }}" data-txt-fav-off="{{ __('Scos de la favorite') }}"
      data-txt-cmp-on="{{ __('Adăugat la comparație') }}" data-txt-cmp-off="{{ __('Scos din comparație') }}"
      data-txt-cmp-max="{{ __('Poți compara cel mult 3 modele. Scoate unul din listă.') }}" data-txt-remove="{{ __('Scoate') }}">
    <a class="skip-link" href="#continut">{{ __('Sari la conținut') }}</a>

    <header class="site-header">
        <div class="wrap site-header__row">
            <a class="brand" href="{{ Urls::system('home', in_array($locale, Urls::siteLocales(), true) ? $locale : 'ro') }}" aria-label="PODREG — {{ __('Acasă') }}">
                <img src="/img/site/logo-96.png" srcset="/img/site/logo-96.png 1x, /img/site/logo-192.png 2x" width="44" height="44" alt="">
                <span>PODREG</span>
            </a>

            <nav class="nav" aria-label="{{ __('Navigare principală') }}">
                <ul>
                    @foreach($nav as $link)
                        <li><a href="{{ $link['url'] }}" @if($link['url'] === $here) aria-current="page" @endif>{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
            </nav>

            <div class="header-tools">
                <a class="icon-btn header-phone" href="tel:{{ $company['phone'] }}" data-track="phone_click" data-track-params='{"place":"header"}' aria-label="{{ __('Sună la') }} {{ $company['phone_display'] }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z" stroke-linejoin="round"/></svg>
                    <span>{{ $company['phone_display'] }}</span>
                </a>

                <details class="lang" data-popup>
                    <summary class="icon-btn" aria-label="{{ __('Favorite') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z" stroke-linejoin="round"/></svg>
                        <span class="badge" data-fav-count hidden>0</span>
                    </summary>
                    <div class="popover">
                        <h2 class="h3">{{ __('Modele salvate') }}</h2>
                        <p class="small muted" data-fav-empty>{{ __('Nu ai salvat niciun model. Apasă „Salvează” pe un model ca să îl regăsești aici, pe acest dispozitiv.') }}</p>
                        <ul data-fav-list></ul>
                        <noscript><p class="small muted">{{ __('Favoritele au nevoie de JavaScript.') }}</p></noscript>
                    </div>
                </details>

                @if(count($alternates) > 1)
                    <details class="lang" data-popup>
                        <summary class="icon-btn" aria-label="{{ __('Limba') }}: {{ $locales[$locale]['name'] }}">
                            <span aria-hidden="true">{{ strtoupper($locale) }}</span>
                        </summary>
                        <ul class="lang__panel">
                            @foreach($alternates as $l => $u)
                                @php $rel = parse_url($u, PHP_URL_PATH) ?: '/'; @endphp
                                <li><a href="{{ $rel }}{{ $query ? '?'.http_build_query($query) : '' }}" hreflang="{{ $locales[$l]['hreflang'] }}" lang="{{ $locales[$l]['hreflang'] }}" data-lang-link @if($l === $locale) aria-current="true" @endif>{{ $locales[$l]['name'] }}</a></li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                <details class="menu" data-popup>
                    <summary class="icon-btn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke-linecap="round"/></svg>
                        <span>{{ __('Meniu') }}</span>
                    </summary>
                    <nav class="menu__panel" aria-label="{{ __('Meniu') }}">
                        <ul>
                            @foreach($nav as $link)
                                <li><a href="{{ $link['url'] }}" @if($link['url'] === $here) aria-current="page" @endif>{{ $link['label'] }}</a></li>
                            @endforeach
                            <li><a href="tel:{{ $company['phone'] }}">{{ __('Sună la') }} {{ $company['phone_display'] }}</a></li>
                        </ul>
                    </nav>
                </details>
            </div>
        </div>
    </header>

    @includeIf('shop.partials.campaign')

    @if($seo && count($seo->breadcrumbs) > 1)
        <nav class="wrap crumbs" aria-label="{{ __('Ești aici') }}">
            <ol>
                @foreach($seo->breadcrumbs as [$label, $url])
                    <li>@if($url && ! $loop->last)<a href="{{ $url }}">{{ $label }}</a>@else<span aria-current="page">{{ $label }}</span>@endif</li>
                @endforeach
            </ol>
        </nav>
    @endif

    @if($pv = \Illuminate\Support\Facades\View::shared('cmsPreview') ?? null)
        <div class="preview-bar" role="status"><strong>PREVIZUALIZARE</strong> {{ strtoupper($pv['locale']) }} · {{ $pv['published'] ? 'publicat' : 'ciornă — vizibil doar ție' }}@if($pv['untitled']) · Această limbă nu are încă titlu. Pagina nu poate fi publicată în {{ strtoupper($pv['locale']) }} până nu este tradusă complet.@endif</div>
    @endif
    <main id="continut" tabindex="-1">{{ $slot }}</main>

    <footer class="site-footer on-dark">
        <div class="wrap">
            <div class="footer-grid">
                <div class="stack">
                    <p style="font-weight:800;letter-spacing:.04em;font-size:1.25rem">PODREG</p>
                    <p>{{ $siteText('footer_text') ?: __('Afacere de familie. Case și construcții din lemn masiv, făcute în atelierul din :locality, județul :county.', ['locality' => $company['locality'], 'county' => $company['county']]) }}</p>
                    <p><a href="tel:{{ $company['phone'] }}" data-track="phone_click" data-track-params='{"place":"footer"}'>{{ $company['phone_display'] }}</a>@if($email = setting('company.email'))<br><a href="mailto:{{ $email }}">{{ $email }}</a>@endif</p>
                </div>
                <div>
                    <h2>{{ __('Catalog') }}</h2>
                    <ul>
                        @foreach(Nav::categories() as $link)<li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>@endforeach
                        @if(in_array($locale, Urls::siteLocales(), true))<li><a href="{{ Urls::system('projects') }}">{{ __('Proiecte') }}</a></li>@endif
                    </ul>
                </div>
                <div>
                    <h2>{{ __('PODREG') }}</h2>
                    <ul>@foreach(Nav::footer() as $link)<li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>@endforeach</ul>
                </div>
                <div>
                    <h2>{{ __('Date firmă') }}</h2>
                    <ul>
                        @if($v = setting('company.legal_name'))<li>{{ $v }}</li>@endif
                        @if($v = setting('company.cui'))<li>CUI: {{ $v }}</li>@endif
                        @if($v = setting('company.reg_com'))<li>{{ __('Reg. Com.') }}: {{ $v }}</li>@endif
                        <li>@if($v = setting('company.street')){{ $v }}, @endif{{ $company['locality'] }}, {{ __('jud.') }} {{ $company['county'] }}, {{ __('România') }}</li>
                    </ul>
                </div>
            </div>
            <div class="footer-legal">
                <span>© {{ now()->year }} PODREG</span>
                <span>
                    @foreach($legal as $link)<a href="{{ $link['url'] }}">{{ $link['label'] }}</a> · @endforeach
                    <button type="button" class="link-btn" style="color:inherit" data-cookie-settings>{{ __('Setări cookies') }}</button>
                </span>
            </div>
        </div>
    </footer>

    @if($showBar)
        <div class="action-bar" data-action-bar data-hide-over="{{ $barHideOver }}">
            @if($actionBar)
                {{ $actionBar }}
            @else
                <a class="btn btn--ghost" href="tel:{{ $company['phone'] }}" data-track="phone_click" data-track-params='{"place":"bar"}'>{{ __('Sună') }}</a>
                @if(in_array($locale, Urls::siteLocales(), true))
                    <a class="btn btn--grow" href="{{ Urls::system('configurator') }}" data-track="cta_click" data-track-params='{"cta":"bar_estimate"}'>{{ __('Cere o estimare') }}</a>
                @endif
            @endif
        </div>
    @endif

    <div class="tray on-dark" data-compare-tray data-base="{{ lpath('compara/') }}" hidden>
        <span>{{ __('Compari') }} <strong data-compare-count>0</strong>/3</span>
        <a class="btn btn--lime" href="{{ lpath('compara/') }}">{{ __('Compară') }}</a>
        <button type="button" class="icon-btn" style="color:inherit" data-compare-clear aria-label="{{ __('Golește comparația') }}">✕</button>
    </div>

    <div class="cookie on-dark" data-cookie-banner @if($marketing) data-marketing @endif role="region" aria-label="{{ __('Cookies') }}" hidden>
        <div class="cookie__row">
            <p class="small">{{ $marketing ? __('Folosim cookies necesare pentru funcționarea site-ului. Cu acordul tău, folosim și cookies Google de măsurare și de publicitate, ca să îmbunătățim paginile și reclamele. Poți schimba alegerea oricând din subsol.') : __('Folosim cookies necesare pentru funcționarea site-ului. Cu acordul tău, folosim și cookies de măsurare, ca să îmbunătățim paginile. Poți schimba alegerea oricând din subsol.') }} <a href="{{ url('/politica-de-cookie/') }}" style="color:inherit;text-decoration:underline">{{ __('Politica de cookies') }}</a></p>
            <div class="cookie__actions">
                <button type="button" class="btn btn--on-dark" data-consent-choice="necessary">{{ __('Doar necesare') }}</button>
                <button type="button" class="btn btn--lime" data-consent-choice="all">{{ __('Accept toate') }}</button>
            </div>
        </div>
    </div>

    <div class="sr-only" aria-live="polite" data-live></div>
    @includeIf('chat.widget')
    @stack('scripts')
</body>
</html>
