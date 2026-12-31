@php
    use App\Filament\Resources\Crm\Support\Crm;
    use App\Filament\Resources\Crm\Offers\OfferResource;
    use App\Filament\Resources\Crm\Leads\LeadResource;
    use App\Domain\Offers\OfferEditor;
    use App\Domain\Offers\OfferBuilder;
    use App\Domain\Offers\OfferDocumentData as D;
    $cur = $doc['currency'];
    $m = fn (?int $v) => $v === null ? '—' : D::money($v, $cur, 'ro');
    $statusPill = ['accepted' => 'is-green', 'sent' => 'is-blue', 'rejected' => 'is-red', 'expired' => 'is-amber'];
    $import = $offer->meta['import'] ?? null;
    $fieldLabels = ['description' => 'descriere', 'unit' => 'UM', 'qty' => 'cantitate', 'unit_price_minor' => 'preț unitar', 'line_total_minor' => 'valoare', 'is_optional' => 'opțional', 'counted' => 'inclus în total', 'chapter' => 'capitol'];
    $totalLabels = ['currency' => 'Monedă', 'vat_mode' => 'Regim TVA', 'vat_rate_bp' => 'Cotă TVA', 'subtotal_minor' => 'Subtotal', 'discount_minor' => 'Discount', 'transport_minor' => 'Transport', 'assembly_minor' => 'Montaj', 'vat_minor' => 'TVA', 'total_minor' => 'Total'];
    $fmtTotal = function (string $k, $v) use ($diff) {
        if ($v === null) return '—';
        if ($k === 'vat_mode') return OfferEditor::VAT_MODES[$v] ?? $v;
        if ($k === 'vat_rate_bp') return D::vatPercent($v, 'ro');
        if ($k === 'currency') return $v;
        return number_format($v / 100, 2, ',', '.');
    };
@endphp
<x-filament-panels::page>
    @include('filament.crm._styles')
    <div class="crm">
        @if(\App\Domain\Offers\QuoteApproval::isPending($offer))
            <div class="crm-warn" style="margin-bottom:1rem"><strong>Așteaptă aprobarea trimiterii.</strong> Deviz pregătit automat din estimarea cererii (clientul a ales „Trimite-mi devizul”), acum {{ $offer->approval_requested_at?->diffForHumans(null, true) }}. Clientul nu a primit nimic. Verifică cifrele, apoi „Aprob trimiterea”, „Modifică înainte de trimitere” sau „Nu trimite”.</div>
        @elseif($offer->approval_status === 'declined' && $offer->status === 'draft')
            <div class="crm-alert" style="margin-bottom:1rem"><strong>Decizie: nu se trimite.</strong> {{ $offer->approval_note }} ({{ Crm::dt($offer->approval_decided_at) }})</div>
        @endif
        @if($offer->isLocked())
            <div class="crm-warn" style="margin-bottom:1rem"><strong>Versiune blocată.</strong> A fost trimisă la {{ Crm::dt($offer->sent_at) }} și nu mai poate fi modificată. Pentru schimbări, creează o „Versiune nouă”.</div>
        @endif
        @if($import && ! empty($import['needs_validation']))
            <div class="crm-alert" style="margin-bottom:1rem" role="alert"><strong>Linii importate „de validat”.</strong> Oferta nu poate fi trimisă până când un om confirmă liniile („Am verificat liniile importate”).</div>
        @endif
        @if($import && ! empty($import['issues']))
            <div class="crm-warn" style="margin-bottom:1rem"><strong>{{ count($import['issues']) }} diferențe semnalate la import — necorectate automat:</strong>
                <ul style="margin:.3rem 0 0 1.1rem;list-style:disc">@foreach(array_slice($import['issues'], 0, 12) as $i)<li>{{ is_array($i) ? ($i['message'] ?? json_encode($i, JSON_UNESCAPED_UNICODE)) : $i }}</li>@endforeach</ul>
            </div>
        @endif
        @if($offer->type === 'technical_study' && ! $studyPolicy['confirmed'])
            <div class="crm-warn" style="margin-bottom:1rem"><strong>Politica taxei de studiu este „de confirmat”.</strong> Oferta poate fi pregătită, dar trimiterea este blocată până la confirmarea din Setări CRM.</div>
        @endif

        <div class="crm-grid">
            <div class="crm-col">
                <section class="crm-card">
                    <h3>Detaliu financiar <span><span class="crm-pill {{ $statusPill[$offer->status] ?? '' }}">{{ OfferEditor::STATUSES[$offer->status] ?? $offer->status }}</span> <span class="crm-pill">{{ OfferBuilder::TYPES[$offer->type] ?? $offer->type }}</span> <span class="crm-pill">{{ strtoupper($offer->locale) }}</span></span></h3>
                    @if(empty($doc['chapters']))<p class="crm-mut">Oferta nu are încă nicio linie. Apasă „Editează” și adaugă linii manual sau din nomenclator.</p>@else
                    <div class="crm-scroll"><table class="crm-table">
                        <thead><tr><th>#</th><th>Cod</th><th>Descriere</th><th>UM</th><th class="r">Cantitate</th><th class="r">Preț unitar</th><th class="r">Valoare ({{ $cur }})</th></tr></thead>
                        <tbody>
                        @foreach($doc['chapters'] as $ch)
                            @if($ch['title'])<tr><td colspan="6" class="crm-strong">{{ $ch['title'] }}</td><td class="r crm-strong">{{ number_format($ch['total_minor'] / 100, 2, ',', '.') }}</td></tr>@endif
                            @foreach($ch['lines'] as $l)
                                <tr>
                                    <td>{{ $l['pos'] }}</td><td style="white-space:nowrap">{{ $l['code'] }}</td>
                                    <td>{{ $l['description'] }}@if($l['is_optional']) <span class="crm-pill {{ $l['counted'] ? 'is-green' : 'is-amber' }}">{{ $l['counted'] ? 'opțional — inclus' : 'opțional — neinclus în total' }}</span>@endif</td>
                                    <td>{{ $l['unit'] }}</td><td class="r">{{ D::qtyDisplay($l['qty'], 'ro') }}</td>
                                    <td class="r">{{ number_format($l['unit_price_minor'] / 100, 2, ',', '.') }}</td>
                                    <td class="r {{ $l['counted'] ? '' : 'crm-mut' }}">{{ number_format($l['line_total_minor'] / 100, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table></div>
                    <table class="crm-table" style="margin-top:.8rem;max-width:26rem;margin-left:auto">
                        @foreach($rows as $r)<tr><td class="{{ $r['strong'] ? 'crm-strong' : '' }}">{{ $r['label'] }}</td><td class="r {{ $r['strong'] ? 'crm-strong' : '' }}">{{ $m($r['minor']) }}</td></tr>@endforeach
                    </table>
                    <p class="crm-mut" style="text-align:right;margin-top:.3rem">{{ $vatNote }} <em>(etichetele din document apar în limba ofertei)</em></p>
                    @endif
                </section>

                @if($canCost && $cost)
                <section class="crm-card" data-internal="cost">
                    <h3>Cost intern și marjă <span class="crm-pill is-amber">intern — nu apare în niciun document pentru client</span></h3>
                    <dl class="crm-dl" style="max-width:26rem">
                        <dt>Venit (linii cu cost)</dt><dd>{{ $m($cost['revenue_minor']) }}</dd>
                        <dt>Cost intern</dt><dd>{{ $m($cost['cost_minor']) }}</dd>
                        <dt>Marjă</dt><dd class="crm-strong">{{ $m($cost['margin_minor']) }}@if($cost['margin_bp'] !== null) ({{ D::vatPercent($cost['margin_bp'], 'ro') }})@endif</dd>
                    </dl>
                    @if($cost['uncosted_lines'])<p class="crm-amber" style="margin-top:.4rem">{{ $cost['uncosted_lines'] }} linii fără cost introdus — nu intră în calculul marjei.</p>@endif
                    <details style="margin-top:.6rem"><summary class="crm-link" style="cursor:pointer">Cost pe linii</summary>
                        <div class="crm-scroll"><table class="crm-table">
                            <thead><tr><th>Cod</th><th>Descriere</th><th class="r">Cantitate</th><th class="r">Preț</th><th class="r">Cost / UM</th></tr></thead>
                            <tbody>@foreach($costLines as $l)<tr><td>{{ $l['code'] }}</td><td>{{ \Illuminate\Support\Str::limit($l['description'], 70) }}@unless($l['counted']) <span class="crm-mut">(neinclus)</span>@endunless</td><td class="r">{{ D::qtyDisplay($l['qty'], 'ro') }}</td><td class="r">{{ number_format($l['price'] / 100, 2, ',', '.') }}</td><td class="r">{{ $l['cost'] === null ? '—' : number_format($l['cost'] / 100, 2, ',', '.') }}</td></tr>@endforeach</tbody>
                        </table></div>
                    </details>
                </section>
                @endif

                @if($diff)
                <section class="crm-card">
                    <h3>Comparație v{{ $diff['from']['version_no'] }} → v{{ $diff['to']['version_no'] }} <a class="crm-btn" href="{{ OfferResource::getUrl('view', ['record' => $offer]) }}">Închide comparația</a></h3>
                    <table class="crm-table" style="max-width:34rem">
                        <thead><tr><th></th><th class="r">v{{ $diff['from']['version_no'] }}</th><th class="r">v{{ $diff['to']['version_no'] }}</th></tr></thead>
                        @foreach($diff['totals'] as $k => $t)<tr class="{{ $t['changed'] ? 'is-chg' : '' }}"><td>{{ $totalLabels[$k] ?? $k }}</td><td class="r">{{ $fmtTotal($k, $t['from']) }}</td><td class="r">{{ $fmtTotal($k, $t['to']) }}</td></tr>@endforeach
                    </table>
                    <div class="crm-scroll" style="margin-top:.8rem"><table class="crm-table">
                        <thead><tr><th>Modificare</th><th>Linie</th><th class="r">Cantitate</th><th class="r">Preț unitar</th><th class="r">Valoare</th></tr></thead>
                        <tbody>
                        @foreach($diff['lines'] as $l)
                            @continue($l['change'] === 'same')
                            @php $a = $l['from']; $b = $l['to']; $x = $b ?? $a; @endphp
                            <tr class="{{ ['added' => 'is-add', 'removed' => 'is-del', 'changed' => 'is-chg'][$l['change']] }}">
                                <td>{{ ['added' => 'Adăugată', 'removed' => 'Eliminată', 'changed' => 'Modificată'][$l['change']] }}@if($l['fields'])<div class="crm-mut">{{ implode(', ', array_map(fn ($f) => $fieldLabels[$f] ?? $f, $l['fields'])) }}</div>@endif</td>
                                <td>{{ trim(($x['code'] ?? '').' '.\Illuminate\Support\Str::limit($x['description'], 80)) }}</td>
                                @foreach(['qty', 'unit_price_minor', 'line_total_minor'] as $f)
                                    @php $fa = $a[$f] ?? null; $fb = $b[$f] ?? null; $show = fn ($v) => $v === null ? '—' : ($f === 'qty' ? D::qtyDisplay($v, 'ro') : number_format($v / 100, 2, ',', '.')); @endphp
                                    <td class="r">@if($l['change'] === 'changed' && $fa !== $fb){{ $show($fa) }} → <strong>{{ $show($fb) }}</strong>@else{{ $show($fb ?? $fa) }}@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @if(collect($diff['lines'])->every(fn ($l) => $l['change'] === 'same'))<tr><td colspan="5" class="crm-mut">Liniile sunt identice.</td></tr>@endif
                        </tbody>
                    </table></div>
                    @php $secChanges = collect($diff['sections'])->where('change', '!=', 'same'); @endphp
                    @if($secChanges->isNotEmpty())<p style="margin-top:.6rem">Secțiuni de text modificate: {{ $secChanges->map(fn ($s) => ($s['to']['title'] ?? $s['from']['title'] ?? '').' ('.['added' => 'adăugată', 'removed' => 'eliminată', 'changed' => 'modificată'][$s['change']].')')->implode('; ') }}</p>@endif
                </section>
                @endif

                <section class="crm-card">
                    <h3>Document <span><a class="crm-link" href="{{ route('crm.files.offer.preview', $offer) }}" target="_blank" rel="noopener">Deschide PDF-ul în pagină nouă</a></span></h3>
                    <p class="crm-mut" style="margin-bottom:.5rem">Secțiuni: @foreach(array_merge($doc['sections_before'], $doc['sections_after']) as $s){{ $s['title'] }}@if(! $loop->last) · @endif @endforeach</p>
                    <iframe src="{{ route('crm.files.offer.preview', $offer) }}#view=FitH" title="Previzualizare PDF ofertă" style="width:100%;height:46rem;border:1px solid var(--c-line);border-radius:.5rem;background:#fff" loading="lazy"></iframe>
                </section>
            </div>

            <div class="crm-col">
                <section class="crm-card">
                    <h3>Client și cerere</h3>
                    <dl class="crm-dl">
                        <dt>Client</dt><dd class="crm-strong">{{ $offer->lead?->name ?? '—' }}</dd>
                        <dt>Cerere</dt><dd>@if($offer->lead)<a class="crm-link" href="{{ LeadResource::getUrl('view', ['record' => $offer->lead]) }}">{{ $offer->lead->reference }}</a> · {{ Crm::statusLabel($offer->lead->status) }}@else — @endif</dd>
                        <dt>E-mail</dt><dd>{{ $offer->lead?->email ?: '—' }}</dd>
                        <dt>Model</dt><dd>{{ $doc['model'] ?: '—' }}</dd>
                        <dt>Valabilă până la</dt><dd>{{ $offer->valid_until?->format('d.m.Y') ?? '—' }}</dd>
                        <dt>Responsabil</dt><dd>{{ $offer->lead?->assignee?->name ?? 'fără responsabil' }}</dd>
                    </dl>
                </section>

                <section class="crm-card">
                    <h3>Trimitere și link privat</h3>
                    <dl class="crm-dl">
                        <dt>Trimisă</dt><dd>{{ Crm::dt($offer->sent_at) }}</dd>
                        <dt>Link privat</dt><dd>@if(! $offer->public_token_hash)neemis @elseif($offer->public_token_revoked_at)<span class="crm-red">revocat la {{ Crm::dt($offer->public_token_revoked_at) }}</span>@elseif($offer->public_token_expires_at?->isPast())<span class="crm-amber">expirat la {{ Crm::dt($offer->public_token_expires_at) }}</span>@else activ până la {{ Crm::dt($offer->public_token_expires_at) }}@endif</dd>
                        <dt>Răspuns client</dt><dd>@if($offer->client_response)<span class="crm-pill {{ $offer->client_response === 'interested' ? 'is-green' : 'is-amber' }}">{{ $offer->client_response === 'interested' ? 'Sunt interesat' : 'Cere modificări' }}</span> {{ Crm::dt($offer->client_responded_at) }}@else — @endif</dd>
                    </dl>
                    @if($offer->client_response_note)<p class="crm-pre" style="margin-top:.4rem">„{{ $offer->client_response_note }}”</p>@endif
                    <p class="crm-mut" style="margin-top:.5rem">Linkul complet există doar în e-mailul către client; în baza de date se păstrează numai amprenta lui. Răspunsul clientului nu este o semnătură de contract.</p>
                    @if($emails->isNotEmpty())
                        <ul class="crm-list" style="margin-top:.5rem">@foreach($emails as $e)
                            <li><div>{{ $e->recipient }} <span class="crm-pill {{ ['sent' => 'is-green', 'failed' => 'is-amber', 'dead' => 'is-red'][$e->status] ?? '' }}">{{ Crm::OUTBOX_STATUSES[$e->status] ?? $e->status }}</span>
                                <div class="crm-mut">{{ Crm::dt($e->sent_at ?? $e->created_at) }}</div>@if($e->last_error && $e->status !== 'sent')<div class="crm-red" style="font-size:.78rem">{{ \Illuminate\Support\Str::limit($e->last_error, 140) }}</div>@endif</div></li>
                        @endforeach</ul>
                    @endif
                </section>

                <section class="crm-card">
                    <h3>Versiuni <span class="crm-count">{{ $versions->count() }}</span></h3>
                    <ul class="crm-list">@foreach($versions as $v)
                        <li><div>@if($v->id === $offer->id)<span class="crm-strong">v{{ $v->version_no }} (aceasta)</span>@else<a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $v]) }}">v{{ $v->version_no }}</a>@endif
                            <span class="crm-pill {{ $statusPill[$v->status] ?? '' }}">{{ OfferEditor::STATUSES[$v->status] ?? $v->status }}</span>
                            <div class="crm-mut">{{ D::money($v->total_minor, $v->currency, 'ro') }} · {{ $v->sent_at ? 'trimisă '.Crm::dt($v->sent_at, 'd.m.Y') : 'netrimisă' }}</div></div>
                            @if($v->id !== $offer->id)<a class="crm-btn" href="{{ OfferResource::getUrl('view', ['record' => $offer, 'compare' => $v->id]) }}">Compară</a>@endif</li>
                    @endforeach</ul>
                </section>

                @if($credit)
                <section class="crm-card">
                    <h3>Taxă de studiu</h3>
                    <dl class="crm-dl">
                        <dt>Sumă</dt><dd class="crm-strong">{{ money($credit->amount_minor, $credit->currency, 'ro') }}</dd>
                        <dt>Stare</dt><dd>{{ ['pending_payment' => 'Așteaptă acceptarea și plata', 'available' => 'Plătită și verificată — deductibilă', 'applied' => 'Dedusă', 'needs_review' => 'Revizuire manuală', 'cancelled' => 'Anulată'][$credit->status] ?? $credit->status }}</dd>
                        <dt>Acceptată</dt><dd>{{ Crm::dt($credit->accepted_at) }}</dd>
                        <dt>Plată verificată</dt><dd>{{ Crm::dt($credit->paid_verified_at) }}@if($credit->payment_note) — {{ $credit->payment_note }}@endif</dd>
                        @if($credit->applied_at)<dt>Dedusă</dt><dd>{{ Crm::dt($credit->applied_at) }} · {{ money($credit->applied_minor, $credit->contract?->currency ?? $credit->currency, 'ro') }} pe {{ $credit->contract?->number }}</dd>@endif
                    </dl>
                    @if($credit->review_note)<p class="crm-amber" style="margin-top:.4rem">{{ $credit->review_note }}</p>@endif
                    <p class="crm-mut" style="margin-top:.4rem">Se deduce o singură dată, în limita avansului contractului. Este separată de avansul unei case Tiny.</p>
                </section>
                @endif

                <section class="crm-card">
                    <h3>Contracte <span class="crm-count">{{ $contracts->count() }}</span></h3>
                    @if($contracts->isEmpty())<p class="crm-mut">@if($offer->status === 'accepted')Folosește „Generează contract”.@else Contractul se generează numai dintr-o versiune acceptată.@endif</p>@else
                    <ul class="crm-list">@foreach($contracts as $ct)
                        <li wire:key="ct-{{ $ct->id }}"><div><span class="crm-strong">{{ $ct->number }}</span> <span class="crm-pill {{ $ct->status === 'signed' ? 'is-green' : '' }}">{{ ['draft' => 'Ciornă', 'generated' => 'Generat', 'signed' => 'Semnat', 'cancelled' => 'Anulat'][$ct->status] ?? $ct->status }}</span>
                            <div class="crm-mut">avans {{ money($ct->advance_minor, $ct->currency, 'ro') }}@if($ct->study_fee_deducted_minor) · taxă de studiu dedusă {{ money($ct->study_fee_deducted_minor, $ct->currency, 'ro') }} · de plată {{ money($ct->advanceBalanceMinor(), $ct->currency, 'ro') }}@endif</div>
                            @foreach((array) $ct->warnings as $w)<div class="crm-amber" style="font-size:.78rem">⚠ {{ $w }}</div>@endforeach
                            <div style="margin-top:.3rem">@if($ct->document_path)<a class="crm-link" href="{{ route('crm.files.contract', [$ct, 'document']) }}">Descarcă DOCX</a>@endif @if($ct->signed_path) · <a class="crm-link" href="{{ route('crm.files.contract', [$ct, 'semnat']) }}">PDF semnat</a>@endif</div></div>
                            @if($canEdit && $leadCredit && ! $ct->study_fee_deducted_minor && $ct->status !== 'cancelled')<button type="button" class="crm-btn" wire:click="applyStudyFee({{ $ct->id }})" wire:confirm="Deduci taxa de studiu din avansul acestui contract? Operațiunea se face o singură dată.">Deduce taxa de studiu</button>@endif</li>
                    @endforeach</ul>@endif
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
