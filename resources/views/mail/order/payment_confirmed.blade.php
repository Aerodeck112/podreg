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
@php $a = $order->amountsFor($payload); $m = fn (int $minor) => \App\Support\Money::of($minor, $a['currency'])->format($l); @endphp
<p>{{ __('Am confirmat în extrasul bancar încasarea de') }} <strong>{{ isset($a['payment_minor']) ? $m($a['payment_minor']) : $payment?->money()->format($l) }}</strong> {{ __('pentru comanda') }} <strong>{{ $order->number }}</strong>.</p>
@if(($a['balance_mode'] ?? 'ledger') === 'contract')
<p>{{ __('Total') }}: {{ \App\Support\Money::of($a['total_price_minor'], $a['price_currency'])->format($l, true) }} ({{ __('TVA inclus') }}) · {{ __('Încasat confirmat') }}: <strong>{{ $m($a['paid_minor']) }}</strong> · {{ __('Restul de plată') }}: {{ __('Se achită conform contractului, după scăderea avansului.') }}</p>
@else
<p>{{ __('Total comandă') }}: {{ $m($a['total_minor']) }} · {{ __('Încasat confirmat') }}: <strong>{{ $m($a['paid_minor']) }}</strong> · {{ __('Sold') }}: <strong>{{ $m($a['balance_minor']) }}</strong></p>
@endif
@if(($a['fulfillment_status'] ?? $order->fulfillment_status) === 'confirmed')<p>{{ __('Comanda ta este confirmată. Te contactăm pentru pregătirea terenului și programarea transportului.') }}</p>@endif
<p><a href="{{ $order->accessUrl() }}" style="color:#2D6548;font-weight:bold">{{ __('Vezi comanda') }}</a></p>
@endif
@endsection
