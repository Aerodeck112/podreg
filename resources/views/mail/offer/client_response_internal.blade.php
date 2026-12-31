@extends('mail.layouts.base')
@section('content')
{{-- Notificare internă: clientul a răspuns din pagina privată a ofertei. Datele vin din payload (starea de la momentul răspunsului). --}}
<p><strong>{{ ($payload['response'] ?? '') === 'interested' ? 'Clientul este interesat' : 'Clientul cere modificări' }}</strong>
 — oferta {{ $payload['offer_number'] ?? '' }} v{{ $payload['version_no'] ?? '' }}@if($lead), cererea {{ $lead->reference }}@endif.</p>
@if($lead)<p>Client: {{ $lead->name }}@if($lead->phone) · {{ $lead->phone }}@endif @if($lead->email) · {{ $lead->email }}@endif</p>@endif
@if(! empty($payload['note']))<p>Mesajul clientului:</p><p style="white-space:pre-line;border-left:3px solid #DCE5DD;padding-left:10px">{{ $payload['note'] }}</p>@endif
<p>Răspunsul vine din linkul privat și <strong>nu reprezintă acceptarea ofertei sau semnarea contractului</strong>. În CRM s-a creat o sarcină cu termen mâine.</p>
@endsection
