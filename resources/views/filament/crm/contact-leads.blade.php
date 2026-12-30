@php use App\Filament\Resources\Crm\Support\Crm; @endphp
@include('filament.crm._styles')
<div class="crm">
    @if($leads->isEmpty())<p class="crm-mut">Acest contact nu are cereri.</p>@else
    <ul class="crm-list">
        @foreach($leads as $l)
            <li><div><a class="crm-link" href="{{ $url($l) }}">{{ $l->reference }}</a> — {{ $l->item?->t('title', 'ro') ?? Crm::source($l->source) }}
                <div class="crm-mut">{{ Crm::statusLabel($l->status) }} · {{ Crm::dt($l->created_at, 'd.m.Y') }}</div></div></li>
        @endforeach
    </ul>@endif
</div>
