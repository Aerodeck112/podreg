<x-layouts.public :seo="$meta" body-class="page-cms page-cms--{{ $page->template }}">
    <article class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <header class="stack" style="margin-bottom:var(--s-6)">
            <h1 class="h1">{{ $h1 }}</h1>
        </header>
        <div class="content content--page">@include('public.partials.content', ['sections' => $sections, 'galleryTitle' => $h1, 'formMode' => $page->code === 'contact' ? 'contact' : 'link'])</div>
    </article>
</x-layouts.public>
