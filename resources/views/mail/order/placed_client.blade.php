@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>{{ __('mail.common.greeting', ['name' => $order->customer['name']]) }}</p>
<p>{{ __('Am înregistrat comanda') }} <strong>{{ $order->number }}</strong>: {{ $order->product_snapshot['title'] }}@if($order->qty > 1) × {{ $order->qty }}@endif. {{ __('Total') }}: <strong>{{ \App\Support\Money::of($order->amountsFor($payload)['total_minor'], $order->amountsFor($payload)['currency'])->format($l) }}</strong> ({{ __('TVA inclus') }}).</p>
<p>{{ __('Plata se face prin transfer bancar, cu datele de mai jos:') }}</p>
@include('mail.order._instructions')
<p>{{ __('Produsul este rezervat pentru tine până la scadență. Rezervarea devine fermă după ce confirmăm încasarea în extrasul bancar.') }}</p>
<p><a href="{{ $order->accessUrl() }}" style="display:inline-block;background:#173F2D;color:#fff;padding:12px 18px;border-radius:6px;font-weight:bold;text-decoration:none">{{ __('Vezi comanda și încarcă dovada transferului') }}</a></p>
<p style="font-size:13px;color:#56615A">{{ __('Linkul este personal: oricine îl are poate vedea comanda. Nu îl transmite mai departe.') }}</p>
<p><a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548;font-weight:bold">{{ __('mail.common.call') }} {{ config('podreg.company.phone_display') }}</a></p>
@endif
@endsection
