@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>{{ __('mail.common.greeting', ['name' => $order->customer['name']]) }}</p>
<p>{{ __('Comanda') }} <strong>{{ $order->number }}</strong> {{ __('a fost anulată.') }} @if($order->paid_minor > 0){{ __('Suma încasată') }} ({{ $order->paid()->format($l) }}) {{ __('se tratează conform termenilor acceptați; te contactăm pentru detalii.') }}@else{{ __('Nu este necesară nicio plată.') }}@endif</p>
<p><a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548;font-weight:bold">{{ __('mail.common.call') }} {{ config('podreg.company.phone_display') }}</a></p>
@endif
@endsection
