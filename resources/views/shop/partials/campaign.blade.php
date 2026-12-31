{{--
  Suprafețele campaniei „Casa de 22 m²” — inclus de layoutul public prin @includeIf('shop.partials.campaign').
  Serverul decide (App\Domain\Shop\CampaignGate::surface): nu se randează la checkout, coș, pagina comenzii,
  pagina produsului sau în afara intervalului/limbii/paginilor setate în admin. Restul regulilor sunt în campaign.js.
--}}
@php
    try {
        $t22 = app(\App\Domain\Shop\CampaignGate::class)->surface(request());
    } catch (\Throwable $e) {
        report($e);
        $t22 = null;
    }
@endphp
@if($t22)
@php $t22cfg = ['ab' => $t22['ab'], 'show_popup' => $t22['show_popup'], 'show_mobile_cta' => $t22['show_mobile_cta'], 'sources' => $t22['sources'], 'device' => $t22['device'], 'track' => route('shop.track', [], false), 'csrf' => csrf_token()]; @endphp
<div class="t22" id="t22-campaign" data-cfg="{{ json_encode($t22cfg) }}">
    <link rel="stylesheet" href="{{ asset('shop-assets/shop.css') }}?v={{ @filemtime(public_path('shop-assets/shop.css')) }}">
    @if($t22['ab'])
    <aside class="t22-card" data-t22-card hidden aria-labelledby="t22-card-title">
        <div class="t22-card__in">
            <div>
                <p class="t22-card__title" id="t22-card-title">{{ $t22['title'] }}</p>
                @if($t22['benefit'])<p>{{ $t22['benefit'] }}</p>@endif
                @if($t22['price'])<p class="t22-dialog__price">@if($t22['price']['from']){{ __('de la') }} @endif{{ $t22['price']['amount'] }} <span>{{ $t22['price']['vat'] }}</span></p>@endif
            </div>
            <a class="t22-cta" href="{{ $t22['url'] }}" data-t22-cta="card">{{ $t22['cta'] }}</a>
        </div>
    </aside>
    @endif
    <div class="t22-backdrop" data-t22-backdrop hidden></div>
    <div class="t22-dialog {{ $t22['image'] ? 't22-dialog--has-media' : 't22-dialog--no-media' }}" data-t22-dialog hidden tabindex="-1" aria-labelledby="t22-title" @if($t22['benefit']) aria-describedby="t22-benefit" @endif>
        @if($t22['image'])
        <div class="t22-dialog__media"><img src="{{ $t22['image'] }}" alt="{{ $t22['image_alt'] ?? '' }}" @if($t22['image_pos'] ?? null) style="object-position: {{ $t22['image_pos'] }}" @endif loading="lazy" decoding="async" @if($t22['image_w']) width="{{ $t22['image_w'] }}" height="{{ $t22['image_h'] }}" @endif></div>
        @endif
        <div class="t22-dialog__body">
            <p class="t22-dialog__title" id="t22-title">{{ $t22['title'] }}</p>
            @if($t22['benefit'])<p class="t22-dialog__benefit" id="t22-benefit">{{ $t22['benefit'] }}</p>@endif
            @if($t22['price'])<p class="t22-dialog__price">@if($t22['price']['from']){{ __('de la') }} @endif{{ $t22['price']['amount'] }} <span>{{ $t22['price']['vat'] }}</span></p>@endif
            <div><a class="t22-cta" href="{{ $t22['url'] }}" data-t22-cta="popup">{{ $t22['cta'] }}</a></div>
        </div>
        <button type="button" class="t22-close" data-t22-close aria-label="{{ __('Închide') }}"><span aria-hidden="true">×</span></button>
    </div>
    <script src="{{ asset('shop-assets/campaign.js') }}?v={{ @filemtime(public_path('shop-assets/campaign.js')) }}" defer></script>
</div>
@endif
