<x-layouts.public :seo="$meta" body-class="page-cms page-cms--{{ $page->template }}">
    <article class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-6)">
            <h1 class="h1">{{ $page->t('title') }}</h1>
            @if($page->t('summary'))<p class="lead muted">{{ $page->t('summary') }}</p>@endif
        </header>
        <div class="stack-lg">@include('public.partials.blocks', ['blocks' => $blocks])</div>
    </article>
</x-layouts.public>
