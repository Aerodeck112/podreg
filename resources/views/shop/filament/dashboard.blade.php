@php
    use App\Filament\Resources\Shop\Support\Shop;
    use App\Filament\Resources\Shop\Orders\OrderResource;
    $sums = fn (array $byCurrency) => $byCurrency ? collect($byCurrency)->map(fn ($v, $c) => Shop::money($v, $c))->implode(' + ') : '0';
@endphp
<x-filament-panels::page>
    @include('shop.filament._styles')
    <div class="shp">
        @if($summary['exceptions_open'])
            <div class="shp-alert" role="alert"><strong>{{ $summary['exceptions_open'] }} excepții de plată deschise.</strong> Bani sosiți după expirare, sume peste total sau anulări cu încasări — vezi „Excepții de plată”.</div>
        @endif

        <div class="shp-grid shp-grid--4">
            <x-filament::section><p class="shp-kpi-label">Vânzări confirmate (comenzi)</p><p class="shp-kpi">{{ $summary['sales_confirmed'] }}</p><p class="shp-muted">O comandă se numără o singură dată, indiferent de tranșe.</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Încasări confirmate din extras</p><p class="shp-kpi">{{ $sums($summary['revenue_confirmed_minor']) }}</p><p class="shp-muted">Singura cifră care este venit.</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Comenzi în așteptare</p><p class="shp-kpi">{{ $summary['orders_pending'] }}</p><p class="shp-muted">Valoare: {{ $sums($summary['pending_value_minor']) }} — NU este venit.</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Plăți de verificat în extras</p><p class="shp-kpi">{{ $summary['orders_in_verification'] }}</p><p class="shp-muted">Dovezi încărcate de clienți.</p></x-filament::section>
        </div>

        <div class="shp-grid shp-grid--4" style="margin-top:1rem">
            <x-filament::section><p class="shp-kpi-label">Rezervări care expiră în 24 h</p><p class="shp-kpi">{{ $summary['reservations_expiring_24h'] }}</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Cereri logistice deschise</p><p class="shp-kpi">{{ $summary['logistics_requests_open'] }}</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Rezervări expirate / anulate</p><p class="shp-kpi">{{ $summary['orders_expired'] }} / {{ $summary['orders_cancelled'] }}</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Stoc Tiny 22</p><p class="shp-kpi">{{ $sku?->stock_qty ?? 'neconfirmat' }}</p>
                <p class="shp-muted">Pagina: {{ ['sales' => 'vânzare', 'info' => 'informativă', 'off' => 'nepublică'][$mode] }} · campanie {{ $campaignLive ? 'vizibilă' : 'oprită' }}</p></x-filament::section>
        </div>

        <div class="shp-grid shp-grid--2" style="margin-top:1rem">
            <x-filament::section>
                <x-slot name="heading">De verificat în extras</x-slot>
                @forelse($toVerify as $o)
                    <p><a class="shp-link" href="{{ OrderResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }}</a> — de încasat {{ Shop::money($o->dueNow()->minor ?: $o->balance()->minor, $o->currency) }}, referință <span class="shp-mono">{{ $o->payment_reference }}</span></p>
                @empty
                    <p class="shp-muted">Nimic de verificat.</p>
                @endforelse
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">Rezervări care expiră curând</x-slot>
                @forelse($expiring as $o)
                    <p><a class="shp-link" href="{{ OrderResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }}</a> — până la {{ Shop::dt($o->reserved_until) }} · {{ $o->financialLabel() }}</p>
                @empty
                    <p class="shp-muted">Nicio rezervare nu expiră în următoarele 24 de ore.</p>
                @endforelse
                <p class="shp-muted" style="margin-top:.5rem">Rezervările cu termen expiră automat, iar stocul se eliberează (job la 5 minute). Cele fără termen se eliberează numai prin anulare manuală.</p>
                @if($staleCount)
                    <div class="shp-alert" role="alert" style="margin-top:.75rem"><strong>Comenzi neplătite de peste {{ \App\Models\Shop\Order::STALE_UNPAID_DAYS }} zile: {{ $staleCount }}.</strong> Țin stoc și locuri la prețul de lansare. Contactează clientul sau anulează comanda.</div>
                    @foreach($stale as $o)
                        <p><a class="shp-link" href="{{ OrderResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }}</a> — plasată la {{ Shop::dt($o->created_at) }} · {{ $o->customer['name'] ?? '' }} · {{ $o->financialLabel() }}</p>
                    @endforeach
                @endif
            </x-filament::section>
        </div>

        <div class="shp-grid shp-grid--2" style="margin-top:1rem">
            <x-filament::section>
                <x-slot name="heading">Pâlnie (evenimente înregistrate pe server)</x-slot>
                <table class="shp-table"><tbody>
                    @foreach($funnel as $label => $n)<tr><td>{{ $label }}</td><td class="shp-num">{{ $n }}</td></tr>@endforeach
                </tbody></table>
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">Test A/B: pop-up vs. card simplu</x-slot>
                <div class="shp-scroll">
                <table class="shp-table">
                    <thead><tr><th>Variantă</th><th class="shp-num">Afișări</th><th class="shp-num">Clickuri</th><th class="shp-num">Închideri</th><th class="shp-num">Coșuri</th><th class="shp-num">Abandon</th><th class="shp-num">Comenzi</th><th class="shp-num">Confirmate</th></tr></thead>
                    <tbody>
                    @foreach(['popup' => 'Pop-up', 'card' => 'Card simplu'] as $v => $label)
                        <tr><td>{{ $label }}</td><td class="shp-num">{{ $ab[$v]['impressions'] }}</td><td class="shp-num">{{ $ab[$v]['clicks'] }}</td><td class="shp-num">{{ $ab[$v]['closes'] }}</td><td class="shp-num">{{ $ab[$v]['carts'] }}</td><td class="shp-num">{{ $ab[$v]['abandoned'] }}</td><td class="shp-num">{{ $ab[$v]['orders_placed'] }}</td><td class="shp-num">{{ $ab[$v]['orders_confirmed'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                <p class="shp-muted" style="margin-top:.5rem">Decizia se ia pe comenzi confirmate și abandon, nu pe clickuri.</p>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
