@extends('mail.layouts.base')
@section('content')
<p><strong>Contul bancar pentru încasări a fost {{ ($payload['what'] ?? '') === 'deactivated' ? 'dezactivat' : 'modificat' }}.</strong></p>
<p>Cont: {{ $payload['reference'] ?? '' }} · IBAN {{ $payload['iban_masked'] ?? '' }}<br>Modificat de: {{ $payload['by'] ?? '—' }} · {{ $outbox->created_at?->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i') }}</p>
<p>Comenzile existente păstrează instrucțiunile de plată inițiale. Dacă nu recunoști această modificare, dezactivează contul din Administrare → Conturi bancare și anunță imediat administratorul.</p>
@endsection
