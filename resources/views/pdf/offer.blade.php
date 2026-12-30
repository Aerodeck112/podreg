@php
    use App\Domain\Offers\OfferDocumentData as D;
    $tr = fn (string $k, array $r = []) => trans('offers.doc.'.$k, $r, $l);
    $cur = $doc['currency'];
    $m = fn (?int $v) => D::money($v, $cur, $l);
    $c = $doc['company'];
    $cl = $doc['client'];
    $rows = D::summaryRows($doc);
@endphp
<!doctype html>
<html lang="{{ $l }}">
<head>
<meta charset="utf-8">
<title>{{ $doc['title'] }}</title>
<style>
    @page { margin: 34mm 15mm 22mm 15mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1E2C23; line-height: 1.45; }
    header { position: fixed; top: -27mm; left: 0; right: 0; height: 22mm; border-bottom: 1.2pt solid #2D6548; }
    header table { width: 100%; border-collapse: collapse; }
    header td { vertical-align: top; padding: 0; }
    .brand { font-size: 20pt; font-weight: bold; color: #173F2D; letter-spacing: 1pt; }
    .brand img { max-height: 16mm; max-width: 60mm; }
    .co { text-align: right; font-size: 7.5pt; color: #55615A; line-height: 1.35; }
    footer { position: fixed; bottom: -15mm; left: 0; right: 0; height: 8mm; border-top: .5pt solid #C9D3CB; }
    h1 { font-size: 16pt; color: #173F2D; margin: 0 0 2mm 0; }
    h2 { font-size: 10.5pt; color: #173F2D; margin: 6mm 0 2mm 0; padding-bottom: 1mm; border-bottom: .5pt solid #C9D3CB; page-break-after: avoid; }
    .sub { color: #55615A; font-size: 9pt; margin: 0 0 4mm 0; }
    table.meta { width: 100%; border-collapse: collapse; margin-bottom: 3mm; }
    table.meta td { width: 50%; vertical-align: top; padding: 3mm; background: #F4F0E7; border: 2pt solid #fff; }
    .lbl { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .4pt; color: #68746B; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 1mm; }
    table.lines th { background: #173F2D; color: #fff; font-size: 8pt; font-weight: bold; padding: 1.6mm 1.5mm; text-align: left; }
    table.lines td { padding: 1.5mm; border-bottom: .4pt solid #DCE5DD; vertical-align: top; font-size: 8.8pt; }
    table.lines tr.chapter td { background: #E9EFEA; font-weight: bold; color: #173F2D; }
    table.lines tr.ctotal td { font-weight: bold; border-bottom: .8pt solid #9FB3A5; }
    table.lines tr.opt td { color: #68746B; font-style: italic; }
    .r { text-align: right; white-space: nowrap; }
    .c { text-align: center; }
    table.sum { width: 62%; margin-left: 38%; border-collapse: collapse; margin-top: 2mm; }
    table.sum td { padding: 1.6mm 2mm; border-bottom: .4pt solid #DCE5DD; }
    table.sum tr.strong td { font-weight: bold; }
    table.sum tr.grand td { background: #173F2D; color: #fff; font-weight: bold; font-size: 11pt; border: 0; }
    .note { font-size: 8.5pt; color: #55615A; margin-top: 2mm; }
    .box { border: .6pt solid #C9A24A; background: #FBF6E9; padding: 2.5mm 3mm; margin: 3mm 0; font-size: 8.8pt; }
    p { margin: 0 0 2mm 0; }
    .body { text-align: justify; }
</style>
</head>
<body>
<header>
    <table><tr>
        <td class="brand">@if($logo)<img src="{{ $logo }}" alt="{{ $c['name'] }}">@else{{ $c['logo_text'] }}@endif</td>
        <td class="co">
            <strong>{{ $c['legal_name'] ?? $c['name'] }}</strong><br>
            @if($c['tax_id']){{ $tr('tax_id') }}: {{ $c['tax_id'] }}@endif @if($c['reg_no']) · {{ $tr('reg_no') }}: {{ $c['reg_no'] }}@endif<br>
            {{ $c['address'] }}<br>
            {{ $c['phone'] }}@if($c['email']) · {{ $c['email'] }}@endif @if($c['website']) · {{ $c['website'] }}@endif
        </td>
    </tr></table>
</header>
<footer></footer>

<h1>{{ $tr($doc['type']) }}</h1>
<p class="sub">{{ $doc['title'] }}</p>

<table class="meta"><tr>
    <td>
        <div class="lbl">{{ $tr('client') }}</div>
        <strong>{{ $cl['company_name'] ?: $cl['name'] }}</strong><br>
        @if($cl['company_name']){{ $cl['name'] }}<br>@endif
        @if($cl['tax_id']){{ $tr('tax_id') }}: {{ $cl['tax_id'] }}<br>@endif
        @if($cl['location']){{ $cl['location'] }}@if($cl['country']), {{ $cl['country'] }}@endif<br>@endif
        @if($cl['phone']){{ $tr('phone') }}: {{ $cl['phone'] }}<br>@endif
        @if($cl['email']){{ $tr('email') }}: {{ $cl['email'] }}@endif
    </td>
    <td>
        <div class="lbl">{{ $tr('number') }}</div>
        <strong>{{ $doc['number'] }}</strong> · {{ $tr('version') }} {{ $doc['version_no'] }}<br>
        {{ $tr('date') }}: {{ D::date($doc['date'], $l) }}<br>
        @if($doc['valid_until']){{ $tr('valid_until') }}: {{ D::date($doc['valid_until'], $l) }}<br>@endif
        @if($doc['model']){{ $tr('model') }}: {{ $doc['model'] }}<br>@endif
        @if($doc['lead_reference']){{ $tr('reference') }}: {{ $doc['lead_reference'] }}@endif
    </td>
</tr></table>

@if($doc['type'] === 'quick_quote')<div class="box">{{ $tr('orientative') }}</div>@endif

@foreach($doc['sections_before'] as $s)
    <h2>{{ $s['title'] }}</h2>
    <div class="body">{!! nl2br(e($s['body'])) !!}</div>
@endforeach

<h2>{{ $doc['type'] === 'offer' ? trans('offers.financial_titles.detail', [], $l) : $tr('financial_detail') }}</h2>
<table class="lines">
    <thead><tr>
        <th style="width:6%">{{ $tr('pos') }}</th>
        <th style="width:11%">{{ $tr('code') }}</th>
        <th>{{ $tr('description') }}</th>
        <th style="width:8%" class="c">{{ $tr('unit') }}</th>
        <th style="width:10%" class="r">{{ $tr('qty') }}</th>
        <th style="width:15%" class="r">{{ $tr('unit_price') }}</th>
        <th style="width:16%" class="r">{{ $tr('line_total') }}</th>
    </tr></thead>
    <tbody>
    @foreach($doc['chapters'] as $ch)
        @if(count($doc['chapters']) > 1 || $ch['title'])
            <tr class="chapter"><td colspan="7">{{ $ch['title'] ?: $tr('general_chapter') }}</td></tr>
        @endif
        @foreach($ch['lines'] as $ln)
            <tr class="{{ $ln['counted'] ? '' : 'opt' }}">
                <td>{{ $ln['pos'] }}</td>
                <td>{{ $ln['code'] }}</td>
                <td>{!! nl2br(e($ln['description'])) !!}@if($ln['is_optional']) <em>({{ $ln['counted'] ? $tr('optional') : $tr('optional_not_included') }})</em>@endif</td>
                <td class="c">{{ $ln['unit'] }}</td>
                <td class="r">{{ D::qtyDisplay($ln['qty'], $l) }}</td>
                <td class="r">{{ $m($ln['unit_price_minor']) }}</td>
                <td class="r">{{ $m($ln['line_total_minor']) }}</td>
            </tr>
        @endforeach
        @if(count($doc['chapters']) > 1)
            <tr class="ctotal"><td colspan="6" class="r">{{ $tr('chapter_total') }}</td><td class="r">{{ $m($ch['total_minor']) }}</td></tr>
        @endif
    @endforeach
    </tbody>
</table>

<h2>{{ $doc['type'] === 'offer' ? trans('offers.financial_titles.summary', [], $l) : $tr('summary') }}</h2>
<table class="sum">
    @foreach($rows as $row)
        <tr class="{{ $row['key'] === 'total' ? 'grand' : ($row['strong'] ? 'strong' : '') }}">
            <td>{{ $row['label'] }}</td><td class="r">{{ $m($row['minor']) }}</td>
        </tr>
    @endforeach
</table>
<p class="note" style="text-align:right">{{ D::vatNote($doc) }}</p>

@if($doc['type'] === 'technical_study')<div class="box">{{ $tr('study_deduction') }}</div>@endif

@php $terms = array_filter($doc['terms']); @endphp
@if($terms)
    <table class="meta" style="margin-top:3mm">
    @foreach(array_chunk($terms, 2, true) as $pair)
        <tr>@foreach($pair as $k => $v)<td><div class="lbl">{{ $tr($k) }}</div>{!! nl2br(e($v)) !!}</td>@endforeach @if(count($pair) < 2)<td></td>@endif</tr>
    @endforeach
    </table>
@endif

@foreach($doc['sections_after'] as $s)
    <h2>{{ $s['title'] }}</h2>
    <div class="body">{!! nl2br(e($s['body'])) !!}</div>
@endforeach

@if($doc['annexes'])
    <h2>{{ $tr('annexes') }}</h2>
    @foreach($doc['annexes'] as $a)<p>• {{ $a }}</p>@endforeach
@endif
@if($doc['notes'])
    <h2>{{ $tr('notes') }}</h2>
    <div class="body">{!! nl2br(e($doc['notes'])) !!}</div>
@endif

<p class="note" style="margin-top:5mm">{{ $tr('not_contract') }}</p>
</body>
</html>
