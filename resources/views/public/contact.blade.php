@php $c = config('podreg.company'); @endphp
<x-layouts.public :seo="$meta" body-class="page-contact">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <div class="two-col" style="align-items:start">
            @if($sections)
                <div class="stack-lg">
                    <header><h1 class="h1">{{ $h1 }}</h1></header>
                    <div class="content content--side">@include('public.partials.content', ['sections' => $sections, 'galleryTitle' => $h1, 'formMode' => 'skip'])</div>
                </div>
            @else
            <div class="stack-lg">
                <header class="stack">
                    <h1 class="h1">{{ __('Scrie-ne despre proiectul tău') }}</h1>
                    <p class="lead muted">{{ __('Răspunde un om din echipa PODREG, pe canalul pe care îl alegi.') }}</p>
                </header>
                <dl class="stack">
                    <div><dt class="small muted">{{ __('Telefon') }}</dt><dd style="margin:0"><a class="h3" href="tel:{{ $c['phone'] }}" data-track="phone_click" data-track-params='{"place":"contact"}'>{{ $c['phone_display'] }}</a></dd></div>
                    @if($email = setting('company.email'))<div><dt class="small muted">{{ __('E-mail') }}</dt><dd style="margin:0"><a href="mailto:{{ $email }}">{{ $email }}</a></dd></div>@endif
                    <div><dt class="small muted">{{ __('Atelier') }}</dt><dd style="margin:0">@if($v = setting('company.street')){{ $v }}, @endif{{ $c['locality'] }}, {{ __('județul :county', ['county' => $c['county']]) }}, {{ __('România') }}</dd></div>
                    @if($v = setting('company.hours'))<div><dt class="small muted">{{ __('Program') }}</dt><dd style="margin:0">{{ $v }}</dd></div>@endif
                </dl>
                <p class="notice small">{{ __('Pentru o estimare pe suprafață, folosește configuratorul: primești cifra pe e-mail.') }} <a href="{{ \App\Domain\Seo\Urls::system('configurator') }}">{{ __('Deschide configuratorul') }}</a></p>
            </div>
            @endif
            <div class="panel">@include('public.partials.lead-form', ['form' => 'contact', 'item' => null])</div>
        </div>
    </div>
</x-layouts.public>
