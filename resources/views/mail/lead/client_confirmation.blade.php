@extends('mail.layouts.base')
@section('content')
@php
    $q = $lead?->quote;
    $snap = $q?->snapshot ?? [];
    $est = $lead?->estimate();
    $vat = ['excluded' => __('mail.common.vat_excluded'), 'included' => __('mail.common.vat_included')][$q->vat_mode ?? ''] ?? __('mail.common.vat_unknown');
@endphp
<p>{{ __('mail.common.greeting', ['name' => $lead->name]) }}</p>
<p>{{ __('Am înregistrat solicitarea ta') }}@if($lead->item) {{ __('pentru') }} <strong>{{ $lead->item->t('title') }}</strong>@elseif($lead->sqm) {{ __('pentru o construcție cu suprafața estimată de') }} <strong>{{ rtrim(rtrim(number_format((float) $lead->sqm, 2, ',', ''), '0'), ',') }} m²</strong>@endif. {{ __('Un consultant PODREG te va contacta pe canalul ales.') }}</p>

@if($est && $q && ! $q->requires_offer)
<div style="padding:18px 20px;background:#F4F0E7;border-radius:12px;margin:18px 0">
  <div style="font-size:12px;color:#68746B;text-transform:uppercase;letter-spacing:.6px">{{ __('mail.common.estimate') }}</div>
  <div style="font-size:28px;font-weight:bold;color:#173F2D">@if($snap['is_from'] ?? false){{ __('mail.common.from') }} @endif{{ $est->format(app()->getLocale()) }} <span style="font-size:14px;font-weight:normal">{{ $vat }}</span></div>
  @if(!empty($snap['delivery_terms']))<div style="font-size:13px;color:#68746B">{{ $snap['delivery_terms'] }}</div>@endif
</div>
<p><strong>{{ $q->kind === 'generic' ? __('mail.common.generic_scope') : __('mail.common.kit_scope') }}</strong></p>
<p>{{ __('mail.common.not_contract') }}</p>
@elseif($q && $q->requires_offer)
<p><strong>{{ __('mail.common.requires_offer') }}</strong></p>
@endif

@if(($lead->intent ?? null) === 'send_quote' && $q && ! $q->requires_offer)
<p>{{ __('offers.mail.quote_after_review') }}</p>
@endif

<p>{{ __('mail.common.reference') }}: <strong>{{ $lead->reference }}</strong></p>
<p><a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548;font-weight:bold">{{ __('mail.common.call') }} {{ config('podreg.company.phone_display') }}</a></p>
@endsection
