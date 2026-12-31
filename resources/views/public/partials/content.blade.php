{{-- Conținutul unei entități, în ordinea originală (App\View\Content::sections). Textele importate nu se rescriu aici.
     Parametri: $sections; opțional $formMode ('contact' = formularul de contact în pagină, 'skip' = pagina are deja formularul, altfel link),
     $priceNote (bool: afișează șirul de preț când nu apare deja în text), $galleryTitle. --}}
@use('App\View\Content')
@use('App\Domain\Seo\Urls')
@php
    $formMode = $formMode ?? 'link';
    $galleryTitle = $galleryTitle ?? '';
    $formShown = false;
@endphp
<!--content-->
@foreach($sections as $sec)
    @php
        $fig = $sec['figure'];
        $hasText = $sec['heading'] || collect($sec['nodes'])->contains(fn ($n) => $n['t'] !== 'gallery');
    @endphp
    <section @class(['csec', 'csec--row' => $fig && $hasText, 'csec--figure-first' => $fig && $sec['figureFirst']])>
        @if($fig && $sec['figureFirst'])
            <figure @class(['csec__figure', 'csec__figure--small' => $fig->w && $fig->w < 700])><x-pic :img="$fig" :ratio="null" sizes="(min-width: 60rem) 45vw, 100vw" />@if($fig->caption)<figcaption class="small muted">{{ $fig->caption }}</figcaption>@endif</figure>
        @endif
        @if($hasText)
            <div class="csec__body">
                @if($sec['kicker'])<p class="csec__kicker">{{ $sec['kicker'] }}</p>@endif
                @if($sec['heading'])<{{ $sec['heading']['tag'] }} class="csec__title {{ $sec['heading']['tag'] === 'h2' ? 'h2' : 'h3' }}">{{ $sec['heading']['text'] }}</{{ $sec['heading']['tag'] }}>@endif
                @foreach($sec['nodes'] as $n)
                    @switch($n['t'])
                        @case('html')
                            <div class="prose">{!! $n['html'] !!}</div>
                            @break
                        @case('cta')
                            <p class="csec__cta"><a class="btn btn--ghost" href="{{ $n['url'] }}" @if($n['external']) rel="nofollow noopener" @endif
                                   @if(str_starts_with($n['url'], 'tel:')) data-track="phone_click" data-track-params='{"place":"content"}' @endif>{{ $n['label'] }}</a></p>
                            @if(isset($itemsByPath) && ($li = $itemsByPath[trim((string) parse_url($n['url'], PHP_URL_PATH), '/')] ?? null))<x-item-meta :item="$li" />@endif
                            @break
                        @case('price')
                            @if(($priceNote ?? true) && $n['raw'] !== '' && ! $n['approved'] && ! Content::mentions($sections, $n['raw']))
                                <p class="price-raw"><strong class="nums" data-price-raw>{{ $n['raw'] }}</strong>
                                    <span class="small muted">{{ __('preț afișat ca pe site; devizul calculat necesită confirmare') }}</span></p>
                            @endif
                            @break
                        @case('video')
                            <div class="video" data-video data-src="{{ $n['src'] }}" data-title="{{ $n['title'] ?: ($sec['heading']['text'] ?? $galleryTitle) }}">
                                <button type="button" data-video-play aria-label="{{ __('Pornește filmul') }}@if($n['title'] ?: $galleryTitle): {{ $n['title'] ?: $galleryTitle }}@endif">
                                    @if($n['poster'])<img src="{{ $n['poster'] }}" alt="" loading="lazy">@endif
                                    <span class="video__play">▶ {{ __('Pornește filmul') }}</span>
                                </button>
                                <noscript><a href="{{ $n['src'] }}">{{ __('Deschide filmul') }}</a></noscript>
                            </div>
                            @break
                        @case('script_embed')
                            {{-- Conținut extern (tur virtual): scriptul furnizorului pornește doar la click. --}}
                            <div class="video embed" data-script-embed data-src="{{ $n['src'] }}" data-attrs="{{ json_encode($n['attrs']) }}">
                                <button type="button" data-embed-play>
                                    <span class="video__play">▶ {{ __('Pornește turul virtual') }}</span>
                                    <span class="small embed__note">{{ __('Se încarcă de la :provider, un serviciu extern.', ['provider' => $n['provider']]) }}</span>
                                </button>
                                @if($n['link'])<noscript><a href="{{ $n['link'] }}" rel="nofollow noopener">{{ __('Deschide turul virtual') }}</a></noscript>@endif
                            </div>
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
