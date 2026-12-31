{{-- Card comparabil: tipul construcției ȘI stadiul livrării apar separat. O fotografie de portofoliu nu înseamnă stoc. --}}
@props(['item', 'heading' => 'h3', 'lead' => null])
@use('App\View\Img')
@use('App\View\ItemPresenter')
@use('App\Domain\Seo\Urls')
@php
    $price = ItemPresenter::price($item);
    $area = ItemPresenter::headlineArea($item);
    $url = Urls::url($item);
    $country = ItemPresenter::country($item->project_country);
@endphp
<article class="card">
    <x-pic :img="Img::cover($item)" ratio="3x2" />
    <div class="card__body">
        <{{ $heading }} class="card__title"><a href="{{ $url }}">{{ $item->t('title') }}</a></{{ $heading }}>
        <div class="chips">
            @if($item->construction_type)<span class="chip"><span class="sr-only">{{ __('Tip construcție') }}: </span>{{ __($item->construction_type->label()) }}</span>@endif
            @if(ItemPresenter::stageConfirmed($item))<span class="chip chip--stage"><span class="sr-only">{{ __('Stadiu livrare') }}: </span>{{ __($item->delivery_stage->label()) }}</span>@endif
        </div>
        @if($lead)<p class="card__lead">{{ $lead }}</p>@endif
        <dl class="card__facts">
            @if($area)<dt>{{ __('Suprafață') }}</dt><dd>{{ $area['value'] }} {{ $area['suffix'] }}</dd>@endif
            @if($item->levels)<dt>{{ __('Niveluri') }}</dt><dd>{{ $item->levels }}</dd>@endif
            @if($country)<dt>{{ __('Lucrare în') }}</dt><dd>{{ $country }}@if($item->project_year), {{ $item->project_year }}@endif</dd>@endif
        </dl>
        <p class="card__price">
            @if($price['state'] === 'public')
                @if($price['from'])<span class="small">{{ __('de la') }}</span>@endif
                <strong class="nums">{{ $price['amount'] }}</strong>
                <span class="small muted">{{ $price['vat'] }}@if($price['terms']), {{ $price['terms'] }}@endif</span>
            @elseif($price['state'] === 'email')
                <strong>{{ __('Deviz pe e-mail') }}</strong>
            @elseif($price['state'] === 'raw')
                <strong class="nums" data-price-raw>{{ $price['amount'] }}</strong>
                <span class="small muted">{{ __('preț afișat ca pe site') }}</span>
            @else
                <strong>{{ __('Preț prin ofertă') }}</strong>
            @endif
        </p>
    </div>
    <div class="card__tools">
        <button type="button" class="tool-btn" data-fav data-id="{{ $item->id }}" data-title="{{ $item->t('title') }}" data-url="{{ $url }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z" stroke-linejoin="round"/></svg>
            {{ __('Salvează') }}<span class="sr-only">: {{ $item->t('title') }}</span>
        </button>
        <button type="button" class="tool-btn" data-compare data-id="{{ $item->id }}" data-title="{{ $item->t('title') }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 4v16M16 4v16M4 8h8M12 16h8" stroke-linecap="round"/></svg>
            {{ __('Compară') }}<span class="sr-only">: {{ $item->t('title') }}</span>
        </button>
    </div>
</article>
