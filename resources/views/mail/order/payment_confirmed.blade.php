@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
@php $payment = \App\Models\Shop\Payment::find($payload['payment_id'] ?? 0); @endphp
<p>{{ __('mail.common.greeting', ['name' => $order->customer['name']]) }}</p>
<p>{{ __('Am confirmat în extrasul bancar încasarea de') }} <strong>{{ $payment?->money()->format($l) }}</strong> {{ __('pentru comanda') }} <strong>{{ $order->number }}</strong>.</p>
<p>{{ __('Total comandă') }}: {{ $order->total()->format($l) }} · {{ __('Încasat confirmat') }}: <strong>{{ $order->paid()->format($l) }}</strong> · {{ __('Sold') }}: <strong>{{ $order->balance()->format($l) }}</strong></p>
@if($order->fulfillment_status === 'confirmed')<p>{{ __('Comanda ta este confirmată. Te contactăm pentru pregătirea terenului și programarea transportului.') }}</p>@endif
<p><a href="{{ $order->accessUrl() }}" style="color:#2D6548;font-weight:bold">{{ __('Vezi comanda') }}</a></p>
@endif
@endsection
