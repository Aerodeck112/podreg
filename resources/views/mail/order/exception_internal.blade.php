@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p><strong>Plată înregistrată după expirarea/anularea rezervării</strong> — comanda <strong>{{ $order->number }}</strong>.</p>
<p>Încasat confirmat: {{ $order->paid()->format('ro') }}. Comanda NU a fost confirmată automat. Verifică stocul și rezolvă excepția din Administrare → Excepții de plată (realocare stoc sau restituire).</p>
@endif
@endsection
