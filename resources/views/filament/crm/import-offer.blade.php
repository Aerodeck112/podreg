@php use App\Domain\Offers\Import\OfferImporter; @endphp
<x-filament-panels::page>
    @include('filament.crm._styles')
    <form wire:submit="readSource" style="display:grid; gap:1rem;">
        {{ $this->form }}
        <div><x-filament::button type="submit" icon="heroicon-o-magnifying-glass">Citește sursa</x-filament::button></div>
    </form>

    @if($headers)
    <div class="crm" style="display:grid;gap:1.25rem">
        <section class="crm-card">
            <h3>2. Maparea coloanelor <span class="crm-count">{{ count($rows) }} rânduri citite din „{{ $sourceName }}”</span></h3>
            <div class="crm-filters">
                @foreach(OfferImporter::FIELDS as $field => $label)
                    <label>{{ $label }}@if($field === 'description') *@endif
                        <select wire:model.live="mapping.{{ $field }}">
                            <option value="">— nu există —</option>
                            @foreach($headers as $i => $h)<option value="{{ $i }}">{{ $h !== '' ? $h : 'Coloana '.($i + 1) }}</option>@endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            @if($fromText)<p class="crm-amber" style="margin-top:.6rem">Liniile provin din text nestructurat: sunt <strong>propuneri „de validat”</strong>. Oferta rezultată nu poate fi trimisă până nu le confirmi.</p>@endif
        </section>

        @if($analysis)
        <section class="crm-card">
            <h3>3. Verificare
                <span>
                    <span class="crm-pill">Suma liniilor: {{ money($analysis['computed_total_minor'], $analysis['currency'], 'ro') }}</span>
                    @if($analysis['declared_total_minor'] !== null)<span class="crm-pill {{ $analysis['total_matches'] ? 'is-green' : 'is-red' }}">Total declarat: {{ money($analysis['declared_total_minor'], $analysis['currency'], 'ro') }} — {{ $analysis['total_matches'] ? 'corespunde' : 'NU corespunde' }}</span>@else<span class="crm-pill is-amber">total declarat necompletat — neverificat</span>@endif
                </span>
            </h3>
            @if($analysis['issues'])
                <div class="crm-warn" style="margin-bottom:.8rem"><strong>{{ count($analysis['issues']) }} diferențe / semnalări.</strong> Nu sunt corectate automat: le vezi aici și rămân atașate ofertei.
                    <ul style="margin:.3rem 0 0 1.1rem;list-style:disc">@foreach(array_slice($analysis['issues'], 0, 30) as $i)<li>@if($i['row'])Rândul {{ $i['row'] }}: @endif{{ $i['message'] }}</li>@endforeach</ul>
                    @if(count($analysis['issues']) > 30)<p>… și încă {{ count($analysis['issues']) - 30 }}.</p>@endif
                </div>
            @else<p class="crm-mut" style="margin-bottom:.6rem">Nicio diferență găsită la liniile importate.</p>@endif
            <div class="crm-scroll"><table class="crm-table">
                <thead><tr><th>Rând</th><th>Capitol</th><th>Cod</th><th>Descriere</th><th>UM</th><th class="r">Cantitate</th><th class="r">Preț unitar</th><th class="r">Valoare</th><th></th></tr></thead>
                <tbody>@foreach(array_slice($analysis['lines'], 0, 200) as $l)
                    <tr class="{{ $l['needs_validation'] ? 'is-chg' : '' }}"><td>{{ $l['row'] }}</td><td>{{ $l['chapter'] }}</td><td>{{ $l['code'] }}</td><td>{{ $l['description'] }}</td><td>{{ $l['unit'] }}</td>
                        <td class="r">{{ \App\Domain\Offers\OfferDocumentData::qtyDisplay($l['qty'], 'ro') }}</td><td class="r">{{ number_format($l['unit_price_minor'] / 100, 2, ',', '.') }}</td><td class="r">{{ number_format($l['line_total_minor'] / 100, 2, ',', '.') }}</td>
                        <td>@if($l['needs_validation'] || $fromText)<span class="crm-pill is-amber">de validat</span>@endif</td></tr>
                @endforeach</tbody>
            </table></div>
            @if(count($analysis['lines']) > 200)<p class="crm-mut">Sunt afișate primele 200 din {{ count($analysis['lines']) }} linii; se importă toate.</p>@endif
            @if($unparsed)
                <details style="margin-top:.8rem"><summary class="crm-link" style="cursor:pointer">{{ count($unparsed) }} rânduri cu cifre care nu au fost recunoscute (nu se importă)</summary>
                    <pre class="crm-pre crm-mut" style="margin-top:.4rem">{{ implode("\n", $unparsed) }}</pre></details>
            @endif
            <div style="margin-top:1rem"><x-filament::button wire:click="import" icon="heroicon-o-document-plus" :disabled="empty($analysis['lines'])">Creează oferta-ciornă ({{ count($analysis['lines']) }} linii)</x-filament::button></div>
        </section>
        @endif
    </div>
    @endif
</x-filament-panels::page>
