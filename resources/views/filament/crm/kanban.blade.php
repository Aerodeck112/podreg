@php
    use App\Filament\Resources\Crm\Support\Crm;
    use App\Filament\Resources\Crm\Leads\LeadResource;
    use App\Domain\Crm\LeadPipeline;
    use App\Enums\LeadStatus;
    $pillFor = ['priority' => 'is-red', 'explore' => 'is-blue'];
@endphp
<x-filament-panels::page>
    @include('filament.crm._styles')
    <div class="crm" x-data="{ dragging: null, over: null }">
        <div class="crm-filters" style="margin-bottom:1rem">
            <label>Caută <input type="search" wire:model.live.debounce.400ms="search" placeholder="nume, referință, telefon"></label>
            <label>Responsabil
                <select wire:model.live="assignee">
                    <option value="">Toți</option><option value="none">Fără responsabil</option>
                    @foreach($staff as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            <label>Prioritate
                <select wire:model.live="priority">
                    <option value="">Toate</option>
                    @foreach(LeadPipeline::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </label>
            <span class="crm-mut">@if($canEdit)Trage un card în altă coloană sau folosește selectorul de pe card. Fiecare mutare se înregistrează în cronologie.@else Doar vizualizare.@endif</span>
        </div>

        <div class="crm-board" role="list" aria-label="Pipeline cereri">
            @foreach($columns as $key => $col)
                <section class="crm-colk" role="listitem" aria-label="{{ $col['status']->label() }}"
                    :class="over === '{{ $key }}' ? 'is-over' : ''"
                    @if($canEdit)
                        x-on:dragover.prevent="over = '{{ $key }}'" x-on:dragleave="over = (over === '{{ $key }}' ? null : over)"
                        x-on:drop.prevent="over = null; if (dragging) { $wire.moveLead(dragging, '{{ $key }}'); dragging = null }"
                    @endif>
                    <h3><span>{{ $col['status']->label() }}</span><span class="crm-count">{{ $col['count'] }}</span></h3>
                    @forelse($col['leads'] as $lead)
                        @php $p = $lead->effectivePriority(); @endphp
                        <article class="crm-kcard" wire:key="k-{{ $lead->id }}" @if($canEdit) draggable="true" x-on:dragstart="dragging = {{ $lead->id }}" x-on:dragend="dragging = null; over = null" @endif>
                            <a class="crm-link" href="{{ LeadResource::getUrl('view', ['record' => $lead]) }}">{{ $lead->name }}</a>
                            <span class="crm-mut">{{ $lead->reference }} · {{ $lead->item?->t('title', 'ro') ?? Crm::source($lead->source) }}</span>
                            <span>
                                <span class="crm-pill {{ $pillFor[$p] ?? '' }}">{{ Crm::priority($p) }}</span>
                                @if($lead->estimate())<span class="crm-pill">{{ $lead->estimate()->format('ro') }}</span>@endif
                            </span>
                            <span class="crm-mut {{ $lead->assigned_to ? '' : 'crm-red' }}">{{ $lead->assignee?->name ?? '⚠ fără responsabil' }}@if($lead->next_action_at) · <span class="{{ $lead->next_action_at->isPast() ? 'crm-red' : '' }}">{{ Crm::dt($lead->next_action_at, 'd.m H:i') }}</span>@endif</span>
                            @if($key === 'lost' && $lead->lost_reason)<span class="crm-mut">Motiv: {{ $lead->lost_reason }}</span>@endif
                            @if($canEdit)
                                <select aria-label="Mută {{ $lead->reference }} în alt status" x-on:change="$wire.moveLead({{ $lead->id }}, $event.target.value); $event.target.value = '{{ $key }}'">
                                    @foreach(LeadStatus::cases() as $s)<option value="{{ $s->value }}" @selected($s->value === $key)>{{ $s->value === $key ? '↔ '.$s->label() : 'Mută în: '.$s->label() }}</option>@endforeach
                                </select>
                            @endif
                        </article>
                    @empty
                        <p class="crm-mut">Nicio cerere.</p>
                    @endforelse
                    @if($col['count'] > $col['leads']->count())<p class="crm-mut">+ încă {{ $col['count'] - $col['leads']->count() }} — vezi <a class="crm-link" href="{{ LeadResource::getUrl() }}">lista</a>.</p>@endif
                </section>
            @endforeach
        </div>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
