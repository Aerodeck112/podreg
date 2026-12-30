@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>{{ __('mail.common.greeting', ['name' => $order->customer['name']]) }}</p>
<p>{{ __('Rezervarea pentru comanda') }} <strong>{{ $order->number }}</strong> {{ __('a expirat: nu am confirmat nicio încasare în termenul de rezervare, iar produsul a fost eliberat.') }}</p>
<p>{{ __('Dacă ai făcut deja transferul, nu îl repeta. Sună-ne: verificăm extrasul și stocul și îți spunem ce urmează.') }}</p>
<p><a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548;font-weight:bold">{{ __('mail.common.call') }} {{ config('podreg.company.phone_display') }}</a></p>
@endif
@endsection
