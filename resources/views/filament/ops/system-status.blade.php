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
        <x-slot name="heading">
            PODREG {{ $version }} · mediu „{{ $environment }}” ·
            @if (! $ok) <span class="ops-bad">probleme critice</span>
            @elseif ($warnings) <span class="ops-warn">{{ $warnings }} avertismente</span>
            @else <span class="ops-ok">totul în regulă</span> @endif
        </x-slot>
        <div class="ops-scroll">
            <table class="ops-table">
                <tbody>
                @foreach ($checks as $c)
                    <tr>
                        <td class="{{ $c['ok'] ? 'ops-ok' : ($c['critical'] ? 'ops-bad' : 'ops-warn') }}" style="width:7rem">
                            {{ $c['ok'] ? 'OK' : ($c['critical'] ? 'EROARE' : 'Atenție') }}
                        </td>
                        <td>{{ $c['label'] }}</td>
                        <td>{{ $c['detail'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Cron (cPanel → Cron Jobs, o dată pe minut)</x-slot>
        <pre class="ops-pre">{{ $cronLine }}</pre>
        <p class="ops-sm ops-mt">
            Fără cron nu pleacă e-mailurile, nu expiră rezervările și nu se fac backupuri.
            Alternativă când găzduirea limitează cron-ul: „web-cron” cu token secret — {{ $webCron ? 'ACTIV' : 'dezactivat' }} (vezi <code>docs/INSTALARE-CPANEL.md</code>).
        </p>
    </x-filament::section>
</x-filament-panels::page>
