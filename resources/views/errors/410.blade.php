@use('App\Domain\Seo\Urls')
@php $meta = new \App\Domain\Seo\Meta(__('Pagina a fost retrasă'), null, null, [], true); $l = in_array(app()->getLocale(), Urls::siteLocales(), true) ? app()->getLocale() : 'ro'; @endphp
<x-layouts.public :seo="$meta" body-class="page-error">
    <div class="wrap section stack-lg">
        <header class="stack">
            <p class="chip">410</p>
            <h1 class="h1">{{ __('Pagina aceasta a fost retrasă definitiv') }}</h1>
            <p class="lead muted">{{ __('Conținutul nu mai este disponibil. Găsești modelele și proiectele actuale mai jos.') }}</p>
        </header>
        <p class="state-row"><a class="btn" href="{{ Urls::system('projects', $l) }}">{{ __('Vezi proiectele') }}</a> <a class="btn btn--ghost" href="{{ Urls::system('contact', $l) }}">{{ __('Scrie-ne') }}</a></p>
    </div>
</x-layouts.public>
