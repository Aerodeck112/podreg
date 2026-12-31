{{--
  Asistentul AI — punct de intrare discret. Aici se redă DOAR butonul (cu CSS-ul lui minim, inline);
  /chat-assets/chat.js și chat.css se descarcă abia la primul click. Fără cookie-uri: tokenul anonim al conversației
  stă în sessionStorage. Contextul modelului = pagina curentă (serverul o rezolvă din `page`).
  Coexistă cu bara mobilă, bannerul de cookies și pop-up-ul de campanie prin window.PodregSurfaces (--surface-bottom).
--}}
@use('App\Domain\Chat\ChatSettings')
@use('App\Domain\Seo\Urls')
@use('App\View\Nav')
@php
    $chatOn = false;
    try {
        $chatOn = ChatSettings::enabled() && Route::has('chat.message');
    } catch (\Throwable) {
    }
@endphp
@if($chatOn)
    @php
        $chatLocale = app()->getLocale();
        $chatPhone = config('podreg.company.phone');
        $chatPhoneDisplay = config('podreg.company.phone_display');
        $chatContact = in_array($chatLocale, Urls::siteLocales(), true) ? Urls::system('contact') : Urls::system('contact', 'ro');
        $chatPrivacy = collect(Nav::legal())->first(fn ($l) => preg_match('/confiden|privacy|поверител/iu', $l['url'].' '.$l['label']));
        $chatUi = trans('chat.ui');
        $chatUi['call'] = trans('chat.ui.call', ['phone' => $chatPhoneDisplay]);
        $chatUi['failed'] = trans('chat.ui.failed', ['phone' => $chatPhoneDisplay]);
        $chatVersion = config('podreg.version');
    @endphp
    <style>
        .pchat__fab{position:fixed;right:var(--gutter,1rem);bottom:calc(var(--surface-bottom,0px) + .75rem + env(safe-area-inset-bottom,0px));z-index:var(--z-floating,60);display:inline-flex;align-items:center;gap:.5rem;min-height:44px;min-width:44px;padding:.55rem .9rem;border:2px solid var(--c-forest,#173f2d);border-radius:var(--r-1,3px);background:var(--c-paper,#fff);color:var(--c-forest,#173f2d);font:700 var(--fs-sm,.9375rem)/1.2 var(--font,system-ui,sans-serif);cursor:pointer;box-shadow:var(--sh-2,0 14px 34px -16px rgb(23 63 45/.35));transition:bottom var(--dur-2,260ms) var(--ease,ease),background-color var(--dur-1,140ms)}
        .pchat__fab:hover{background:var(--c-sage,#dce5dd)}
        .pchat__fab:focus-visible{outline:3px solid var(--c-amber,#dfb45f);outline-offset:2px}
        .pchat__fab svg{width:1.25rem;height:1.25rem;flex:none}
        .pchat__fab[aria-expanded=true]{display:none}
        body:has([data-compare-tray]:not([hidden])) .pchat__fab{bottom:calc(var(--surface-bottom,0px) + 4.75rem)}
        @media (max-width:39.99rem){.pchat__fab{padding:.55rem}.pchat__fab span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}}
        @media print{.pchat{display:none}}
    </style>
    <div class="pchat" data-chat
         data-endpoint="{{ route('chat.message', [], false) }}"
         data-locale="{{ $chatLocale }}"
         data-css="/chat-assets/chat.css?v={{ $chatVersion }}"
         data-js="/chat-assets/chat.js?v={{ $chatVersion }}"
         data-phone="{{ $chatPhone }}"
         data-contact="{{ $chatContact }}"
         data-privacy="{{ $chatPrivacy['url'] ?? '' }}"
         data-ui="{{ json_encode($chatUi, JSON_UNESCAPED_UNICODE) }}">
        <button type="button" class="pchat__fab" data-chat-open aria-haspopup="dialog" aria-expanded="false" aria-controls="pchat-panel" aria-label="{{ $chatUi['open'] }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 5h16v11H9l-5 4V5Z" stroke-linejoin="round"/><path d="M8 9h8M8 12.5h5" stroke-linecap="round"/></svg>
            <span>{{ $chatUi['open'] }}</span>
        </button>
        <noscript><a class="pchat__fab" href="{{ $chatContact }}">{{ $chatUi['contact'] }}</a></noscript>
    </div>
    <script>
        (function () {
            var root = document.querySelector('[data-chat]'), btn = root && root.querySelector('[data-chat-open]'), loading = false;
            if (!btn) return;
            window.PodregSurfaces && window.PodregSurfaces.register('chat', btn, { layer: 'floating' });
            btn.addEventListener('click', function () {
                if (window.PodregChat) return window.PodregChat.open();
                if (loading) return;
                loading = true;
                btn.setAttribute('aria-busy', 'true');
                var pending = 2, failed = false;
                function ready() { if (--pending === 0 && !failed) { btn.removeAttribute('aria-busy'); window.PodregChat && window.PodregChat.open(); } }
                function fail() { failed = true; loading = false; btn.removeAttribute('aria-busy'); location.href = root.dataset.contact; }
                var css = document.createElement('link');
                css.rel = 'stylesheet';
                css.href = root.dataset.css;
                css.onload = ready;
                css.onerror = ready; // fără stiluri panoul rămâne utilizabil
                document.head.appendChild(css);
                var js = document.createElement('script');
                js.src = root.dataset.js;
                js.onload = ready;
                js.onerror = fail;
                document.head.appendChild(js);
            });
        })();
    </script>
@endif
