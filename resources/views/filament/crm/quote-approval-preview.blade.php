@php
    use App\Domain\Offers\OfferDocumentData as D;
    $l = $offer->locale ?: 'ro';
    $doc = app(D::class)->for($offer);
    $rows = collect(D::summaryRows($doc))->whereIn('key', ['net', 'vat', 'total'])->values();
    $subjectKey = ['technical_study' => 'offers.mail.subject_study', 'quick_quote' => 'offers.mail.subject_quick'][$offer->type] ?? 'offers.mail.subject';
@endphp
@include('filament.crm._styles')
<div class="crm" style="display:grid;gap:.9rem">
    <div>
        <a class="crm-btn" href="{{ route('crm.files.offer.preview', $offer) }}" target="_blank" rel="noopener">Deschide PDF-ul devizului (pagină nouă)</a>
        <span class="crm-mut">Exact acest document va fi atașat.</span>
    </div>
    <div class="crm-card">
        <h3>E-mailul către client <span class="crm-pill">{{ strtoupper($l) }}</span></h3>
        <dl class="crm-dl">
            <dt>Către</dt><dd>{{ $offer->lead?->email ?: '—' }}</dd>
            <dt>Subiect</dt><dd class="crm-strong">{{ trans($subjectKey, ['number' => $offer->number], $l) }}</dd>
            <dt>Atașament</dt><dd>PDF — {{ $offer->number }} v{{ $offer->version_no }}</dd>
        </dl>
        <div style="border-top:1px solid var(--c-line);margin-top:.7rem;padding-top:.7rem;display:grid;gap:.45rem">
            <p>{{ trans('offers.mail.greeting', ['name' => $offer->lead?->name ?? ''], $l) }}</p>
            <p>{{ trans('offers.mail.intro', ['number' => $doc['number'], 'version' => $doc['version_no'], 'title' => $doc['title']], $l) }}</p>
            <table class="crm-table" style="max-width:24rem">
                @foreach($rows as $r)<tr><td class="{{ $r['key'] === 'total' ? 'crm-strong' : '' }}">{{ $r['label'] }}</td><td class="r {{ $r['key'] === 'total' ? 'crm-strong' : '' }}">{{ D::money($r['minor'], $doc['currency'], $l) }}</td></tr>@endforeach
            </table>
            @unless($rows->contains('key', 'vat'))<p class="crm-mut">{{ D::vatNote($doc) }}</p>@endunless
            @if($doc['valid_until'])<p>{{ trans('offers.mail.valid', ['date' => D::date($doc['valid_until'], $l)], $l) }}</p>@endif
            @if($doc['type'] === 'quick_quote')<p>{{ trans('offers.doc.orientative', [], $l) }}</p>@endif
            <p class="crm-mut">[{{ trans('offers.mail.link_cta', [], $l) }}] — linkul privat se generează în momentul aprobării.</p>
            <p class="crm-strong">{{ trans('offers.mail.not_contract', [], $l) }}</p>
        </div>
    </div>
</div>
