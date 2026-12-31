@use('App\Filament\Pages\Cms\GoogleSeo')
<x-filament-panels::page>
<style>
.gs-grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr))}
.gs-kpi{font-size:1.6rem;font-weight:700;line-height:1.2}.gs-sm{font-size:.875rem;line-height:1.5}.gs-mut{opacity:.72}
.gs-scroll{overflow-x:auto}.gs-table{width:100%;border-collapse:collapse;font-size:.875rem}
.gs-table th,.gs-table td{padding:.5rem .75rem .5rem 0;border-bottom:1px solid rgba(128,128,128,.2);text-align:start;vertical-align:top}
.gs-table .r{text-align:end;white-space:nowrap;font-variant-numeric:tabular-nums}.gs-break{overflow-wrap:anywhere}
.gs-ok{color:#15803d;font-weight:600}.gs-warn{color:#a16207;font-weight:600}.gs-off{opacity:.72;font-weight:600}
.dark .gs-ok{color:#4ade80}.dark .gs-warn{color:#facc15}
.gs-row{display:flex;flex-wrap:wrap;gap:.75rem;align-items:center}.gs-link{text-decoration:underline}.gs-steps{list-style:decimal;margin:.5rem 0 0 1.25rem;display:grid;gap:.4rem}
.gs-h{font-weight:600;margin:1.25rem 0 .25rem}
.gs-status>div{display:grid;grid-template-columns:5rem 12rem 1fr;gap:.25rem .75rem;padding:.55rem 0;border-bottom:1px solid rgba(128,128,128,.2);font-size:.875rem}
@media (max-width:40rem){.gs-status>div{grid-template-columns:5rem 1fr}.gs-status>div>:last-child{grid-column:1/-1;opacity:.8}.gs-table{min-width:30rem}}
</style>
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $pct = fn ($v) => number_format($v * 100, 1, ',', '.').'%';
    $pos = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.');
    $d = fn ($v) => \Illuminate\Support\Carbon::parse($v)->format('d.m.Y');
    $short = fn ($u) => str_starts_with($u, 'http') ? (parse_url($u, PHP_URL_PATH) ?: '/') : $u;
@endphp

    <x-filament::section>
        <x-slot name="heading">Ce este pornit</x-slot>
        <div class="gs-status">
            @foreach($status as $s)
                <div><span class="gs-{{ $s['state'] }}">{{ ['ok' => 'Activ', 'warn' => 'Atenție', 'off' => 'Oprit'][$s['state']] }}</span><span>{{ $s['label'] }}</span><span class="gs-break">{{ $s['detail'] }}</span></div>
            @endforeach
        </div>
    </x-filament::section>

    <form wire:submit="save" style="display:grid; gap:1.5rem;">
        {{ $this->form }}
        <div><x-filament::button type="submit" icon="heroicon-o-check">Salvează</x-filament::button></div>
    </form>

    <x-filament::section>
        <x-slot name="heading">Căutări Google</x-slot>
        <div class="gs-row">{{ $this->connectAction }} {{ $this->refreshAction }} {{ $this->disconnectAction }}</div>
        @if($email)<p class="gs-sm" style="margin-top:.75rem">Contul conectat: <strong class="gs-break">{{ $email }}</strong>. Trebuie să fie utilizator al proprietății în Search Console; permisiunea „Restricționat” ajunge.</p>@endif
        @if($error)<p class="gs-sm gs-warn" role="status" style="margin-top:.75rem">{{ $error['message'] }} ({{ \Illuminate\Support\Carbon::parse($error['at'])->timezone('Europe/Bucharest')->format('d.m.Y H:i') }})</p>@endif

        @if($report)
            @php $t = $report['total']; $p = $report['previous']; @endphp
            <p class="gs-sm gs-mut" style="margin-top:1rem">{{ $d($report['from']) }} – {{ $d($report['to']) }}, comparat cu cele 28 de zile dinainte. Google publică datele cu 2–3 zile întârziere.</p>
            <div class="gs-grid" style="margin-top:.75rem">
                <div><div class="gs-sm">Clicuri</div><div class="gs-kpi">{{ $n($t['clicks']) }}</div><div class="gs-sm gs-mut">înainte: {{ $n($p['clicks']) }}</div></div>
                <div><div class="gs-sm">Afișări</div><div class="gs-kpi">{{ $n($t['impressions']) }}</div><div class="gs-sm gs-mut">înainte: {{ $n($p['impressions']) }}</div></div>
                <div><div class="gs-sm">Rata de clic</div><div class="gs-kpi">{{ $pct($t['ctr']) }}</div><div class="gs-sm gs-mut">înainte: {{ $pct($p['ctr']) }}</div></div>
                <div><div class="gs-sm">Poziția medie</div><div class="gs-kpi">{{ $pos($t['position']) }}</div><div class="gs-sm gs-mut">înainte: {{ $pos($p['position']) }} (mai mic e mai bine)</div></div>
                <div><div class="gs-sm">Afișări în răspunsuri AI Google</div><div class="gs-kpi">{{ $report['ai'] ? $n($report['ai']['impressions']) : '—' }}</div><div class="gs-sm gs-mut">{{ $report['ai'] ? $n($report['ai']['clicks']).' clicuri' : 'Google nu a oferit aceste date' }}</div></div>
            </div>
            @foreach(['queries' => ['Ce caută oamenii', 'Căutare'], 'pages' => ['Paginile găsite', 'Pagină'], 'ai_pages' => ['Paginile citate în răspunsuri AI', 'Pagină']] as $key => [$heading, $col])
                @if($report[$key])
                    <h3 class="gs-h">{{ $heading }}</h3>
                    <div class="gs-scroll"><table class="gs-table">
                        <thead><tr><th>{{ $col }}</th><th class="r">Clicuri</th><th class="r">Afișări</th><th class="r">Rata de clic</th>@if($key !== 'ai_pages')<th class="r">Poziție</th>@endif</tr></thead>
                        <tbody>@foreach($report[$key] as $r)<tr><td class="gs-break">{{ $short($r['key']) }}</td><td class="r">{{ $n($r['clicks']) }}</td><td class="r">{{ $n($r['impressions']) }}</td><td class="r">{{ $pct($r['ctr']) }}</td>@if($key !== 'ai_pages')<td class="r">{{ $pos($r['position']) }}</td>@endif</tr>@endforeach</tbody>
                    </table></div>
                @endif
            @endforeach
            @if(! $report['queries'] && ! $report['pages'])<p class="gs-sm" style="margin-top:.75rem">Google nu are încă date pentru această perioadă.</p>@endif
        @elseif(! $email)
            <ol class="gs-steps gs-sm">
                <li>În Google Cloud Console creează un proiect și pornește „Google Search Console API”.</li>
                <li>La „Conturi de serviciu” creează un cont, apoi o cheie de tip JSON. Fișierul se descarcă pe calculator.</li>
                <li>Apasă „Conectează Google” și lipește conținutul fișierului.</li>
                <li>În Search Console, la „Setări → Utilizatori și permisiuni”, adaugă adresa contului de serviciu ca utilizator restricționat.</li>
                <li>Completează proprietatea în câmpul de mai sus, salvează și apasă „Actualizează acum”.</li>
            </ol>
        @else
            <p class="gs-sm" style="margin-top:.75rem">Încă nu există un raport. Completează și salvează proprietatea, apoi apasă „Actualizează acum”.</p>
        @endif
        <p class="gs-sm" style="margin-top:1rem">Harta site-ului se trimite o singură dată, din Search Console → „Sitemap-uri”: <span class="gs-break">{{ $base }}/sitemap.xml</span></p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Pagini de îmbunătățit: {{ count($audit['rows']) }} din {{ $audit['checked'] }}</x-slot>
        <x-slot name="description">Titlul și descrierea, așa cum ajung la Google. Se schimbă din fișa paginii, secțiunea „SEO”.</x-slot>
        @if($audit['rows'])
            <div class="gs-scroll"><table class="gs-table">
                <thead><tr><th>Pagină</th><th>Tip</th><th>Limbă</th><th>Ce este de făcut</th></tr></thead>
                <tbody>@foreach($audit['rows'] as $r)
                    <tr><td><a class="gs-link" href="{{ GoogleSeo::editUrl($r['model']) }}">{{ $r['label'] }}</a></td><td>{{ $r['type'] }}</td><td>{{ strtoupper($r['locale']) }}</td><td>@foreach($r['issues'] as $i)<div>{{ $i }}</div>@endforeach</td></tr>
                @endforeach</tbody>
            </table></div>
        @else
            <p class="gs-sm gs-ok">Toate paginile publicate au titluri și descrieri bune.</p>
        @endif
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-panels::page>
