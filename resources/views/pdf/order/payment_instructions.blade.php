@php
    $l = $order->locale;
    $tz = config('podreg.display_timezone');
    $bank = $order->bank_snapshot;
    $due = $order->dueNow()->minor > 0 ? $order->dueNow() : $order->balance();
    $c = $order->customer;
@endphp
<!doctype html>
<html lang="{{ $l }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; color: #1c1f1b; line-height: 1.45; }
    h1 { font-size: 18pt; margin: 0 0 2mm; color: #173f2d; }
    h2 { font-size: 12pt; margin: 7mm 0 2mm; color: #173f2d; }
    .muted { color: #56615a; }
    .brand { font-size: 14pt; font-weight: bold; letter-spacing: 1px; color: #173f2d; border-bottom: 2px solid #173f2d; padding-bottom: 2mm; margin-bottom: 6mm; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 2.2mm 0; border-bottom: 1px solid #d0d5d1; text-align: left; vertical-align: top; }
    th { width: 42%; font-weight: normal; color: #56615a; }
    td { font-weight: bold; }
    .box { border: 2px solid #173f2d; padding: 4mm 5mm; margin-top: 3mm; }
    .big { font-size: 15pt; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; letter-spacing: .5px; }
    .note { background: #f4f0e7; padding: 3mm 4mm; margin-top: 5mm; font-size: 9.5pt; }
    .foot { margin-top: 8mm; font-size: 8.5pt; color: #56615a; }
</style>
</head>
<body>
    <div class="brand">PODREG</div>
    <h1>{{ __('Instrucțiuni de plată') }}</h1>
    <p class="muted">{{ __('Comanda') }} <strong>{{ $order->number }}</strong> · {{ $order->created_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $order->product_snapshot['title'] }}@if($order->qty > 1) × {{ $order->qty }}@endif</p>
    <p>{{ __('Client') }}: <strong>{{ $c['company_name'] ?? $c['name'] }}</strong>@if(!empty($c['company_tax_id'])) · {{ __('CUI') }} {{ $c['company_tax_id'] }}@endif</p>

    <div class="box">
        <table>
            <tr><th>{{ __('Beneficiar') }}</th><td>{{ $bank['beneficiary'] }}</td></tr>
            <tr><th>{{ __('Banca') }}</th><td>{{ $bank['bank_name'] }}</td></tr>
            <tr><th>IBAN</th><td class="mono">{{ trim(chunk_split($bank['iban'], 4, ' ')) }}</td></tr>
            @if(!empty($bank['swift']))<tr><th>SWIFT / BIC</th><td class="mono">{{ $bank['swift'] }}</td></tr>@endif
            <tr><th>{{ __('Moneda') }}</th><td>{{ $order->currency }}</td></tr>
            <tr><th>{{ __('Suma de virat acum') }}</th><td class="big">{{ $due->format($l, true) }}</td></tr>
            <tr><th>{{ __('Referința obligatorie (detalii plată)') }}</th><td class="big mono">{{ $order->payment_reference }}</td></tr>
            @if($order->fulfillment_status === 'reserved' && $order->reserved_until)<tr><th>{{ __('Scadența') }}</th><td>{{ $order->reserved_until->timezone($tz)->format('d.m.Y, H:i') }} ({{ __('ora României') }})</td></tr>@endif
        </table>
    </div>

    <h2>{{ __('Situația comenzii') }}</h2>
    <table>
        @if($order->balanceByContract())
        <tr><th>{{ __('Total') }} ({{ __('TVA inclus') }})</th><td>{{ $order->totalPrice()->format($l, true) }}</td></tr>
        <tr><th>{{ __('Avans') }}</th><td>{{ $order->deposit()->format($l, true) }}</td></tr>
        <tr><th>{{ __('Încasat confirmat') }}</th><td>{{ $order->paid()->format($l, true) }}</td></tr>
        <tr><th>{{ __('Restul de plată') }}</th><td>{{ __('Se achită conform contractului, după scăderea avansului.') }}</td></tr>
        @else
        <tr><th>{{ __('Total comandă') }} ({{ __('TVA inclus') }})</th><td>{{ $order->total()->format($l, true) }}</td></tr>
        <tr><th>{{ __('Încasat confirmat') }}</th><td>{{ $order->paid()->format($l, true) }}</td></tr>
        <tr><th>{{ __('Sold după această plată') }}</th><td>{{ \App\Support\Money::of(max(0, $order->balance()->minor - $due->minor), $order->currency)->format($l, true) }}</td></tr>
        @endif
        @if($order->fx_snapshot)<tr><th>{{ __('Curs aplicat') }}</th><td>1 {{ $order->fx_snapshot['from'] }} = {{ $order->fx_snapshot['rate'] }} {{ $order->fx_snapshot['to'] }} ({{ $order->fx_snapshot['source'] }}, {{ \Illuminate\Support\Carbon::parse($order->fx_snapshot['rate_date'])->format('d.m.Y') }})</td></tr>@endif
    </table>

    <div class="note">
        <strong>{{ __('Important') }}:</strong> {{ __('scrie referința exact așa la „detalii plată”. Fără ea nu putem asocia transferul cu comanda ta.') }}
        {{ __('Încasarea se confirmă numai după ce suma apare în extrasul bancar; o dovadă de plată nu înlocuiește confirmarea.') }}
        @if($order->fulfillment_status === 'reserved'){{ __('Dacă plata nu este confirmată până la scadență, rezervarea expiră.') }}@endif
    </div>
    <p class="foot">{{ __('Acest document nu este factură și nici proformă. Termeni acceptați') }}: {{ $order->terms_snapshot['title'] }}, {{ __('versiunea') }} {{ $order->terms_snapshot['version'] }}. PODREG · {{ config('podreg.company.locality') }}, {{ config('podreg.company.county') }} · {{ config('podreg.company.phone_display') }}</p>
</body>
</html>
