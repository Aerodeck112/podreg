@php use App\Filament\Resources\Shop\Support\Shop; @endphp
<x-filament-panels::page>
    @include('shop.filament._styles')
    <div class="shp">
    @if(! $sku)
        <x-filament::section><p>Produsul „tiny-house-22” nu există încă în baza de date. Rulează <span class="shp-mono">php artisan db:seed --class=Tiny22DraftSeeder</span> (creează o ciornă goală, fără nicio dată inventată).</p></x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">Unde suntem</x-slot>
            <dl class="shp-dl">
                <dt>Stare produs</dt>
                <dd>
                    @if($sku->status === 'active')<span class="shp-ok">Activ</span>
                    @elseif($sku->status === 'paused')<span class="shp-warn">Oprit temporar</span>
                    @else<span class="shp-muted">Ciornă</span>@endif
                    — produs separat de „Tiny House 23”; nu preia nicio dată de la acesta.
                </dd>
                <dt>Pagina publică</dt>
                <dd>
                    @if($mode === 'sales')<span class="shp-ok">Vânzare: se pot plasa comenzi cu transfer bancar.</span>
                    @elseif($mode === 'info')<span class="shp-warn">Prezentare și cereri (prețul apare dacă este aprobat și public), fără comandă online și fără date de plată. Comanda cu transfer se deschide singură când dispar blocajele de mai jos.</span>
                    @else<span class="shp-muted">Nu este publică.</span>@endif
                </dd>
                <dt>Checklist</dt><dd>{{ $done }} din {{ $items->count() }} puncte validate @if($items->where('is_required', false)->whereNull('validated_at')->count()) · {{ $items->where('is_required', false)->whereNull('validated_at')->count() }} nefurnizate (nu blochează, dar lipsesc de pe pagină)@endif</dd>
            </dl>
            @if($blockers)
                <p style="margin-top:.8rem"><strong>Ce blochează acum comanda cu transfer:</strong></p>
                <ul class="shp-list">@foreach($blockers as $msg)<li>{{ $msg }}</li>@endforeach</ul>
            @else
                <p class="shp-ok" style="margin-top:.8rem">Toate condițiile pentru comandă sunt îndeplinite.@if($sku->status !== 'active') Poți folosi „Activează vânzarea”.@endif</p>
            @endif
            <p class="shp-muted" style="margin-top:.6rem">Fără IBAN aprobat sau fără preț confirmat nu se acceptă transfer: pagina funcționează doar ca informare.</p>
        </x-filament::section>

        @foreach($groups as $group => $title)
        <x-filament::section style="margin-top:1rem">
            <x-slot name="heading">{{ $title }}</x-slot>
            <div class="shp-scroll">
            <table class="shp-table">
                <thead><tr><th style="width:26%">Punct</th><th>Ce s-a completat / unde este documentul</th><th style="width:22%">Stare</th></tr></thead>
                <tbody>
                @foreach($items->where('group', $group) as $item)
                    @php [$g, $label, $hint] = $labels[$item->key] ?? [$group, $item->key, '']; @endphp
                    <tr wire:key="chk-{{ $item->id }}">
                        <td><strong>{{ $label }}</strong><br><span class="shp-muted">{{ $hint }}</span></td>
                        <td>
                            @if($canManage)
                                <label class="sr-only" for="note-{{ $item->id }}">Notă pentru „{{ $label }}”</label>
                                <textarea id="note-{{ $item->id }}" wire:model="notes.{{ $item->id }}" rows="2" style="width:100%;border:1px solid rgba(128,128,128,.4);border-radius:.4rem;padding:.4rem;background:transparent" placeholder="Valoarea confirmată și documentul-sursă"></textarea>
                                <div class="shp-row-actions" style="margin-top:.3rem">
                                    <button type="button" class="shp-btn" wire:click="saveNote({{ $item->id }})">Salvează ca „completat”</button>
                                    @if($item->completed_at && ! $item->validated_at)<button type="button" class="shp-btn shp-btn--go" wire:click="validateItem({{ $item->id }})">Validează</button>@endif
                                    @if($item->validated_at)<button type="button" class="shp-btn" wire:click="invalidateItem({{ $item->id }})" wire:confirm="Retragi validarea? Dacă produsul este activ, vânzarea se oprește.">Retrage validarea</button>@endif
                                </div>
                            @else
                                {{ $item->value_note ?: '—' }}
                            @endif
                        </td>
                        <td>
                            @if($item->validated_at)<span class="shp-ok">Validat</span><br><span class="shp-muted">{{ $item->validatedBy?->name }} · {{ Shop::dt($item->validated_at) }}</span>
                            @elseif($item->completed_at)<span class="shp-warn">Completat, de validat</span><br><span class="shp-muted">{{ $item->completedBy?->name }} · {{ Shop::dt($item->completed_at) }}</span>
                            @elseif(! $item->is_required)<span class="shp-muted">Nefurnizat — nu blochează</span><br><span class="shp-muted">Secțiunea nu apare pe pagină până la completare.</span>
                            @else<span class="shp-bad">Lipsește</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </x-filament::section>
        @endforeach
        <p class="shp-muted" style="margin-top:1rem">Modificarea unei note retrage validarea punctului. Lista completă și explicațiile sunt în <span class="shp-mono">docs/CHECKLIST-TINY22.md</span>.</p>
    @endif
    </div>
</x-filament-panels::page>
