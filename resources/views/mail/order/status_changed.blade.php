@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>{{ __('mail.common.greeting', ['name' => $order->customer['name']]) }}</p>
<p>{{ __('Comanda') }} <strong>{{ $order->number }}</strong>: <strong>{{ __(\App\Models\Shop\Order::FULFILLMENT[$payload['status']] ?? $payload['status']) }}</strong>.</p>
<p><a href="{{ $order->accessUrl() }}" style="color:#2D6548;font-weight:bold">{{ __('Vezi comanda') }}</a></p>
@endif
@endsection
