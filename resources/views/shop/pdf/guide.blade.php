@php $cols = array_filter(['with_house' => $sku->c('comes_with'), 'you_prepare' => $sku->c('you_prepare'), 'confirm_together' => $sku->c('confirm_together')]); @endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1c1f1b; line-height: 1.45; }
    h1 { font-size: 18pt; margin: 0 0 2mm; color: #173f2d; }
    h2 { font-size: 12.5pt; margin: 7mm 0 2mm; color: #173f2d; }
    h3 { font-size: 10.5pt; margin: 3mm 0 0; }
    p { margin: 1mm 0; }
    .brand { font-size: 14pt; font-weight: bold; letter-spacing: 1px; color: #173f2d; border-bottom: 2px solid #173f2d; padding-bottom: 2mm; margin-bottom: 6mm; }
    .muted { color: #56615a; }
    ul { margin: 1mm 0 0; padding-left: 5mm; }
    li { margin-bottom: 1mm; }
    .step { padding: 2mm 0; border-bottom: 1px solid #d0d5d1; page-break-inside: avoid; }
    .num { display: inline-block; width: 6mm; font-weight: bold; color: #173f2d; }
    .note { background: #f4f0e7; padding: 3mm 4mm; margin-top: 5mm; font-size: 9.5pt; }
    table { width: 100%; border-collapse: collapse; }
    td { width: 33%; vertical-align: top; padding: 2mm 3mm 2mm 0; }
</style>
</head>
<body>
    <div class="brand">PODREG</div>
    <h1>{{ __('Ghid de amplasare') }}</h1>
    <p class="muted">{{ $name }} · {{ __('ce se întâmplă de la camion până la predare și cine răspunde de fiecare pas') }}</p>

    <h2>{{ __('Pașii, în ordine') }}</h2>
    @foreach($steps as $i => $s)
        <div class="step"><h3><span class="num">{{ $i + 1 }}.</span>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p></div>
    @endforeach

    <h2>{{ __('Responsabilități') }}</h2>
    @if($cols)
        <table><tr>
        @foreach($cols as $k => $items)
            <td><h3>{{ trans('shop.guide_responsibilities.'.$k) }}</h3><ul>@foreach((array) $items as $li)<li>{{ $li }}</li>@endforeach</ul></td>
        @endforeach
        </tr></table>
    @else
        <p>{{ __('Lista exactă „Vine cu casa / Pregătești tu / Confirmăm împreună” se comunică odată cu fișa produsului și cu confirmarea de livrare.') }}</p>
    @endif

    <h2>{{ __('Fotografii pe care te rugăm să ni le trimiți') }}</h2>
    <ul>@foreach($photos as $p)<li>{{ $p }}</li>@endforeach</ul>

    <div class="note">
        <strong>{{ __('Ce nu promitem') }}:</strong>
        <ul>@foreach(trans('shop.no_promises') as $n)<li>{{ $n }}</li>@endforeach</ul>
    </div>
    <p class="muted" style="margin-top:6mm;font-size:8.5pt">PODREG · {{ config('podreg.company.locality') }}, {{ config('podreg.company.county') }} · {{ config('podreg.company.phone_display') }} · {{ __('Document informativ; condițiile ferme sunt cele din comandă și din termenii acceptați.') }}</p>
</body>
</html>
