@use('App\View\Img')
@use('App\Domain\Seo\Urls')
<x-layouts.public :seo="$meta" body-class="page-about">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-6)">
            <h1 class="h1">{{ __('Lemn natural, meșteșug și tehnologie de azi') }}</h1>
            <p class="lead muted">{{ __('PODREG este o afacere de familie din Răstolița, județul Mureș, la poalele Munților Călimani. Construim din lemn din 1994.') }}</p>
        </header>
        <div class="two-col" style="align-items:start">
            <div class="prose">
                <p>{{ __('Povestea PODREG nu a început cu o linie de producție, ci cu o familie, cu lemnul și cu dorința de a construi ceva care să rămână. Afacerea s-a născut în 1994, la Răstolița, în jurul unui material pe care oamenii acestor locuri îl cunosc de secole.') }}</p>
                <p>{{ __('Astăzi suntem la a doua generație, iar a treia crește lângă noi. Pentru noi, continuitatea înseamnă o meserie primită, o experiență acumulată și răspunderea de a o duce mai departe.') }}</p>
                <h2>{{ __('Aceeași meserie, o nouă generație') }}</h2>
                <p>{{ __('În atelierul din Răstolița lucrează tâmplari și dulgheri care aleg lemnul, îl prelucrează și știu să transforme o grindă într-un element de structură. Nu suntem o fabrică de case de serie.') }}</p>
                <h2>{{ __('De ce lemn masiv') }}</h2>
                <p>{{ __('Lemnul masiv poate fi în același timp structură și arhitectură. O grindă susține construcția și rămâne vizibilă; fibra, nodurile și variațiile de culoare devin parte din casă.') }}</p>
                <p><a class="btn" href="{{ Urls::system('projects') }}">{{ __('Vezi proiectele') }}</a></p>
            </div>
            <x-pic :img="Img::fromStatic('interior-structura', __('Structură de acoperiș din lemn și mezanin, într-o casă construită de PODREG'))" ratio="4x3" sizes="(min-width: 48rem) 45vw, 100vw" />
        </div>
    </div>
</x-layouts.public>
