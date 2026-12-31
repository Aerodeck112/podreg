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
@php $a = $order->amountsFor($payload); $m = fn (int $minor) => \App\Support\Money::of($minor, $a['currency'])->format('ro'); @endphp
<p>Total: <strong>{{ $m($a['total_minor']) }}</strong> · de virat acum ({{ $a['payment_choice'] === 'deposit' ? 'avans' : 'integral' }}): <strong>{{ $m($a['due_now_minor']) }}</strong><br>
Rezervare până la: {{ ! empty($a['reserved_until']) ? \Illuminate\Support\Carbon::parse($a['reserved_until'])->timezone($tz)->format('d.m.Y H:i') : '—' }}</p>
<p><strong>Comanda este în așteptarea plății — nu este venit.</strong> Încasarea se confirmă numai din extras, de către financiar.</p>
<p>Cerere CRM: {{ $lead?->reference }}</p>
@endif
@endsection
