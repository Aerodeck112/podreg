{{--
  Factură proforma — document INFORMATIV pentru o comandă din magazin. NU este document fiscal și nu ține loc de factură.
  ȘABLON NEACTIVAT: nicio rută nu îl generează cât timp `skus.proforma_enabled` este oprit (implicit) — vezi docs/JURIDIC.md §5.

  Date de intrare:
    $order     App\Models\Shop\Order (cu snapshoturile de preț, client, cont bancar)
    $number    seria și numărul, din App\Support\Reference::next('proforma', 'PF')  — ex. PF-2027-00001
    $issuedAt  Carbon — data emiterii
    $dueAt     Carbon|null — scadența (implicit: termenul rezervării comenzii)

  Reguli: sumele vin exclusiv din snapshotul comenzii (nimic nu se recalculează aici); vânzătorul vine din setări
  (CompanyProfile); instrucțiunile de plată apar DOAR dacă comanda are snapshotul unui cont bancar aprobat; statutul de
  TVA al vânzătorului apare doar dacă `company.vat_code` este completat; fără tarif pe m².
--}}
@use('App\Domain\Offers\CompanyProfile')
@use('App\Support\Money')
@php
    $l = $order->locale;
    $tz = config('podreg.display_timezone');
    $seller = CompanyProfile::get();
    $vatCode = is_string($v = setting('company.vat_code')) && trim($v) !== '' ? trim($v) : null;
    $euid = is_string($v = setting('company.euid')) && trim($v) !== '' ? trim($v) : null;
    $capital = is_string($v = setting('company.share_capital')) && trim($v) !== '' ? trim($v) : null;
    $c = (array) $order->customer;
    $b = (array) $order->billing;
    $p = (array) $order->price_snapshot;
    $cur = $p['currency'] ?? $order->price_currency ?? $order->currency;
    $money = fn (?int $minor) => $minor === null ? null : Money::of($minor, $cur)->format($l, true);
    $qty = max(1, (int) ($p['qty'] ?? $order->qty ?? 1));
    $lines = array_values(array_filter([
        ['label' => ($order->product_snapshot['title'] ?? ''), 'qty' => $qty, 'minor' => $p['product_minor'] ?? null],
        ['label' => __('Opțiuni'), 'qty' => null, 'minor' => $p['options_minor'] ?? null],
        ['label' => __('Transport'), 'qty' => null, 'minor' => $p['transport_minor'] ?? null],
        ['label' => __('Macara / descărcare'), 'qty' => null, 'minor' => $p['crane_minor'] ?? null],
        ['label' => __('Amplasare / montaj'), 'qty' => null, 'minor' => $p['assembly_minor'] ?? null],
    ], fn ($row) => $row['minor'] !== null && ($row['minor'] > 0 || $row['qty'] !== null)));
    $vatMode = $p['vat_mode'] ?? 'unknown';
    $vatRate = isset($p['vat_rate_bp']) ? rtrim(rtrim(number_format($p['vat_rate_bp'] / 100, 2, ',', ''), '0'), ',').'%' : null;
    $bank = is_array($order->bank_snapshot) && ! empty($order->bank_snapshot['iban']) ? $order->bank_snapshot : null;
    $due = $order->dueNow()->minor > 0 ? $order->dueNow() : $order->balance();
    $dueAt = $dueAt ?? ($order->fulfillment_status === 'reserved' ? $order->reserved_until : null);
    $billingAddress = implode(', ', array_filter([$b['street'] ?? null, trim(($b['postal_code'] ?? '').' '.($b['city'] ?? '')), $b['county'] ?? null, $b['country'] ?? null]));
@endphp
<!doctype html>
<html lang="{{ $l }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1c1f1b; line-height: 1.45; }
    h1 { font-size: 18pt; margin: 0 0 1mm; color: #173f2d; }
    h2 { font-size: 10pt; margin: 0 0 1.5mm; color: #56615a; font-weight: normal; text-transform: uppercase; letter-spacing: .5px; }
    .muted { color: #56615a; }
    .brand { font-size: 14pt; font-weight: bold; letter-spacing: 1px; color: #173f2d; border-bottom: 2px solid #173f2d; padding-bottom: 2mm; margin-bottom: 5mm; }
    .notice { border: 1.5px solid #173f2d; padding: 2.5mm 4mm; margin: 3mm 0 6mm; font-size: 9.5pt; }
    table { width: 100%; border-collapse: collapse; }
    .parties td { width: 50%; vertical-align: top; padding: 0 4mm 0 0; }
    .lines { margin-top: 7mm; }
    .lines th { text-align: left; font-size: 9pt; color: #56615a; font-weight: normal; border-bottom: 1.5px solid #173f2d; padding: 2mm 0; }
    .lines td { padding: 2.2mm 0; border-bottom: 1px solid #d0d5d1; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .totals { width: 58%; margin: 4mm 0 0 42%; }
    .totals td { padding: 1.6mm 0; }
    .totals .grand td { border-top: 1.5px solid #173f2d; font-weight: bold; font-size: 12pt; padding-top: 2.4mm; }
    .box { border: 2px solid #173f2d; padding: 3mm 5mm; margin-top: 7mm; }
    .box th { width: 42%; font-weight: normal; color: #56615a; text-align: left; padding: 1.6mm 0; }
    .box td { font-weight: bold; padding: 1.6mm 0; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; letter-spacing: .5px; }
    .foot { margin-top: 8mm; font-size: 8.5pt; color: #56615a; }
</style>
</head>
<body>
    <div class="brand">{{ $seller['logo_text'] ?? 'PODREG' }}</div>

    <h1>{{ __('Factură proforma') }}</h1>
    <p class="muted">{{ __('Seria și numărul') }}: <strong>{{ $number }}</strong> · {{ __('Data emiterii') }}: <strong>{{ $issuedAt->timezone($tz)->format('d.m.Y') }}</strong>@if($dueAt) · {{ __('Scadența') }}: <strong>{{ $dueAt->timezone($tz)->format('d.m.Y') }}</strong>@endif · {{ __('Comanda') }} {{ $order->number }}</p>
    <p class="notice"><strong>{{ __('Acest document nu este document fiscal și nu ține loc de factură.') }}</strong> {{ __('Este emis pentru informarea cumpărătorului și pentru efectuarea plății. Factura fiscală se emite potrivit legii.') }}</p>

    <table class="parties">
        <tr>
            <td>
                <h2>{{ __('Vânzător') }}</h2>
                <strong>{{ $seller['legal_name'] ?? $seller['name'] }}</strong><br>
                @if($seller['tax_id']){{ __('CUI') }}: {{ $seller['tax_id'] }}<br>@endif
                @if($vatCode){{ __('Cod de înregistrare în scopuri de TVA') }}: {{ $vatCode }}<br>@endif
                @if($seller['reg_no']){{ __('Nr. Reg. Com.') }}: {{ $seller['reg_no'] }}<br>@endif
                @if($euid)EUID: {{ $euid }}<br>@endif
                @if($capital){{ __('Capital social') }}: {{ $capital }}<br>@endif
                @if($seller['address']){{ $seller['address'] }}<br>@endif
                @if($seller['phone']){{ __('Telefon') }}: {{ $seller['phone'] }}<br>@endif
                @if($seller['email']){{ __('E-mail') }}: {{ $seller['email'] }}@endif
            </td>
            <td>
                <h2>{{ __('Cumpărător') }}</h2>
                <strong>{{ $c['company_name'] ?? ($c['name'] ?? '') }}</strong><br>
                @if(!empty($c['company_tax_id'])){{ __('CUI') }}: {{ $c['company_tax_id'] }}<br>@endif
                @if(!empty($c['company_reg_no'])){{ __('Nr. Reg. Com.') }}: {{ $c['company_reg_no'] }}<br>@endif
                @if(!empty($c['company_name']) && !empty($c['name'])){{ __('Persoană de contact') }}: {{ $c['name'] }}<br>@endif
                @if($billingAddress){{ $billingAddress }}<br>@endif
                @if(!empty($c['phone'])){{ __('Telefon') }}: {{ $c['phone'] }}<br>@endif
                @if(!empty($c['email'])){{ __('E-mail') }}: {{ $c['email'] }}@endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr><th style="width:8%">{{ __('Nr.') }}</th><th>{{ __('Denumire') }}</th><th class="num" style="width:12%">{{ __('Cantitate') }}</th><th class="num" style="width:28%">{{ __('Valoare') }} ({{ $cur }})</th></tr>
        </thead>
        <tbody>
            @foreach($lines as $i => $row)
                <tr><td>{{ $i + 1 }}</td><td>{{ $row['label'] }}</td><td class="num">{{ $row['qty'] ?? '—' }}</td><td class="num">{{ $money($row['minor']) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if($vatMode === 'excluded')
            <tr><td>{{ __('Total fără TVA') }}</td><td class="num">{{ $money($p['net_minor'] ?? null) }}</td></tr>
            <tr><td>{{ __('TVA') }}@if($vatRate) ({{ $vatRate }})@endif</td><td class="num">{{ $money($p['vat_minor'] ?? null) }}</td></tr>
        @elseif($vatMode === 'included' && !empty($p['vat_minor']))
            <tr><td>{{ __('Total fără TVA') }}</td><td class="num">{{ $money($p['net_minor'] ?? null) }}</td></tr>
            <tr><td>{{ __('din care TVA') }}@if($vatRate) ({{ $vatRate }})@endif</td><td class="num">{{ $money($p['vat_minor']) }}</td></tr>
        @endif
        <tr class="grand"><td>{{ __('Total') }}@if($vatMode !== 'unknown') ({{ __('TVA inclus') }})@endif</td><td class="num">{{ $money($p['gross_minor'] ?? null) }}</td></tr>
        @if($order->fx_snapshot)
            <tr><td>{{ __('Curs aplicat') }}</td><td class="num">1 {{ $order->fx_snapshot['from'] }} = {{ $order->fx_snapshot['rate'] }} {{ $order->fx_snapshot['to'] }} ({{ \Illuminate\Support\Carbon::parse($order->fx_snapshot['rate_date'])->format('d.m.Y') }})</td></tr>
            <tr><td><strong>{{ __('Total de plată') }}</strong></td><td class="num"><strong>{{ $order->total()->format($l, true) }}</strong></td></tr>
        @endif
        @if($order->paid_minor > 0)
            <tr><td>{{ __('Încasat confirmat') }}</td><td class="num">{{ $order->paid()->format($l, true) }}</td></tr>
        @endif
        <tr><td><strong>{{ __('Suma de virat acum') }}</strong></td><td class="num"><strong>{{ $due->format($l, true) }}</strong></td></tr>
    </table>
    @if($vatMode === 'unknown')<p class="muted">{{ __('regim TVA neconfirmat') }}</p>@endif

    @if($bank)
        <div class="box">
            <table>
                <tr><th>{{ __('Beneficiar') }}</th><td>{{ $bank['beneficiary'] }}</td></tr>
                <tr><th>{{ __('Banca') }}</th><td>{{ $bank['bank_name'] }}</td></tr>
                <tr><th>IBAN</th><td class="mono">{{ trim(chunk_split($bank['iban'], 4, ' ')) }}</td></tr>
                @if(!empty($bank['swift']))<tr><th>SWIFT / BIC</th><td class="mono">{{ $bank['swift'] }}</td></tr>@endif
                <tr><th>{{ __('Moneda') }}</th><td>{{ $order->currency }}</td></tr>
                <tr><th>{{ __('Referința obligatorie (detalii plată)') }}</th><td class="mono">{{ $order->payment_reference }}</td></tr>
            </table>
        </div>
        <p class="muted" style="margin-top:3mm">{{ __('Încasarea se confirmă numai după ce suma apare în extrasul bancar; o dovadă de plată nu înlocuiește confirmarea.') }}</p>
    @endif

    <p class="foot">{{ __('Termeni acceptați') }}: {{ $order->terms_snapshot['title'] ?? '' }}, {{ __('versiunea') }} {{ $order->terms_snapshot['version'] ?? '' }}. {{ $seller['legal_name'] ?? $seller['name'] }}@if($seller['address']) · {{ $seller['address'] }}@endif</p>
</body>
</html>
