@use('App\Domain\Chat\Knowledge\Indexer')
@use('App\Filament\Pages\Chat\AssistantSettings')
<x-filament-panels::page>
    @include('filament.chat._styles')
    @php
        $matrix = $this->matrix(); $locales = $this->locales(); $rows = $this->sources(); $ex = $this->exclusions(); $pending = $this->pending();
    @endphp
    <div class="pai">
        <p class="pai-mut" style="max-width:60rem">
            Asistentul răspunde numai din ce este publicat: modele, pagini și categorii publicate în limba respectivă și întrebările marcate „aprobat pentru asistent”.
            Prețurile nu sunt indexate — vin de fiecare dată din serviciul de preț. O pagină retrasă de la publicare dispare din index în aceeași clipă.
        </p>
        <div class="pai-cards">
            <section class="pai-card"><h3>Ultima indexare</h3><div class="pai-kpi" style="font-size:1.15rem">{{ $this->lastIndexed() ?? 'niciodată' }}</div><div class="pai-mut">Reconstrucție completă automată în fiecare noapte.</div></section>
            <section class="pai-card"><h3>În așteptare</h3><div class="pai-kpi">{{ $pending }}</div><div class="pai-mut">Pagini editate, preluate în cel mult un minut (cron).</div></section>
            <section class="pai-card"><h3>Excluderi active</h3><div class="pai-kpi">{{ count($ex['paths']) + count($ex['phrases']) }}</div><div class="pai-mut"><a href="{{ AssistantSettings::getUrl() }}">Modifică excluderile</a></div></section>
        </div>

        <section class="pai-card">
            <h3>Ce este indexat, pe limbă</h3>
            <div class="pai-scroll"><table class="pai-table">
                <thead><tr><th>Tip</th>@foreach($locales as $l)<th class="r">{{ strtoupper($l) }} — surse / fragmente</th>@endforeach</tr></thead>
                <tbody>
                @foreach(Indexer::TYPE_LABELS as $type => $label)
                    <tr><td>{{ $label }}</td>@foreach($locales as $l)<td class="r">{{ $matrix[$type][$l]['sources'] ?? 0 }} / {{ $matrix[$type][$l]['chunks'] ?? 0 }}</td>@endforeach</tr>
                @endforeach
                </tbody>
            </table></div>
        </section>

        <section class="pai-card">
            <h3>Surse</h3>
            <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.8rem">
                <label class="pai-mut">Limbă
                    <select wire:model.live="locale" style="display:block;border:1px solid var(--l);border-radius:.5rem;padding:.3rem .5rem;background:var(--card);color:inherit">
                        @foreach($locales as $l)<option value="{{ $l }}">{{ strtoupper($l) }}</option>@endforeach
                    </select></label>
                <label class="pai-mut">Tip
                    <select wire:model.live="type" style="display:block;border:1px solid var(--l);border-radius:.5rem;padding:.3rem .5rem;background:var(--card);color:inherit">
                        <option value="">Toate</option>
                        @foreach(Indexer::TYPE_LABELS as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach
                    </select></label>
                <label class="pai-mut">Caută în titlu
                    <input type="search" wire:model.live.debounce.400ms="search" style="display:block;border:1px solid var(--l);border-radius:.5rem;padding:.3rem .5rem;background:var(--card);color:inherit;min-width:14rem"></label>
            </div>
            @if($rows === [])
                <p class="pai-mut">Nicio sursă indexată pentru acest filtru. Dacă tocmai ai publicat conținut, apasă „Reindexează tot acum”.</p>
            @else
                <div class="pai-scroll"><table class="pai-table">
                    <thead><tr><th>Tip</th><th>Titlu</th><th>Pagina sursă</th><th class="r">Fragmente</th><th class="r">Indexat</th></tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        <tr>
                            <td><span class="pai-pill">{{ Indexer::TYPE_LABELS[$r->source_type] ?? $r->source_type }}</span></td>
                            <td>{{ $r->title }}</td>
                            <td>@if($r->url)<a href="{{ $r->url }}" target="_blank" rel="noopener">{{ $r->url }}</a>@else<span class="pai-mut">fără pagină proprie</span>@endif</td>
                            <td class="r">{{ $r->chunks }}</td>
                            <td class="r">{{ \Illuminate\Support\Carbon::parse($r->indexed_at)->timezone((string) config('podreg.display_timezone', 'Europe/Bucharest'))->format('d.m.Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                @if(count($rows) === 200)<p class="pai-mut" style="margin-top:.5rem">Sunt afișate primele 200. Restrânge cu filtrele.</p>@endif
            @endif
        </section>
    </div>
</x-filament-panels::page>
