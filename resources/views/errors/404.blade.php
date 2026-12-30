@use('App\Domain\Seo\Urls')
@use('App\View\Nav')
@php
    $meta = new \App\Domain\Seo\Meta(__('Pagina nu a fost găsită'), null, null, [], true);
    $ok = in_array(app()->getLocale(), Urls::siteLocales(), true);
    $l = $ok ? app()->getLocale() : 'ro';
@endphp
<x-layouts.public :seo="$meta" body-class="page-error">
    <div class="wrap section stack-lg">
        <header class="stack">
            <p class="chip">404</p>
            <h1 class="h1">{{ __('Pagina aceasta nu există sau a fost mutată') }}</h1>
            <p class="lead muted">{{ __('Adresa poate fi scrisă greșit sau modelul nu mai este publicat. De aici ajungi repede unde aveai treabă.') }}</p>
        </header>
        <ul class="filters" style="list-style:none;padding:0">
            @foreach(Nav::categories() as $link)<li><a class="filter" href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>@endforeach
            <li><a class="filter" href="{{ Urls::system('projects', $l) }}">{{ __('Proiecte') }}</a></li>
            <li><a class="filter" href="{{ Urls::system('configurator', $l) }}">{{ __('Configurator') }}</a></li>
            <li><a class="filter" href="{{ Urls::system('contact', $l) }}">{{ __('Contact') }}</a></li>
        </ul>
        <p><a class="btn" href="{{ Urls::system('home', $l) }}">{{ __('Mergi la prima pagină') }}</a></p>
    </div>
</x-layouts.public>
