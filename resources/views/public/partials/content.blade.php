{{-- Conținutul unei entități, în ordinea originală (App\View\Content::sections). Textele importate nu se rescriu aici.
     Parametri: $sections; opțional $formMode ('contact' = formularul de contact în pagină, 'skip' = pagina are deja formularul, altfel link),
     $priceNote (bool: afișează șirul de preț când nu apare deja în text), $galleryTitle. --}}
@use('App\View\Content')
@use('App\Domain\Seo\Urls')
@php
    $formMode = $formMode ?? 'link';
    $galleryTitle = $galleryTitle ?? '';
    $formShown = false;
    $rows = 0;
@endphp
<!--content-->
@foreach($sections as $sec)
    @php
        $fig = $sec['figure'];
        $hasText = $sec['heading'] || collect($sec['nodes'])->contains(fn ($n) => $n['t'] !== 'gallery');
    @endphp
    @php $flip = ($alternate ?? false) && $fig && $hasText && ! $sec['figureFirst'] && $rows++ % 2 === 1; @endphp
    <section @class(['csec', 'csec--flip' => $flip, 'csec--text' => ! $fig && $sec['heading'], 'csec--row' => $fig && $hasText, 'csec--figure-first' => $fig && $sec['figureFirst']])>
        @if($fig && $sec['figureFirst'])
            <figure @class(['csec__figure', 'csec__figure--small' => $fig->w && $fig->w < 700])><x-pic :img="$fig" :ratio="null" sizes="(min-width: 60rem) 45vw, 100vw" />@if($fig->caption)<figcaption class="small muted">{{ $fig->caption }}</figcaption>@endif</figure>
        @endif
        @if($hasText)
            <div class="csec__body">
                @if($sec['kicker'] || $sec['heading'])
                <div class="csec__head">
                @if($sec['kicker'])<p class="csec__kicker">{{ $sec['kicker'] }}</p>@endif
                @if($sec['heading'])<{{ $sec['heading']['tag'] }} class="csec__title {{ $sec['heading']['tag'] === 'h2' ? 'h2' : 'h3' }}">{{ $sec['heading']['text'] }}</{{ $sec['heading']['tag'] }}>@endif
                </div>
                @endif
                @if(collect($sec['nodes'])->contains(fn ($n) => $n['t'] !== 'gallery'))
                <div class="csec__main">
                @foreach($sec['nodes'] as $n)
                    @switch($n['t'])
                        @case('html')
                            <div class="prose">{!! $n['html'] !!}</div>
                            @break
                        @case('cta')
                            <p class="csec__cta"><a class="btn btn--ghost" href="{{ $n['url'] }}" @if($n['external']) rel="nofollow noopener" @endif
                                   @if(str_starts_with($n['url'], 'tel:')) data-track="phone_click" data-track-params='{"place":"content"}' @endif>{{ $n['label'] }}</a></p>
                            @break
                        @case('price')
                            @if(($priceNote ?? true) && $n['raw'] !== '' && ! $n['approved'] && ! Content::mentions($sections, $n['raw']))
                                <p class="price-raw"><strong class="nums" data-price-raw>{{ $n['raw'] }}</strong>
                                    <span class="small muted">{{ __('preț afișat ca pe site; devizul calculat necesită confirmare') }}</span></p>
                            @endif
                            @break
                        @case('video')
                        @case('script_embed')
                            @include('public.partials.tour', ['n' => $n, 'title' => $sec['heading']['text'] ?? $galleryTitle, 'poster' => null])
                            @break
                        @case('form')
                            @php
                                $mode = $formMode;
                                if ($mode === 'home') {
                                    $mode = str_contains(mb_strtolower(($sec['heading']['text'] ?? '').' '.($sec['kicker'] ?? '')), 'configur') ? 'configurator' : 'contact';
                                }
                            @endphp
                            @if($mode === 'contact' && ! $formShown && isset($formKey))
                                @php $formShown = true; @endphp
                                <div class="panel csec__form">@include('public.partials.lead-form', ['form' => 'contact', 'item' => null])</div>
                            @elseif($mode === 'link' || $mode === 'contact')
                                <p class="csec__cta"><a class="btn" href="{{ Urls::system('contact') }}">{{ __('Scrie-ne') }}</a></p>
                            @elseif($mode === 'configurator')
                                <p class="csec__cta"><a class="btn" href="{{ Urls::system('configurator') }}">{{ __('Deschide configuratorul') }}</a></p>
                            @endif
                            @break
                        @case('cms')
                            @include('public.partials.blocks', ['blocks' => [$n['block']]])
                            @break
                    @endswitch
                @endforeach
                </div>
                @endif
            </div>
        @endif
        @foreach($sec['nodes'] as $n)
            @if($n['t'] === 'gallery')
                @include('public.partials.gallery', ['images' => collect($n['images']), 'title' => $galleryTitle, 'tabs' => false, 'placeholder' => false, 'eager' => false])
            @endif
        @endforeach
        @if($fig && ! $sec['figureFirst'])
            <figure @class(['csec__figure', 'csec__figure--small' => $fig->w && $fig->w < 700])><x-pic :img="$fig" :ratio="null" sizes="(min-width: 60rem) 45vw, 100vw" />@if($fig->caption)<figcaption class="small muted">{{ $fig->caption }}</figcaption>@endif</figure>
        @endif
    </section>
@endforeach
<!--/content-->
