{{-- Devizul rapid, randat pe server din QuoteResult::toPublicArray(). Aceeași structură o reface JS-ul (configurator.js) după /api/quote. --}}
@use('App\View\ItemPresenter')
@php $money = $quote['visibility'] === 'public'; @endphp
<table class="breakdown">
    <caption>{{ count($quote['input']['option_ids'] ?? []) ? __('Configurația ta') : __('Configurația standard') }}</caption>
    <tbody>
    @foreach($quote['lines'] as $line)
        <tr>
            <th scope="row">{{ $line['label'] }}
                @if($line['kind'] === 'package')<span class="tag">{{ __('Pachet') }}</span>
                @elseif($line['kind'] === 'included')<span class="tag">{{ __('Inclus în pachet') }}</span>
                @elseif($line['kind'] === 'optional')<span class="tag">{{ __('Opțional, bifat') }}</span>@endif
            </th>
            <td>
                @if($line['kind'] === 'quote_required')<span class="needs-offer">{{ __('Necesită ofertă') }}</span>
                @elseif($line['kind'] === 'included'){{ __('inclus') }}
                @elseif($money && $line['amount'])@if($line['note'] === 'from'){{ __('de la') }} @endif{{ $line['amount'] }}
                @else{{ __('pe e-mail') }}@endif
            </td>
        </tr>
    @endforeach
    </tbody>
    @if($money && $quote['known'])
        <tfoot><tr><th scope="row">{{ $quote['requires_offer'] ? __('Total cunoscut') : __('Total orientativ') }}</th><td>@if($quote['is_from']){{ __('de la') }} @endif{{ $quote['known'] }}</td></tr></tfoot>
    @endif
</table>
<ul class="small muted stack" style="list-style:none;padding:0;margin-top:.75rem">
    @if($money && $quote['known'])<li>{{ ItemPresenter::vatLabel($quote['vat_mode']) }}@if($quote['delivery_terms']) · {{ $quote['delivery_terms'] }}@endif</li>@endif
    @if(! $money && $quote['visibility'] === 'email_only')<li>{{ __('Pentru acest model trimitem suma doar prin e-mail, împreună cu ce include.') }}</li>@endif
    @if($quote['blocked_reason'])<li>{{ __('Pentru acest model prețul se stabilește prin ofertă, după ce vedem ce îți dorești.') }}</li>@endif
    @if($quote['requires_offer'] && ! $quote['blocked_reason'])<li>{{ __('Suma nu include elementele marcate „Necesită ofertă”. Pe acelea le calculăm separat, fără estimări proporționale.') }}</li>@endif
    @foreach($quote['conditions'] as $c)<li>{{ $c }}</li>@endforeach
    @if($quote['valid_until'])<li>{{ __('Preț valabil până la :date.', ['date' => $quote['valid_until']]) }}</li>@endif
    <li>{{ __('Deviz orientativ, nu ofertă fermă.') }}</li>
</ul>
