<x-filament-panels::page>
<style>
.ops-table{width:100%;border-collapse:collapse;font-size:.875rem;text-align:start}
.ops-table th,.ops-table td{padding:.5rem .5rem .5rem 0;border-bottom:1px solid rgba(128,128,128,.2);text-align:start;vertical-align:top}
.ops-scroll{overflow-x:auto}.ops-sm{font-size:.875rem;line-height:1.5}.ops-mt{margin-top:.6rem}.ops-mono{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:.8rem;word-break:break-all}
.ops-ok{color:#15803d;font-weight:600}.ops-bad{color:#b91c1c;font-weight:600}.ops-warn{color:#a16207;font-weight:600}
.ops-pre{overflow-x:auto;border-radius:.4rem;background:#111827;color:#fff;padding:.75rem;font-size:.75rem;white-space:pre-wrap;word-break:break-all}
.ops-run{border-bottom:1px solid rgba(128,128,128,.2);padding:.5rem 0;font-size:.875rem}.ops-run summary{cursor:pointer}.ops-run ol{margin:.5rem 0 0 1.5rem;list-style:decimal}
.ops-link{text-decoration:underline}.ops-dl div{margin:.2rem 0}.ops-dl dt,.ops-dl dd{display:inline}.ops-dl dt{font-weight:600}
</style>
    <x-filament::section>
        <x-slot name="heading">Versiune instalată: {{ $version }}</x-slot>
        <dl class="ops-dl ops-sm">
            <div><dt>Cheie de încredere (amprentă):</dt> <dd class="ops-mono">{{ $fingerprint ?? 'LIPSEȘTE — actualizările sunt blocate' }}</dd></div>
            <div><dt>Autentificare în doi pași:</dt> <dd>{{ $hasTwoFactor ? 'activă' : 'inactivă — activeaz-o din Profil pentru a putea actualiza' }}</dd></div>
        </dl>
        <p class="ops-sm ops-mt">
            Se acceptă doar pachete <strong>semnate de VITIM</strong>. Înainte de orice modificare se verifică semnătura, versiunea, fiecare fișier (SHA-256),
            căile, tipurile și dimensiunea. Fișierele <code>.env</code>, <code>storage/</code>, media și comenzile nu sunt atinse.
        </p>
        <p class="ops-sm ops-mt">Pachete mari: urcă-le prin File Manager în <code>{{ str_replace(base_path().'/', '', $inbox) }}/</code>.</p>
    </x-filament::section>

    @if ($lastGood)
        <x-filament::section>
            <x-slot name="heading">Ultima copie de siguranță dinaintea unei actualizări</x-slot>
            <p class="ops-sm">
                {{ $lastGood['from_version'] ?? '?' }} → {{ $lastGood['to_version'] ?? '?' }}, creată la {{ $lastGood['created_at'] ?? '' }} (UTC),
                în <code>storage/app/updates/last-good/</code>. Dacă panoul nu pornește după o actualizare, urmează <code>docs/RECUPERARE.md</code>.
            </p>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Jurnalul actualizărilor</x-slot>
        @forelse ($runs as $run)
            <details class="ops-run">
                <summary>
                    <strong>{{ $run->statusLabel() }}</strong>
                    — {{ $run->from_version }} → {{ $run->to_version ?? '?' }}
                    · {{ optional($run->started_at)->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i') }}
                    · {{ $run->user?->name ?? 'linie de comandă' }}
                    @if ($run->db_outcome === 'kept_recent_activity') · <span class="ops-bad">baza de date păstrată — verifică manual</span> @endif
                </summary>
                @if ($run->error)<p class="ops-bad ops-mt">{{ $run->error }}</p>@endif
                <ol>
                    @foreach ((array) $run->steps as $step)
                        <li>{{ $step['ok'] ? '✓' : '✗' }} <span class="ops-mono">{{ $step['step'] }}</span> — {{ $step['msg'] }}</li>
                    @endforeach
                </ol>
                <p class="ops-mono ops-mt">{{ $run->package_name }} · sha256 {{ $run->package_sha256 }}</p>
            </details>
        @empty
            <p class="ops-sm">Nicio actualizare până acum.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
