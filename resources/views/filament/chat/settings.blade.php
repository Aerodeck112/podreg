@use('App\Filament\Pages\Chat\AssistantSettings')
<x-filament-panels::page>
    @include('filament.chat._styles')
    @php $u = $this->usage(); @endphp
    <div class="pai">
        @if(($this->data['provider'] ?? 'local') === 'anthropic' && ! $this->keyConfigured())
            <div class="pai-warn" role="status">Furnizorul extern este ales, dar cheia API lipsește din fișierul de mediu. Asistentul răspunde cu varianta locală până când cheia este adăugată.</div>
        @endif
        @if($u['breaker'])
            <div class="pai-warn" role="status">
                Furnizorul extern a dat erori repetate și este ocolit temporar; asistentul răspunde local.
                <x-filament::button size="xs" color="gray" wire:click="resetBreaker" style="margin-left:.5rem">Încearcă din nou acum</x-filament::button>
            </div>
        @endif
        <div class="pai-cards">
            <section class="pai-card"><h3>Azi</h3><div class="pai-kpi">{{ AssistantSettings::usd($u['today']['cost']) }}</div><div class="pai-mut">{{ $u['today']['requests'] }} răspunsuri · {{ $u['today']['failures'] }} erori de furnizor</div></section>
            <section class="pai-card"><h3>Luna aceasta</h3><div class="pai-kpi">{{ AssistantSettings::usd($u['month']['cost']) }}</div><div class="pai-mut">{{ $u['month']['requests'] }} răspunsuri · {{ number_format($u['month']['tokens_in'] + $u['month']['tokens_out'], 0, ',', '.') }} tokeni</div></section>
            <section class="pai-card"><h3>Furnizor activ</h3><div class="pai-kpi" style="font-size:1.15rem">{{ ($this->data['provider'] ?? 'local') === 'anthropic' && $this->keyConfigured() && ! $u['breaker'] ? 'Claude, cu rezervă locală' : 'Local' }}</div><div class="pai-mut">Costul este estimat din numărul de tokeni raportat de furnizor.</div></section>
        </div>
    </div>

    <form wire:submit="save" style="display:grid; gap:1.5rem;">
        {{ $this->form }}
        <div><x-filament::button type="submit" icon="heroicon-o-check">Salvează setările</x-filament::button></div>
    </form>

    <div class="pai">
        <section class="pai-card">
            <h3>Consum pe zile</h3>
            @if($u['rows'] === [])
                <p class="pai-mut">Încă nu există răspunsuri înregistrate.</p>
            @else
                <div class="pai-scroll"><table class="pai-table">
                    <thead><tr><th>Zi</th><th>Furnizor</th><th class="r">Răspunsuri</th><th class="r">Erori</th><th class="r">Tokeni intrare</th><th class="r">Tokeni ieșire</th><th class="r">Cost estimat</th></tr></thead>
                    <tbody>
                    @foreach($u['rows'] as $row)
                        <tr><td>{{ \Illuminate\Support\Str::of($row->day)->substr(0, 10) }}</td><td>{{ $row->provider === 'anthropic' ? 'Claude' : 'Local' }}</td><td class="r">{{ $row->requests }}</td><td class="r">{{ $row->failures }}</td>
                            <td class="r">{{ number_format($row->tokens_in, 0, ',', '.') }}</td><td class="r">{{ number_format($row->tokens_out, 0, ',', '.') }}</td><td class="r">{{ AssistantSettings::usd((int) $row->cost_micro) }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
