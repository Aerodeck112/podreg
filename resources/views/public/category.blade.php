@use('App\Domain\Seo\Urls')
<x-layouts.public :seo="$meta" body-class="page-category">
    <div class="wrap section--tight" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-6)">
            <h1 class="h1">{{ $name }}</h1>
            @if(! $sections && $category->t('summary'))<p class="lead muted">{{ $category->t('summary') }}</p>@endif
        </header>

        @if($stages->count() > 1)
            <nav class="filters" aria-label="{{ __('Filtrează după stadiul livrării') }}" style="margin-bottom:var(--s-5)">
                <a class="filter" href="{{ Urls::url($category) }}" @if($activeStage === '') aria-current="true" @endif>{{ __('Toate') }} ({{ $total }})</a>
                @foreach($stages as $s)
                    <a class="filter" rel="nofollow" href="{{ Urls::url($category) }}?stadiu={{ $s->value }}" @if($activeStage === $s->value) aria-current="true" @endif>{{ __($s->label()) }}</a>
                @endforeach
            </nav>
        @endif

        @if($sections)
            {{-- Lista originală a categoriei, în ordinea de pe site; peste ea: tipul construcției și prețul fiecărui model. --}}
            <div class="content content--listing">@include('public.partials.content', ['sections' => $sections, 'galleryTitle' => $name, 'itemsByPath' => $itemsByPath])</div>
            @if($unlisted->isNotEmpty())
                <h2 class="h2" style="margin:var(--s-8) 0 var(--s-5)">{{ __('Alte modele din categorie') }}</h2>
                <div class="grid-cards">@foreach($unlisted as $item)<x-item-card :item="$item" />@endforeach</div>
            @endif
        @elseif($items->isNotEmpty())
            <div class="grid-cards">
                @foreach($items as $item)<x-item-card :item="$item" heading="h2" />@endforeach
            </div>
            <p class="small muted" style="margin-top:var(--s-5)">{{ __('Tipul construcției și stadiul livrării sunt afișate separat. Un proiect executat este un exemplu de lucrare, nu un produs pe stoc.') }}</p>
        @else
            <div class="notice stack">
                <p><strong>{{ __('Încă nu am publicat modele în această categorie.') }}</strong></p>
                <p>{{ __('Spune-ne ce cauți și îți trimitem exemple de lucrări apropiate.') }} <a href="{{ Urls::system('contact') }}">{{ __('Scrie-ne') }}</a></p>
            </div>
        @endif
    </div>
</x-layouts.public>
