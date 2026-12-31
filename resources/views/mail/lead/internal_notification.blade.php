@extends('mail.layouts.base')
@section('content')
<p><strong>Cerere nouă {{ $lead->reference }}</strong> · sursă: {{ $lead->source }} · prioritate: {{ $lead->effectivePriority() }} (scor {{ $lead->score ?? '–' }})</p>
<table style="width:100%;border-collapse:collapse;font-size:14px">
@foreach([
  'Nume' => $lead->name, 'Telefon' => $lead->phone, 'E-mail' => $lead->email, 'Canal preferat' => $lead->preferred_channel,
  'Localitate' => trim(($lead->location ?? '').' '.($lead->country ?? '')), 'Model' => $lead->item?->t('title', 'ro'),
  'Suprafață' => $lead->sqm ? $lead->sqm.' m²' : null, 'Stadiu' => ($lead->project_stage instanceof \App\Enums\ProjectStage ? $lead->project_stage : \App\Enums\ProjectStage::tryFrom((string) $lead->project_stage))?->label() ?? $lead->project_stage,
  'Estimare' => $lead->estimate()?->format('ro'), 'Limbă' => $lead->locale, 'Pagină' => $lead->page_url,
] as $k => $v)
  @if($v)<tr><td style="padding:5px 8px;border-bottom:1px solid #DCE5DD;color:#68746B;width:35%">{{ $k }}</td><td style="padding:5px 8px;border-bottom:1px solid #DCE5DD">{{ $v }}</td></tr>@endif
@endforeach
</table>
@if($lead->message)<p style="white-space:pre-line;background:#F4F0E7;padding:12px;border-radius:8px">{{ $lead->message }}</p>@endif
<p><a href="{{ url('/admin') }}" style="color:#2D6548;font-weight:bold">Deschide în CRM</a></p>
@endsection
