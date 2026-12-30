@extends('mail.layouts.base')
@section('content')
@php
    $cart = \App\Models\Shop\Cart::find($payload['cart_id'] ?? 0);
    $url = $cart ? app(\App\Domain\Shop\CartService::class)->resumeUrl($cart) : null;
@endphp
<p>{{ __('mail.common.greeting', ['name' => $lead?->name]) }}</p>
<p>{{ __('Am verificat livrarea pentru amplasamentul tău și am confirmat costurile de transport și amplasare.') }}</p>
@if($url)
<p><a href="{{ $url }}" style="display:inline-block;background:#173F2D;color:#fff;padding:12px 18px;border-radius:6px;font-weight:bold;text-decoration:none">{{ __('Reia comanda') }}</a></p>
<p style="font-size:13px;color:#56615A">{{ __('Linkul te duce la coșul tău, cu defalcarea completă. Este valabil 30 de zile și nu te obligă la nimic.') }}</p>
@endif
<p>{{ __('mail.common.reference') }}: <strong>{{ $lead?->reference }}</strong></p>
@endsection
