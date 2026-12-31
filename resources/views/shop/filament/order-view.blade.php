@php
    use App\Filament\Resources\Shop\Support\Shop;
    use App\Models\Shop\PaymentException;
    $cur = $order->currency;
    $m = fn (?int $v, ?string $c = null) => Shop::money($v, $c ?? $cur);
    $bank = $order->bank_snapshot;
    $price = $order->price_snapshot;
    $del = $order->delivery_snapshot;
    $types = ['payment' => 'Încasare', 'refund' => 'Restituire', 'reversal' => 'Storno'];
    $kinds = ['deposit' => 'Avans', 'balance' => 'Rest de plată', 'full' => 'Plată integrală'];
    $instStatus = ['due' => 'de plătit', 'partial' => 'parțial', 'paid' => 'acoperită'];
    $openExceptions = $order->exceptions->where('status', 'open');
@endphp
<x-filament-panels::page>
    @include('shop.filament._styles')
    <div class="shp">
        @foreach($openExceptions as $ex)
            <div class="shp-alert" role="alert"><strong>Excepție deschisă: {{ PaymentException::KINDS[$ex->kind] ?? $ex->kind }}.</strong> {{ $ex->note }} — se rezolvă din „Magazin → Excepții de plată”.</div>
        @endforeach
        @if($order->isStaleUnpaid())
            <div class="shp-alert" role="alert"><strong>Comandă neplătită de peste {{ \App\Models\Shop\Order::STALE_UNPAID_DAYS }} zile.</strong> Rezervarea {{ $order->reserved_until ? 'este încă activă' : 'nu are termen și nu expiră automat' }}: ține {{ $order->stockQty() > 0 ? 'o unitate din stoc' : 'un loc de producție' }}{{ $order->launch_price ? ' și un loc la prețul de lansare' : '' }}. Contactează clientul; dacă renunță, folosește „Anulează comanda” ca să le eliberezi.</div>
        @endif
        @if($order->financial_status === 'in_verification')
            <div class="shp-note" style="margin-bottom:1rem"><strong>Clientul a încărcat o dovadă.</strong> Dovada nu este o încasare: caută transferul în extras (referința {{ $order->payment_reference }}) și abia apoi folosește „Confirmă încasare”.</div>
        @endif

        <div class="shp-grid shp-grid--4" style="margin-bottom:1rem">
            <x-filament::section><p class="shp-kpi-label">{{ $order->balanceByContract() ? 'Total produs (cu TVA)' : 'Total comandă' }}</p><p class="shp-kpi">{{ $order->balanceByContract() ? $m($order->total_price_minor, $order->price_currency) : $m($order->total_minor) }}</p>@if($order->balanceByContract())<p class="shp-muted">Avans prin comandă: {{ $m($order->deposit_minor) }}. Restul: conform contractului (fără conversie valutară).</p>@endif</x-filament::section>
            <x-filament::section><p class="shp-kpi-label">Încasat confirmat (din extras)</p><p class="shp-kpi">{{ $m($order->paid_minor) }}</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">{{ $order->balanceByContract() ? 'Avans de încasat' : 'Sold de încasat' }}</p><p class="shp-kpi">{{ $m($order->balance()->minor) }}</p></x-filament::section>
            <x-filament::section><p class="shp-kpi-label">{{ $order->fulfillment_status === 'reserved' ? 'Rezervare valabilă până la' : 'Sumă de confirmare' }}</p><p class="shp-kpi" style="font-size:1.1rem">{{ $order->fulfillment_status === 'reserved' ? ($order->reserved_until ? Shop::dt($order->reserved_until) : 'fără termen (anulare manuală)') : $m($order->deposit_minor) }}</p></x-filament::section>
        </div>

        <div class="shp-grid shp-grid--2">
            <x-filament::section>
                <x-slot name="heading">Client și amplasament</x-slot>
                <dl class="shp-dl">
                    <dt>Client</dt><dd>{{ $order->customer['name'] ?? '—' }} ({{ $order->customer_type === 'company' ? 'persoană juridică' : 'persoană fizică' }})</dd>
                    @if(!empty($order->customer['company_name']))<dt>Firmă</dt><dd>{{ $order->customer['company_name'] }} · {{ $order->customer['company_tax_id'] ?? '' }} {{ $order->customer['company_reg_no'] ?? '' }}</dd>@endif
                    <dt>E-mail</dt><dd>{{ $order->customer['email'] ?? '—' }}</dd>
                    <dt>Telefon</dt><dd>{{ $order->customer['phone'] ?? '—' }}</dd>
                    <dt>Facturare</dt><dd>{{ implode(', ', array_filter([$order->billing['street'] ?? null, $order->billing['city'] ?? null, $order->billing['county'] ?? null, $order->billing['postal_code'] ?? null, $order->billing['country'] ?? null])) }}</dd>
                    <dt>Amplasament</dt><dd>{{ implode(', ', array_filter([$order->site['address'] ?? null, $order->site['locality'] ?? null, $order->site['county'] ?? null, $order->site['postal_code'] ?? null, $order->site['country'] ?? null])) }}</dd>
                    <dt>Limbă</dt><dd>{{ strtoupper($order->locale) }}</dd>
                    @if($order->lead)<dt>Cerere CRM</dt><dd>{{ $order->lead->reference }}</dd>@endif
                </dl>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Instrucțiuni de plată date clientului (snapshot)</x-slot>
                <dl class="shp-dl">
                    <dt>Beneficiar</dt><dd>{{ $bank['beneficiary'] ?? '—' }}</dd>
                    <dt>Bancă</dt><dd>{{ $bank['bank_name'] ?? '—' }}</dd>
                    <dt>IBAN</dt><dd class="shp-mono">{{ trim(chunk_split($bank['iban'] ?? '', 4, ' ')) }}</dd>
                    <dt>Monedă</dt><dd>{{ $bank['currency'] ?? $cur }} · cont v{{ $bank['version'] ?? '?' }}</dd>
                    <dt>Referință</dt><dd class="shp-mono">{{ $order->payment_reference }}</dd>
                    <dt>Mod de plată ales</dt><dd>{{ $order->payment_choice === 'full' ? 'Integral' : ($order->balanceByContract() ? 'Avans; restul conform contractului' : 'Avans, apoi rest') }}</dd>
                    <dt>Termeni acceptați</dt><dd>{{ $order->terms_snapshot['title'] ?? '' }} — v{{ $order->terms_snapshot['version'] ?? '?' }}, acceptați la {{ Shop::dt($order->created_at) }}</dd>
                </dl>
                <p class="shp-muted" style="margin-top:.6rem">Schimbarea ulterioară a contului bancar nu modifică aceste instrucțiuni.</p>
            </x-filament::section>
        </div>

        <x-filament::section style="margin-top:1rem">
            <x-slot name="heading">Produs și costuri (snapshot la plasare)</x-slot>
            <div class="shp-scroll">
                <table class="shp-table">
                    <tbody>
                        <tr><td>{{ $order->product_snapshot['title'] ?? $order->product_snapshot['sku_code'] ?? 'Produs' }} × {{ $order->qty }}</td><td class="shp-num">{{ $m($price['product_minor'] ?? null, $order->price_currency) }}</td></tr>
                        <tr><td>Transport</td><td class="shp-num">{{ $m($price['transport_minor'] ?? null, $order->price_currency) }}</td></tr>
                        <tr><td>Macara</td><td class="shp-num">{{ $m($price['crane_minor'] ?? null, $order->price_currency) }}</td></tr>
                        <tr><td>Amplasare / montaj</td><td class="shp-num">{{ $m($price['assembly_minor'] ?? null, $order->price_currency) }}</td></tr>
                        <tr><td>TVA ({{ Shop::VAT_MODES[$price['vat_mode'] ?? 'unknown'] ?? '' }})</td><td class="shp-num">{{ $m($price['vat_minor'] ?? null, $order->price_currency) }}</td></tr>
                        <tr><th>Total în moneda prețului</th><th class="shp-num">{{ $m($order->total_price_minor, $order->price_currency) }}</th></tr>
                        @if($order->fx_snapshot)
                            <tr><td>Curs aplicat: 1 {{ $order->fx_snapshot['from'] ?? $order->price_currency }} = {{ $order->fx_snapshot['rate'] }} {{ $order->fx_snapshot['to'] ?? $cur }} — {{ $order->fx_snapshot['source'] ?? '' }}</td><td class="shp-num">{{ $m($order->total_minor) }}</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            @if(($del['mode'] ?? null) === 'separate')
            <p class="shp-muted" style="margin-top:.5rem">Livrare: transport și descărcare calculate separat (nu sunt în total) · {{ $del['locality'] ?? '—' }} {{ $del['country'] ?? '' }} · amplasare: {{ \App\Models\Shop\Sku::PLACEMENTS[$del['placement'] ?? ''] ?? '—' }}</p>
            @else
            <p class="shp-muted" style="margin-top:.5rem">Livrare: {{ $del['locality'] ?? '—' }} {{ $del['postal_code'] ?? '' }} {{ $del['country'] ?? '' }} · zonă: {{ $del['zone'] ?? '—' }}@if(!empty($del['quoted'])) · cotație manuală @endif</p>
            @endif
            <p class="shp-muted">Aprovizionare: {{ $order->supply === 'made_to_order' ? 'la comandă (nu consumă stoc), termen de execuție '.($order->lead_time_days ?? '—').' zile' : 'din stoc' }}@if($order->launch_price) · preț de lansare @endif</p>
        </x-filament::section>

        <div class="shp-grid shp-grid--2" style="margin-top:1rem">
            <x-filament::section>
                <x-slot name="heading">Tranșe</x-slot>
                <table class="shp-table">
                    <thead><tr><th>Tranșă</th><th class="shp-num">Sumă</th><th class="shp-num">Acoperit</th><th>Stare</th></tr></thead>
                    <tbody>
                    @foreach($order->installments as $i)
                        <tr><td>{{ $kinds[$i->kind] ?? $i->kind }}</td><td class="shp-num">{{ $m($i->amount_minor, $i->currency) }}</td><td class="shp-num">{{ $m($i->paid_minor, $i->currency) }}</td><td>{{ $instStatus[$i->status] ?? $i->status }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Dovezi încărcate de client</x-slot>
                @forelse($order->proofs as $p)
                    <p>{{ $p->original_name }} · {{ number_format($p->file_size / 1024, 0, ',', '.') }} KB · {{ Shop::dt($p->created_at) }} · {{ $p->status === 'reviewed' ? 'verificată' : 'de verificat' }}
                        @if($canFiles) — <a class="shp-link" href="{{ route('shop.files.proof', $p->id) }}" target="_blank" rel="noopener">descarcă</a>@endif</p>
                @empty
                    <p class="shp-muted">Nicio dovadă încărcată.</p>
                @endforelse
                <p class="shp-muted" style="margin-top:.5rem">Fișierele sunt private. O dovadă nu modifică suma încasată.</p>
            </x-filament::section>
        </div>

        <x-filament::section style="margin-top:1rem">
            <x-slot name="heading">Registrul de încasări</x-slot>
            <div class="shp-scroll">
                <table class="shp-table">
                    <thead><tr><th>Data din extras</th><th>Tip</th><th class="shp-num">Sumă</th><th>Referință bancară</th><th>Confirmat de</th><th>Notă</th></tr></thead>
                    <tbody>
                    @forelse($order->payments->sortBy('id') as $p)
                        <tr>
                            <td>{{ $p->booked_on->format('d.m.Y') }}</td>
                            <td>{{ $types[$p->type] ?? $p->type }}</td>
                            <td class="shp-num">{{ $p->signedMinor() < 0 ? '−' : '' }}{{ $m($p->amount_minor, $p->currency) }}</td>
                            <td class="shp-mono">{{ $p->bank_reference }}</td>
                            <td>{{ $p->confirmer?->name }} · {{ Shop::dt($p->created_at) }}</td>
                            <td>{{ $p->note }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="shp-muted">Nicio încasare confirmată. Comanda nu este venit până la confirmarea din extras.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        @if($order->exceptions->count())
        <x-filament::section style="margin-top:1rem">
            <x-slot name="heading">Excepții</x-slot>
            @foreach($order->exceptions as $ex)
                <p><span class="{{ $ex->status === 'open' ? 'shp-bad' : 'shp-ok' }}">{{ $ex->status === 'open' ? 'Deschisă' : 'Rezolvată' }}</span> — {{ PaymentException::KINDS[$ex->kind] ?? $ex->kind }}@if($ex->resolution) · {{ $ex->resolution }} @endif · {{ $ex->note }}</p>
            @endforeach
        </x-filament::section>
        @endif

        @if($order->cancelled_at)
            <p class="shp-bad" style="margin-top:1rem">Anulată la {{ Shop::dt($order->cancelled_at) }}: {{ $order->cancel_reason }}</p>
        @endif
    </div>
</x-filament-panels::page>
