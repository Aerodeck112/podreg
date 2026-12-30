@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>Rezervarea comenzii <strong>{{ $order->number }}</strong> a expirat fără încasare confirmată. Stocul a fost eliberat ({{ $order->qty }} buc.).</p>
<p>Client: {{ $order->customer['name'] }} · {{ $order->customer['phone'] ?? '' }}. Dacă apare ulterior o plată, sistemul deschide o excepție pentru verificarea stocului.</p>
@endif
@endsection
