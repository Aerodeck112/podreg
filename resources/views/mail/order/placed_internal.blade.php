@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p><strong>Comandă nouă {{ $order->number }}</strong> — {{ $order->product_snapshot['title'] }} × {{ $order->qty }}.</p>
<p>Client: {{ $order->customer['company_name'] ?? $order->customer['name'] }} · {{ $order->customer['phone'] ?? '' }} · {{ $order->customer['email'] ?? '' }}<br>
Amplasament: {{ $order->site['locality'] ?? '' }} {{ $order->site['postal_code'] ?? '' }}, {{ $order->site['country'] ?? '' }}</p>
<p>Total: <strong>{{ $order->total()->format('ro') }}</strong> · de virat acum ({{ $order->payment_choice === 'deposit' ? 'avans' : 'integral' }}): <strong>{{ $order->deposit()->format('ro') }}</strong><br>
Rezervare până la: {{ $order->reserved_until?->timezone($tz)->format('d.m.Y H:i') }}</p>
<p><strong>Comanda este în așteptarea plății — nu este venit.</strong> Încasarea se confirmă numai din extras, de către financiar.</p>
<p>Cerere CRM: {{ $lead?->reference }}</p>
@endif
@endsection
