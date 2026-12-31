{{-- Film sau tur virtual, pornit doar la click. $n = nod din App\View\Content; $title; $poster (?Img): fotografia de fundal când filmul nu are una. --}}
@php $img = ($n['t'] === 'video' ? $n['poster'] : null) ?: $poster?->src; @endphp
@if($n['t'] === 'video')
    @php $name = $n['title'] ?: $title; @endphp
    <div class="video" data-video data-src="{{ $n['src'] }}" data-title="{{ $name }}">
        <button type="button" data-video-play aria-label="{{ __('Pornește filmul') }}@if($name): {{ $name }}@endif">
            @if($img)<img src="{{ $img }}" alt="" loading="lazy">@endif
            <span class="video__play">▶ {{ __('Pornește filmul') }}</span>
        </button>
        <noscript><a href="{{ $n['src'] }}">{{ __('Deschide filmul') }}</a></noscript>
    </div>
@else
    {{-- Conținut extern (tur virtual): scriptul furnizorului pornește doar la click. --}}
    <div class="video embed" data-script-embed data-src="{{ $n['src'] }}" data-attrs="{{ json_encode($n['attrs']) }}">
        <button type="button" data-embed-play>
            @if($img)<img src="{{ $img }}" alt="" loading="lazy">@endif
            <span class="video__play">▶ {{ __('Pornește turul virtual') }}</span>
            <span class="small embed__note">{{ __('Se încarcă de la :provider, un serviciu extern.', ['provider' => $n['provider']]) }}</span>
        </button>
        @if($n['link'])<noscript><a href="{{ $n['link'] }}" rel="nofollow noopener">{{ __('Deschide turul virtual') }}</a></noscript>@endif
    </div>
@endif
