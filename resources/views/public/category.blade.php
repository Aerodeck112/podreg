@use('App\Domain\Seo\Urls')
<x-layouts.public :seo="$meta" body-class="page-category">
    <div class="wrap section--tight" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-6)">
            <h1 class="h1">{{ $name }}</h1>
            @if(! $intro && $category->t('summary'))<p class="lead muted">{{ $category->t('summary') }}</p>@endif
        </header>

        @if($stages->count() > 1)
            <nav class="filters" aria-label="{{ __('Filtrează după stadiul livrării') }}" style="margin-bottom:var(--s-5)">
                <a class="filter" href="{{ Urls::url($category) }}" @if($activeStage === '') aria-current="true" @endif>{{ __('Toate') }} ({{ $total }})</a>
                @foreach($stages as $s)
                    <a class="filter" rel="nofollow" href="{{ Urls::url($category) }}?stadiu={{ $s->value }}" @if($activeStage === $s->value) aria-current="true" @endif>{{ __($s->label()) }}</a>
                @endforeach
            </nav>
        @endif

        @if($intro)
            <div class="content" style="margin-bottom:var(--s-7)">@include('public.partials.content', ['sections' => $intro, 'galleryTitle' => $name])</div>
        @endif
        @if($items->isNotEmpty())
            <div class="grid-cards">
                @foreach($items as $item)<x-item-card :item="$item" heading="h2" :lead="$leads[$item->id] ?? null" />@endforeach
            </div>
            <p class="small muted" style="margin-top:var(--s-5)">{{ __('Tipul construcției și stadiul livrării sunt afișate separat. Un proiect executat este un exemplu de lucrare, nu un produs pe stoc.') }}</p>
        @else
            <div class="notice stack">
                <p><strong>{{ __('Încă nu am publicat modele în această categorie.') }}</strong></p>
                <p>{{ __('Spune-ne ce cauți și îți trimitem exemple de lucrări apropiate.') }} <a href="{{ Urls::system('contact') }}">{{ __('Scrie-ne') }}</a></p>
            </div>
        @endif
        <div style="margin-top:var(--s-7);max-width:48rem">@include('public.partials.faq', ['faqs' => collect()])</div>
    </div>
</x-layouts.public>
