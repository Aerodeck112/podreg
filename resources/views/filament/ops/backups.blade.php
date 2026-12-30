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
        <x-slot name="heading">Program</x-slot>
        <p class="ops-sm">
            Backup automat zilnic la {{ $scheduleAt }} (UTC), se păstrează ultimele {{ $keep }}.
            @if (is_array($lastOk)) Ultimul reușit: {{ $lastOk['at'] ?? '' }}. @else Încă nu a rulat niciun backup automat. @endif
        </p>
        @if (is_array($lastError))
            <p class="ops-sm ops-bad ops-mt">Ultima eroare ({{ $lastError['at'] ?? '' }}): {{ $lastError['message'] ?? '' }}</p>
        @endif
        <p class="ops-sm ops-mt">Păstrează periodic o copie și în afara serverului. Restaurarea efectivă se face cu asistență VITIM (<code>docs/RECUPERARE.md</code>).</p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Backupuri existente</x-slot>
        <div class="ops-scroll">
            <table class="ops-table">
                <thead>
                    <tr>
                        <th>Creat (UTC)</th><th>Motiv</th><th>Versiune</th>
                        <th>Bază de date</th><th>Fișiere</th><th>Descărcare</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($backups as $b)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($b['created_at'])->format('d.m.Y H:i') }}</td>
                        <td>{{ $b['reason'] ?? '' }}</td>
                        <td>{{ $b['app_version'] ?? '' }}</td>
                        <td>{{ $b['db']['rows'] ?? 0 }} rânduri · {{ number_format(($b['db']['bytes'] ?? 0) / 1024, 0, ',', '.') }} KB</td>
                        <td>@if ($b['storage']) {{ $b['storage']['files'] }} fișiere · {{ number_format($b['storage']['bytes'] / 1048576, 1, ',', '.') }} MB @else — @endif</td>
                        <td>
                            @if ($canDownload && $downloadUnlocked)
                                <a class="ops-link" href="{{ route('ops.backups.download', ['id' => $b['id'], 'file' => 'db.jsonl.gz']) }}">bază</a>
                                @if ($b['storage']) · <a class="ops-link" href="{{ route('ops.backups.download', ['id' => $b['id'], 'file' => 'storage.zip']) }}">fișiere</a> @endif
                            @elseif ($canDownload)
                                <span>confirmă parola („Deblochează descărcarea”)</span>
                            @else
                                <span>doar superadmin cu 2FA</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">Niciun backup încă.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
