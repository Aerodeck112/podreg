{{--
  Cardul de campanie pentru homepage (opțional pentru agentul UI): @includeIf('shop.partials.home-card').
  Se afișează numai când campania este activă acum (setarea `tiny22.campaign_active`, menținută de magazin)
  și cardul de homepage e bifat în admin. Fără urgență artificială; prețul apare doar dacă e publicabil.
--}}
@php
    $t22home = null;
    try {
        $gate = app(\App\Domain\Shop\CampaignGate::class);
        if ($gate->isLive() && ($c = $gate->campaign()) && $c->show_home_card) {
            $t22home = $gate->card($c);
        }
    } catch (\Throwable $e) {
        report($e);
    }
@endphp
@if($t22home)
<section class="section section--cream" aria-labelledby="t22-home-title">
    <div class="wrap two-col" style="align-items:center">
        @if($t22home['image'])
        <div class="pic ratio-3x2"><img src="{{ $t22home['image'] }}" alt="{{ $t22home['image_alt'] ?? '' }}" @if($t22home['image_pos'] ?? null) style="object-position: {{ $t22home['image_pos'] }}" @endif loading="lazy" decoding="async" @if($t22home['image_w']) width="{{ $t22home['image_w'] }}" height="{{ $t22home['image_h'] }}" @endif></div>
        @endif
        <div class="stack">
            <p class="chip">{{ __('Produs finit') }}</p>
            <h2 class="h2" id="t22-home-title">{{ str_replace(' m²', "\u{00A0}m²", $t22home['title']) }}</h2>
            @if($t22home['benefit'])<p class="lead">{{ $t22home['benefit'] }}</p>@endif
            @if($t22home['price'])<p><strong class="nums">@if($t22home['price']['from']){{ __('de la') }} @endif{{ $t22home['price']['amount'] }}</strong> {{ $t22home['price']['vat'] }}. {{ $t22home['delivery_separate'] ? __('Transportul și descărcarea se calculează separat, în funcție de locație.') : __('Transportul și amplasarea se calculează separat, după adresa ta.') }}</p>@endif
            <p><a class="btn" href="{{ $t22home['url'] }}" data-track="campaign_click" data-track-params='{"campaign":"tiny22","surface":"home_card"}'>{{ $t22home['cta'] }}</a></p>
        </div>
    </div>
</section>
@endif
