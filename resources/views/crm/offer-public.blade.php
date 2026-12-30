@php
    use App\Domain\Offers\OfferDocumentData as D;
    use App\Domain\Offers\OfferResponse as R;
    $tr = fn (string $k, array $r = []) => trans('offers.doc.'.$k, $r, $l);
    $p = fn (string $k, array $r = []) => trans('offers.public.'.$k, $r, $l);
    $cur = $doc['currency'];
    $m = fn (?int $v) => D::money($v, $cur, $l);
@endphp
@extends('crm._layout', ['title' => $p('title'), 'l' => $l, 'brand' => $doc['company']['logo_text'] ?? 'PODREG'])
@section('content')
    <h1>{{ $tr($doc['type']) }}</h1>
    <p class="mut">{{ $doc['title'] }} · {{ $p('intro') }}</p>

    @if(session('offer_thanks'))<div class="box ok" role="status">{{ $p(session('offer_thanks')) }}</div>@endif

    <div class="grid">
        <div><div class="lbl">{{ $tr('client') }}</div><strong>{{ $doc['client']['company_name'] ?: $doc['client']['name'] }}</strong>@if($doc['client']['location'])<br>{{ $doc['client']['location'] }}@endif</div>
        <div><div class="lbl">{{ $tr('number') }}</div><strong>{{ $doc['number'] }}</strong> · {{ $tr('version') }} {{ $doc['version_no'] }}<br>{{ $tr('date') }}: {{ D::date($doc['date'], $l) }}@if($doc['valid_until'])<br>{{ $tr('valid_until') }}: {{ D::date($doc['valid_until'], $l) }}@endif</div>
    </div>
    <p><a class="btn alt" href="{{ route('crm.offer.public.pdf', ['token' => $token]) }}">{{ $p('download_pdf') }}</a></p>

    @if($doc['type'] === 'quick_quote')<div class="box">{{ $tr('orientative') }}</div>@endif

    @foreach($doc['sections_before'] as $s)<h2>{{ $s['title'] }}</h2><p>{!! nl2br(e($s['body'])) !!}</p>@endforeach

    <h2>{{ $doc['type'] === 'offer' ? trans('offers.financial_titles.detail', [], $l) : $tr('financial_detail') }}</h2>
    <div class="tw"><table>
        <thead><tr><th>{{ $tr('pos') }}</th><th>{{ $tr('code') }}</th><th>{{ $tr('description') }}</th><th>{{ $tr('unit') }}</th><th class="r">{{ $tr('qty') }}</th><th class="r">{{ $tr('unit_price') }}</th><th class="r">{{ $tr('line_total') }}</th></tr></thead>
        <tbody>
        @foreach($doc['chapters'] as $ch)
            @if(count($doc['chapters']) > 1 || $ch['title'])<tr class="ch"><td colspan="7">{{ $ch['title'] ?: $tr('general_chapter') }}</td></tr>@endif
            @foreach($ch['lines'] as $ln)
                <tr class="{{ $ln['counted'] ? '' : 'opt' }}">
                    <td>{{ $ln['pos'] }}</td><td>{{ $ln['code'] }}</td>
                    <td>{!! nl2br(e($ln['description'])) !!}@if($ln['is_optional']) <em>({{ $ln['counted'] ? $tr('optional') : $tr('optional_not_included') }})</em>@endif</td>
                    <td>{{ $ln['unit'] }}</td><td class="r">{{ D::qtyDisplay($ln['qty'], $l) }}</td><td class="r">{{ $m($ln['unit_price_minor']) }}</td><td class="r">{{ $m($ln['line_total_minor']) }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table></div>

    <h2>{{ $doc['type'] === 'offer' ? trans('offers.financial_titles.summary', [], $l) : $tr('summary') }}</h2>
    <table class="sum">
        @foreach(D::summaryRows($doc) as $row)
            <tr class="{{ $row['key'] === 'total' ? 'grand' : '' }}"><td>{{ $row['label'] }}</td><td class="r">{{ $m($row['minor']) }}</td></tr>
        @endforeach
    </table>
    <p class="mut" style="text-align:right">{{ D::vatNote($doc) }}</p>
    @if($doc['type'] === 'technical_study')<div class="box">{{ $tr('study_deduction') }}</div>@endif

    @foreach(array_filter($doc['terms']) as $k => $v)<p><strong>{{ $tr($k) }}:</strong> {!! nl2br(e($v)) !!}</p>@endforeach
    @foreach($doc['sections_after'] as $s)<h2>{{ $s['title'] }}</h2><p>{!! nl2br(e($s['body'])) !!}</p>@endforeach
    @if($doc['annexes'])<h2>{{ $tr('annexes') }}</h2><ul>@foreach($doc['annexes'] as $a)<li>{{ $a }}</li>@endforeach</ul>@endif
    @if($doc['notes'])<h2>{{ $tr('notes') }}</h2><p>{!! nl2br(e($doc['notes'])) !!}</p>@endif

    <h2 id="raspuns">{{ $p('respond_title') }}</h2>
    <div class="box"><strong>{{ $p('not_signing') }}</strong></div>
    @if($offer->client_response)
        <p class="mut">{{ $p('already') }}: <strong>{{ $offer->client_response === R::INTERESTED ? $p('interested') : $p('changes') }}</strong> ({{ D::date($offer->client_responded_at?->timezone(config('podreg.display_timezone'))->toDateString(), $l) }})</p>
    @endif
    <form method="post" action="{{ route('crm.offer.public.respond', ['token' => $token]) }}">
        @csrf
        <label for="message" class="lbl">{{ $p('message_label') }}</label>
        <textarea id="message" name="message" maxlength="4000" placeholder="{{ $p('message_placeholder') }}">{{ old('message') }}</textarea>
        @error('message')<div class="err" role="alert">{{ $message }}</div>@enderror
        <div class="actions">
            <button class="btn" type="submit" name="response" value="{{ R::INTERESTED }}">{{ $p('interested') }}</button>
            <button class="btn alt" type="submit" name="response" value="{{ R::CHANGES }}">{{ $p('changes') }}</button>
        </div>
    </form>
    <p class="mut" style="margin-top:18px">{{ $tr('not_contract') }}</p>
@endsection
