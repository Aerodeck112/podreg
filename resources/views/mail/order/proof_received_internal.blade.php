@extends('mail.layouts.base')
@section('content')
@php
    $order = \App\Models\Shop\Order::with('installments')->find($payload['order_id'] ?? 0);
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
@endphp
@if($order)
<p>Clientul a încărcat o <strong>dovadă de transfer</strong> pentru comanda <strong>{{ $order->number }}</strong>.</p>
<p>De verificat în extras: {{ $order->dueNow()->minor > 0 ? $order->dueNow()->format('ro') : $order->balance()->format('ro') }}, referința <strong>{{ $order->payment_reference }}</strong>.</p>
<p><strong>Dovada nu confirmă încasarea.</strong> Suma încasată se modifică doar când financiarul înregistrează tranzacția din extras (Administrare → Comenzi).</p>
@endif
@endsection
