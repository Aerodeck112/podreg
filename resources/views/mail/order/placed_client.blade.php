@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>{{ __('mail.common.greeting', ['name' => $order->customer['name']]) }}</p>
<p>{{ __('Am înregistrat comanda') }} <strong>{{ $order->number }}</strong>: {{ $order->product_snapshot['title'] }}@if($order->qty > 1) × {{ $order->qty }}@endif. @php $a = $order->amountsFor($payload); $byContract = ($a['balance_mode'] ?? 'ledger') === 'contract'; $openEnded = ($a['fulfillment_status'] ?? null) === 'reserved' && empty($a['reserved_until']); @endphp
@if($byContract){{ __('Total') }}: <strong>{{ \App\Support\Money::of($a['total_price_minor'], $a['price_currency'])->format($l, true) }}</strong> ({{ __('TVA inclus') }})@if(isset($a['net_price_minor'], $a['vat_price_minor'])) — {{ __('fără TVA') }} {{ \App\Support\Money::of($a['net_price_minor'], $a['price_currency'])->format($l, true) }}, {{ __('TVA') }} {{ \App\Support\Money::of($a['vat_price_minor'], $a['price_currency'])->format($l, true) }}@endif. {{ __('Avans') }}: <strong>{{ \App\Support\Money::of($a['deposit_minor'], $a['currency'])->format($l, true) }}</strong>.
@else{{ __('Total') }}: <strong>{{ \App\Support\Money::of($a['total_minor'], $a['currency'])->format($l) }}</strong> ({{ __('TVA inclus') }}).@endif</p>
<p>{{ __('Plata se face prin transfer bancar, cu datele de mai jos:') }}</p>
@include('mail.order._instructions')
@if($openEnded)
<p>{{ __('Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar după ce te contactăm.') }} {{ __('Rezervarea devine fermă după ce confirmăm încasarea în extrasul bancar.') }}</p>
@else
<p>{{ __('Produsul este rezervat pentru tine până la scadență. Rezervarea devine fermă după ce confirmăm încasarea în extrasul bancar.') }}</p>
@endif
<p><a href="{{ $order->accessUrl() }}" style="display:inline-block;background:#173F2D;color:#fff;padding:12px 18px;border-radius:6px;font-weight:bold;text-decoration:none">{{ __('Vezi comanda și încarcă dovada transferului') }}</a></p>
<p style="font-size:13px;color:#56615A">{{ __('Linkul este personal: oricine îl are poate vedea comanda. Nu îl transmite mai departe.') }}</p>
<p><a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548;font-weight:bold">{{ __('mail.common.call') }} {{ config('podreg.company.phone_display') }}</a></p>
@endif
@endsection
