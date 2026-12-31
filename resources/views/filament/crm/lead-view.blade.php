@php
    use App\Filament\Resources\Crm\Support\Crm;
    use App\Filament\Resources\Crm\Offers\OfferResource;
    use App\Filament\Resources\Crm\Leads\LeadResource;
    use App\Domain\Crm\LeadPipeline;
    use App\Domain\Offers\OfferEditor;
    use App\Domain\Offers\OfferBuilder;
    $stage = \App\Enums\ProjectStage::tryFrom((string) $lead->project_stage)?->label() ?? $lead->project_stage;
    $prio = $lead->effectivePriority();
    $pillFor = ['priority' => 'is-red', 'explore' => 'is-blue'];
    $outboxPill = ['sent' => 'is-green', 'failed' => 'is-amber', 'dead' => 'is-red'];
    $consent = fn ($c) => $c ? 'Da — '.\Illuminate\Support\Carbon::parse($c['at'])->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i').(! empty($c['version']) ? ' (v. '.$c['version'].')' : '') : 'Nu';
@endphp
<x-filament-panels::page>
    @include('filament.crm._styles')
    <div class="crm">
        @if($lead->quarantine)
            <div class="crm-warn" style="margin-bottom:1rem"><strong>Carantină spam.</strong> Cererea a fost reținută automat: nu s-a trimis nicio notificare. Verific-o și alege „Nu e spam” sau „Șterge (spam)”.</div>
        @endif
        @if(! $lead->assigned_to)
            <div class="crm-alert" style="margin-bottom:1rem" role="alert">Cererea nu are responsabil. Alege unul din „Mai multe → Responsabil”.</div>
        @endif

        @if($pendingQuote)
            <div class="crm-warn" style="margin-bottom:1rem"><strong>Deviz de aprobat.</strong> Clientul a cerut devizul pe e-mail; {{ $pendingQuote->number }} ({{ $pendingQuote->money('total')->format('ro', true) }}) a fost pregătit automat acum {{ $pendingQuote->approval_requested_at?->diffForHumans(null, true) }} și <strong>nu a fost trimis</strong>. Folosește „Aprob trimiterea”, „Modifică înainte de trimitere” sau „Nu trimite”.</div>
        @elseif($quoteBlocker)
            <div class="crm-warn" style="margin-bottom:1rem"><strong>Clientul a cerut devizul pe e-mail,</strong> dar nu s-a pregătit unul automat: {{ $quoteBlocker }}. Pregătește oferta cu „Creează deviz”.</div>
        @endif

        <div class="crm-grid">
            <div class="crm-col">
                <section class="crm-card">
                    <h3>Cererea
                        <span>
                            <span class="crm-pill">{{ Crm::statusLabel($lead->status) }}</span>
                            <span class="crm-pill {{ $pillFor[$prio] ?? '' }}">{{ Crm::priority($prio) }}@if($lead->priority_override) (corectat manual)@endif</span>
                            @if($lead->needs_human)<span class="crm-pill is-amber">cere om</span>@endif
                            @if($lead->intent)<span class="crm-pill is-green">{{ Crm::INTENTS[$lead->intent] ?? $lead->intent }}</span>@endif
                        </span>
                    </h3>
                    <dl class="crm-dl">
                        <dt>Model</dt><dd>{{ $lead->item?->t('title', 'ro') ?? '—' }}</dd>
                        <dt>Suprafață</dt><dd>{{ $lead->sqm ? rtrim(rtrim(number_format((float) $lead->sqm, 2, ',', ''), '0'), ',').' m²' : '—' }}</dd>
                        <dt>Stadiu</dt><dd>{{ $stage ?: '—' }}</dd>
                        <dt>Termen</dt><dd>{{ Crm::TIMELINES[$lead->timeline] ?? ($lead->timeline ?: '—') }}</dd>
                        <dt>Teren</dt><dd>{{ Crm::LAND[$lead->land_status] ?? ($lead->land_status ?: '—') }}</dd>
                        <dt>Niveluri / structură</dt><dd>{{ $lead->levels ?: '—' }} / {{ $lead->structure_type ?: '—' }}</dd>
                        <dt>Buget</dt><dd>@if($lead->budget_unknown)Încă nu știe @elseif($lead->budget_max_minor !== null || $lead->budget_min_minor !== null){{ money($lead->budget_min_minor, $lead->budget_currency, 'ro') }} – {{ money($lead->budget_max_minor, $lead->budget_currency, 'ro') }}@else — @endif</dd>
                        <dt>Estimare</dt><dd>@if($lead->estimate())<strong>{{ $lead->estimate()->format('ro') }}</strong> <span class="crm-mut">({{ ['excluded' => 'fără TVA', 'included' => 'TVA inclus'][$lead->quote?->vat_mode] ?? 'regim TVA de confirmat' }}; orientativ)</span>@elseif($lead->quote?->requires_offer)<span class="crm-amber">Necesită ofertă</span>@else — @endif</dd>
                        <dt>Acces / utilități</dt><dd>{{ $lead->access_notes ?: '—' }}@if($lead->utilities) · {{ implode(', ', array_map(fn ($k, $v) => is_string($k) ? "$k: ".(is_bool($v) ? ($v ? 'da' : 'nu') : $v) : $v, array_keys($lead->utilities), $lead->utilities)) }}@endif</dd>
                        <dt>Solicită discuție</dt><dd>{{ $lead->wants_call ? 'Da' : 'Nu' }}</dd>
                    </dl>
                    @if($lead->message)<p class="crm-mut" style="margin:.8rem 0 .2rem">Mesajul clientului</p><p class="crm-pre">{{ $lead->message }}</p>@endif
                    @if($lead->status->value === 'lost' && $lead->lost_reason)<p class="crm-red" style="margin-top:.6rem">Motivul pierderii: {{ $lead->lost_reason }}</p>@endif
                </section>

                <section class="crm-card">
                    <h3>Sarcini <span class="crm-count">{{ $tasks->where('status', 'open')->count() }} deschise</span></h3>
                    @if($tasks->isEmpty())<p class="crm-mut">Nicio sarcină. Adaugă una din butonul „Sarcină”.</p>@else
                    <ul class="crm-list">
                        @foreach($tasks as $t)
                            <li wire:key="task-{{ $t->id }}">
                                <div>
                                    <span class="{{ $t->status === 'done' ? 'crm-mut' : 'crm-strong' }}" @if($t->status === 'done') style="text-decoration:line-through" @endif>{{ $t->title }}</span>
                                    <div class="crm-mut">{{ LeadPipeline::TASK_TYPES[$t->type] ?? $t->type }} · {{ $t->user?->name ?? 'nealocat' }} ·
                                        <span class="{{ $t->status === 'open' && $t->due_at?->isPast() ? 'crm-red' : '' }}">termen {{ Crm::dt($t->due_at) }}</span></div>
                                </div>
                                @if($t->status === 'open' && $canEdit)<button type="button" class="crm-btn" wire:click="completeTask({{ $t->id }})">Finalizează</button>@endif
                            </li>
                        @endforeach
                    </ul>@endif
                </section>

                @if($canOffers)
                <section class="crm-card">
                    <h3>Oferte <span class="crm-count">{{ $offers->count() }}</span></h3>
                    @if($offers->isEmpty())<p class="crm-mut">Nicio ofertă. Folosește „Creează deviz”: datele clientului, modelul și estimarea se preiau automat.</p>@else
                    <div class="crm-scroll"><table class="crm-table">
                        <thead><tr><th>Număr</th><th>Tip</th><th>Status</th><th class="r">Total</th><th>Trimisă</th><th>Răspuns client</th></tr></thead>
                        <tbody>
                        @foreach($offers as $o)
                            <tr>
                                <td><a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }} v{{ $o->version_no }}</a></td>
                                <td>{{ OfferBuilder::TYPES[$o->type] ?? $o->type }}</td>
                                <td><span class="crm-pill {{ ['accepted' => 'is-green', 'sent' => 'is-blue', 'rejected' => 'is-red'][$o->status] ?? '' }}">{{ OfferEditor::STATUSES[$o->status] ?? $o->status }}</span>@if($o->status === 'draft' && $o->approval_status) <span class="crm-pill {{ $o->approval_status === 'pending' ? 'is-amber' : 'is-red' }}">{{ \App\Domain\Offers\QuoteApproval::LABELS[$o->approval_status] ?? '' }}</span>@endif</td>
                                <td class="r">{{ $o->money('total')->format('ro', true) }}</td>
                                <td>{{ Crm::dt($o->sent_at) }}</td>
                                <td>{{ ['interested' => 'Interesat', 'changes_requested' => 'Cere modificări'][$o->client_response] ?? '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>@endif
                    @foreach($credits as $c)
                        <p style="margin:.7rem 0 0"><span class="crm-pill {{ ['applied' => 'is-green', 'needs_review' => 'is-red', 'available' => 'is-blue'][$c->status] ?? 'is-amber' }}">Taxă de studiu {{ money($c->amount_minor, $c->currency, 'ro') }}</span>
                            {{ ['pending_payment' => 'așteaptă acceptarea și verificarea plății', 'available' => 'plată verificată — deductibilă o singură dată din avansul contractului', 'applied' => 'dedusă pe contractul '.($c->contract?->number ?? '—').' la '.Crm::dt($c->applied_at, 'd.m.Y').' ('.money($c->applied_minor, $c->contract?->currency ?? $c->currency, 'ro').')', 'needs_review' => 'revizuire manuală: '.$c->review_note, 'cancelled' => 'anulată'][$c->status] ?? $c->status }}</p>
                    @endforeach
                    @if($contracts->isNotEmpty())
                        <p class="crm-mut" style="margin:.8rem 0 .2rem">Contracte</p>
                        <ul class="crm-list">@foreach($contracts as $ct)
                            <li><div><span class="crm-strong">{{ $ct->number }}</span> <span class="crm-pill {{ $ct->status === 'signed' ? 'is-green' : '' }}">{{ ['draft' => 'Ciornă', 'generated' => 'Generat', 'signed' => 'Semnat', 'cancelled' => 'Anulat'][$ct->status] ?? $ct->status }}</span>
                                <div class="crm-mut">Total {{ money($ct->total_minor, $ct->currency, 'ro') }} · avans {{ money($ct->advance_minor, $ct->currency, 'ro') }}@if($ct->study_fee_deducted_minor) · taxă de studiu dedusă {{ money($ct->study_fee_deducted_minor, $ct->currency, 'ro') }}@endif</div></div>
                                <span>@if($ct->document_path)<a class="crm-link" href="{{ route('crm.files.contract', [$ct, 'document']) }}">DOCX</a>@endif @if($ct->signed_path) · <a class="crm-link" href="{{ route('crm.files.contract', [$ct, 'semnat']) }}">PDF semnat</a>@endif</span></li>
                        @endforeach</ul>
                    @endif
                </section>
                @endif

                @if($order)
                <section class="crm-card">
                    <h3>Comandă</h3>
                    <dl class="crm-dl">
                        <dt>Număr</dt><dd>{{ $order->number ?? $order->reference ?? ('#'.$order->id) }}</dd>
                        <dt>Stare plată</dt><dd>{{ $order->financial_status ?? '—' }}</dd>
                        <dt>Stare livrare</dt><dd>{{ $order->fulfillment_status ?? '—' }}</dd>
                        @if(isset($order->total_minor, $order->currency))<dt>Total</dt><dd>{{ money($order->total_minor, $order->currency, 'ro') }} · încasat confirmat {{ money($order->paid_minor ?? 0, $order->currency, 'ro') }}</dd>@endif
                    </dl>
                </section>
                @endif

                <section class="crm-card">
                    <h3>Note <span class="crm-count">{{ $notes->count() }}</span></h3>
                    @if($notes->isEmpty())<p class="crm-mut">Nicio notă.</p>@else
                    <ul class="crm-list">@foreach($notes as $n)
                        <li><div><p class="crm-pre">{{ $n->note }}</p><div class="crm-mut">{{ $n->user?->name ?? 'sistem' }} · {{ Crm::dt($n->created_at) }}</div></div></li>
                    @endforeach</ul>@endif
                </section>

                <section class="crm-card">
                    <h3>Cronologie <span class="crm-count">{{ $activities->count() }} evenimente</span></h3>
                    <ol class="crm-timeline">
                        @foreach($activities as $a)
                            <li><div>{{ $a->description }}</div><div class="crm-mut">{{ Crm::dt($a->created_at) }} · {{ $a->user?->name ?? 'sistem' }}</div></li>
                        @endforeach
                    </ol>
                </section>
            </div>

            <div class="crm-col">
                <section class="crm-card">
                    <h3>Client</h3>
                    <dl class="crm-dl">
                        <dt>Nume</dt><dd class="crm-strong">{{ $lead->name }}</dd>
                        <dt>Telefon</dt><dd>@if($lead->phone)<a class="crm-link" href="tel:{{ preg_replace('/[^\d+]/', '', $lead->phone) }}">{{ $lead->phone }}</a>@else — @endif</dd>
                        <dt>E-mail</dt><dd>@if($lead->email)<a class="crm-link" href="mailto:{{ $lead->email }}">{{ $lead->email }}</a>@else — @endif</dd>
                        <dt>Canal preferat</dt><dd>{{ Crm::CHANNELS[$lead->preferred_channel] ?? '—' }}</dd>
                        <dt>Localitate</dt><dd>{{ $lead->location ?: '—' }}@if($lead->country), {{ $lead->country }}@endif</dd>
                        <dt>Limbă</dt><dd>{{ Crm::LOCALES[$lead->locale] ?? $lead->locale }}</dd>
                        @if($lead->contact?->company_name)<dt>Firmă</dt><dd>{{ $lead->contact->company_name }}@if($lead->contact->company_tax_id) · {{ $lead->contact->company_tax_id }}@endif</dd>@endif
                    </dl>
                </section>

                <section class="crm-card">
                    <h3>Responsabil și următoarea acțiune</h3>
                    <dl class="crm-dl">
                        <dt>Responsabil</dt><dd class="{{ $lead->assigned_to ? '' : 'crm-red crm-strong' }}">{{ $lead->assignee?->name ?? 'fără responsabil' }}</dd>
                        <dt>Urmează</dt><dd>{{ $lead->next_action ?: '—' }}</dd>
                        <dt>Când</dt><dd class="{{ $lead->next_action_at?->isPast() ? 'crm-red' : '' }}">{{ Crm::dt($lead->next_action_at) }}</dd>
                        <dt>Primită</dt><dd>{{ Crm::dt($lead->created_at) }}</dd>
                        <dt>Primul răspuns</dt><dd>{{ Crm::dt($lead->first_response_at) }}</dd>
                    </dl>
                </section>

                <section class="crm-card">
                    <h3>Scor <span class="crm-count">{{ $lead->score ?? 0 }} puncte → {{ Crm::priority($lead->priority) }}</span></h3>
                    @if($lead->score_breakdown)
                        <ul class="crm-list">@foreach($lead->score_breakdown as $row)<li><span>{{ $row['why'] ?? '' }}</span><span class="crm-strong">+{{ $row['points'] ?? 0 }}</span></li>@endforeach</ul>
                    @else<p class="crm-mut">Niciun criteriu îndeplinit încă. Informațiile necunoscute sunt neutre — lipsa bugetului nu respinge cererea.</p>@endif
                    <p class="crm-mut" style="margin-top:.5rem">6–9 prioritar · 3–5 normal · 0–2 explorare.@if($lead->priority_override) Prioritatea afișată a fost corectată manual: <strong>{{ Crm::priority($lead->priority_override) }}</strong>.@endif</p>
                </section>

                <section class="crm-card">
                    <h3>Sursă și consimțăminte</h3>
                    <dl class="crm-dl">
                        <dt>Sursă</dt><dd>{{ Crm::source($lead->source) }}</dd>
                        <dt>Pagină</dt><dd>{{ $lead->page_url ?: '—' }}</dd>
                        @foreach(($lead->utm ?? []) as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach
                        <dt>Informare date</dt><dd>{{ $consent($lead->consents['privacy'] ?? null) }}</dd>
                        <dt>Acord marketing</dt><dd>{{ $consent($lead->consents['marketing'] ?? null) }}</dd>
                    </dl>
                </section>

                <section class="crm-card">
                    <h3>Fișiere <span class="crm-count">{{ $documents->count() }}</span></h3>
                    @if($documents->isEmpty())<p class="crm-mut">Niciun fișier. Fișierele se păstrează privat și se descarcă doar autentificat.</p>@else
                    <ul class="crm-list">@foreach($documents as $d)
                        <li><div><a class="crm-link" href="{{ route('crm.files.document', $d) }}">{{ $d->original_name }}</a>
                            <div class="crm-mut">{{ LeadPipeline::DOCUMENT_KINDS[$d->kind] ?? $d->kind }} · {{ number_format($d->file_size / 1024, 0, ',', '.') }} KB · {{ Crm::dt($d->created_at) }}</div></div></li>
                    @endforeach</ul>@endif
                </section>

                <section class="crm-card">
                    <h3>E-mailuri <span class="crm-count">{{ $emails->count() }}</span></h3>
                    @if($emails->isEmpty())<p class="crm-mut">Niciun e-mail în coadă pentru această cerere.</p>@else
                    <ul class="crm-list">@foreach($emails as $m)
                        <li><div><span class="crm-strong">{{ Crm::OUTBOX_TYPES[$m->type] ?? $m->type }}</span> <span class="crm-pill {{ $outboxPill[$m->status] ?? '' }}">{{ Crm::OUTBOX_STATUSES[$m->status] ?? $m->status }}</span>
                            <div class="crm-mut">{{ $m->recipient }} · {{ Crm::dt($m->sent_at ?? $m->created_at) }}@if($m->attempts) · {{ $m->attempts }} încercări @endif</div>
                            @if($m->last_error && $m->status !== 'sent')<div class="crm-red" style="font-size:.78rem">{{ \Illuminate\Support\Str::limit($m->last_error, 160) }}</div>@endif</div></li>
                    @endforeach</ul>@endif
                </section>

                <section class="crm-card">
                    <h3>Alte cereri ale aceluiași contact <span class="crm-count">{{ $related->count() }}</span></h3>
                    @if($related->isEmpty())<p class="crm-mut">Nu există alte cereri de la acest contact.</p>@else
                    <ul class="crm-list">@foreach($related as $r)
                        <li><div><a class="crm-link" href="{{ LeadResource::getUrl('view', ['record' => $r]) }}">{{ $r->reference }}</a> — {{ $r->item?->t('title', 'ro') ?? Crm::source($r->source) }}
                            <div class="crm-mut">{{ Crm::statusLabel($r->status) }} · {{ Crm::dt($r->created_at, 'd.m.Y') }}</div></div></li>
                    @endforeach</ul>@endif
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
