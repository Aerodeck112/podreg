@php
    use App\Filament\Resources\Crm\Support\Crm;
    use App\Filament\Resources\Crm\Leads\LeadResource;
    use App\Filament\Resources\Crm\Offers\OfferResource;
    use App\Filament\Resources\Crm\Outbox\OutboxResource;
    use App\Domain\Crm\LeadPipeline;
    $leadUrl = fn ($l) => LeadResource::getUrl('view', ['record' => $l]);
    $errors = $undeliveredCount + $unassignedCount;
@endphp
<x-filament-panels::page>
    @include('filament.crm._styles')
    <div class="crm" wire:poll.60s>
        <div class="crm-filters" style="margin-bottom:1rem">
            <label style="display:flex;align-items:center;gap:.4rem;color:inherit;font-size:.875rem"><input type="checkbox" wire:model.live="mine" style="min-width:0"> Doar ale mele</label>
            <span class="crm-mut">{{ now(config('podreg.display_timezone'))->translatedFormat('l, d.m.Y') }}</span>
        </div>

        @if($unassignedCount)<div class="crm-alert" style="margin-bottom:1rem" role="alert">{{ $unassignedCount }} {{ $unassignedCount === 1 ? 'cerere nu are' : 'cereri nu au' }} responsabil. <a class="crm-link" href="{{ LeadResource::getUrl('index', ['activeTab' => 'unassigned']) }}">Vezi lista</a></div>@endif
        @if($undeliveredCount)<div class="crm-alert" style="margin-bottom:1rem" role="alert">{{ $undeliveredCount }} {{ $undeliveredCount === 1 ? 'e-mail nu a putut fi trimis' : 'e-mailuri nu au putut fi trimise' }}. Cererile și ofertele sunt în siguranță. <a class="crm-link" href="{{ OutboxResource::getUrl() }}">Deschide „Netrimise”</a></div>@endif

        <div class="crm-cards" style="margin-bottom:1.25rem">
            <div class="crm-card"><div class="crm-kpi">{{ $newCount }}</div><div class="crm-kpi-label">Cereri noi</div></div>
            <div class="crm-card"><div class="crm-kpi {{ $tasks->count() ? 'crm-amber' : '' }}">{{ $tasks->count() + $nextActions->count() }}</div><div class="crm-kpi-label">Apeluri și sarcini scadente</div></div>
            <div class="crm-card"><div class="crm-kpi {{ $toApprove->count() ? 'crm-amber' : '' }}">{{ $toApprove->count() }}</div><div class="crm-kpi-label">Devize de aprobat</div></div>
            <div class="crm-card"><div class="crm-kpi">{{ $silentOffers->count() }}</div><div class="crm-kpi-label">Oferte fără răspuns de peste {{ $followDays }} zile</div></div>
            <div class="crm-card"><div class="crm-kpi">{{ $expiring->count() }}</div><div class="crm-kpi-label">Oferte care expiră în 7 zile</div></div>
            <div class="crm-card"><div class="crm-kpi {{ $errors ? 'crm-red' : '' }}">{{ $errors }}</div><div class="crm-kpi-label">Erori de rezolvat</div></div>
            @if($shop || $studyToVerify->count())<div class="crm-card"><div class="crm-kpi">{{ ($shop['proofs'] ?? 0) + ($shop['awaiting'] ?? 0) + $studyToVerify->count() }}</div><div class="crm-kpi-label">Plăți de verificat</div></div>@endif
        </div>

        <div class="crm-grid">
            <div class="crm-col">
                @if($toApprove->isNotEmpty())
                <section class="crm-card" style="border-color:rgb(252 211 77)">
                    <h3>Devize de aprobat <span class="crm-count">{{ $toApprove->count() }} — cele mai vechi primele</span></h3>
                    <p class="crm-mut" style="margin-bottom:.5rem">Clienții au cerut devizul pe e-mail. Devizele sunt pregătite, dar nu pleacă până nu le aprobă cineva.</p>
                    <ul class="crm-list">@foreach($toApprove as $o)
                        <li wire:key="ap-{{ $o->id }}"><div><a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }}</a> — {{ $o->lead?->name }} · <span class="crm-strong">{{ $o->money('total')->format('ro', true) }}</span>
                            <div class="crm-mut">{{ $o->lead?->item?->t('title', 'ro') ?? $o->title }} · {{ $o->lead?->email }} · <span class="{{ $o->approval_requested_at?->lt(now()->subDay()) ? 'crm-red' : 'crm-amber' }}">așteaptă de {{ $o->approval_requested_at?->diffForHumans(null, true) }}</span></div></div>
                            <a class="crm-btn" href="{{ OfferResource::getUrl('view', ['record' => $o]) }}">{{ $canSend ? 'Verifică și aprobă' : 'Deschide' }}</a></li>
                    @endforeach</ul>
                </section>
                @endif

                <section class="crm-card">
                    <h3>Cereri noi <span class="crm-count">{{ $newCount }}</span></h3>
                    @if($newLeads->isEmpty())<p class="crm-mut">Nicio cerere nouă. Bravo — totul e preluat.</p>@else
                    <ul class="crm-list">@foreach($newLeads as $l)
                        <li><div><a class="crm-link" href="{{ $leadUrl($l) }}">{{ $l->name }}</a> <span class="crm-pill {{ ['priority' => 'is-red', 'explore' => 'is-blue'][$l->effectivePriority()] ?? '' }}">{{ Crm::priority($l->effectivePriority()) }}</span>@if($l->needs_human) <span class="crm-pill is-amber">cere om</span>@endif
                            <div class="crm-mut">{{ $l->reference }} · {{ $l->item?->t('title', 'ro') ?? Crm::source($l->source) }} · {{ $l->phone ?: $l->email }} · {{ $l->assignee?->name ?? 'fără responsabil' }}</div></div>
                            <span class="crm-mut">{{ $l->created_at->diffForHumans() }}</span></li>
                    @endforeach</ul>@endif
                </section>

                <section class="crm-card">
                    <h3>Apeluri și sarcini scadente <span class="crm-count">{{ $tasks->count() }}</span></h3>
                    @if($tasks->isEmpty() && $nextActions->isEmpty())<p class="crm-mut">Nimic scadent astăzi.</p>@endif
                    <ul class="crm-list">
                        @foreach($tasks as $t)
                            <li wire:key="t-{{ $t->id }}"><div><span class="crm-strong">{{ $t->title }}</span>
                                <div class="crm-mut">{{ LeadPipeline::TASK_TYPES[$t->type] ?? $t->type }} · @if($t->lead)<a class="crm-link" href="{{ $leadUrl($t->lead) }}">{{ $t->lead->reference }} {{ $t->lead->name }}</a> · @endif{{ $t->user?->name ?? 'nealocat' }} ·
                                    <span class="{{ $t->due_at->isPast() ? 'crm-red' : '' }}">{{ $t->due_at->isPast() ? 'întârziată: ' : '' }}{{ Crm::dt($t->due_at) }}</span></div></div>
                                @if($canEdit)<button type="button" class="crm-btn" wire:click="completeTask({{ $t->id }})">Finalizează</button>@endif</li>
                        @endforeach
                        @foreach($nextActions as $l)
                            <li><div><span class="crm-strong">{{ $l->next_action }}</span>
                                <div class="crm-mut"><a class="crm-link" href="{{ $leadUrl($l) }}">{{ $l->reference }} {{ $l->name }}</a> · {{ $l->assignee?->name ?? 'fără responsabil' }} · <span class="{{ $l->next_action_at->isPast() ? 'crm-red' : '' }}">{{ Crm::dt($l->next_action_at) }}</span></div></div></li>
                        @endforeach
                    </ul>
                </section>

                <section class="crm-card">
                    <h3>Oferte trimise fără răspuns <span class="crm-count">peste {{ $followDays }} zile</span></h3>
                    @if($silentOffers->isEmpty())<p class="crm-mut">Nicio ofertă în așteptare peste prag.</p>@else
                    <ul class="crm-list">@foreach($silentOffers as $o)
                        <li><div><a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }} v{{ $o->version_no }}</a> — {{ $o->lead?->name }}
                            <div class="crm-mut">{{ $o->money('total')->format('ro') }} · trimisă {{ Crm::dt($o->sent_at, 'd.m.Y') }} ({{ $o->sent_at->diffForHumans() }})</div></div>
                            @if($o->lead)<a class="crm-btn" href="{{ $leadUrl($o->lead) }}">Fișa</a>@endif</li>
                    @endforeach</ul>@endif
                    @if($responses->isNotEmpty())
                        <p class="crm-mut" style="margin:.9rem 0 .2rem">Răspunsuri primite în ultimele 7 zile</p>
                        <ul class="crm-list">@foreach($responses as $o)
                            <li><div><a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }}</a> — {{ $o->lead?->name }}:
                                <span class="crm-pill {{ $o->client_response === 'interested' ? 'is-green' : 'is-amber' }}">{{ $o->client_response === 'interested' ? 'Interesat' : 'Cere modificări' }}</span>
                                @if($o->client_response_note)<div class="crm-mut">„{{ \Illuminate\Support\Str::limit($o->client_response_note, 140) }}”</div>@endif</div></li>
                        @endforeach</ul>
                    @endif
                </section>
            </div>

            <div class="crm-col">
                <section class="crm-card">
                    <h3>Termene <span class="crm-count">oferte care expiră</span></h3>
                    @if($expiring->isEmpty())<p class="crm-mut">Nicio ofertă nu expiră în următoarele 7 zile.</p>@else
                    <ul class="crm-list">@foreach($expiring as $o)
                        <li><div><a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $o]) }}">{{ $o->number }}</a> — {{ $o->lead?->name }}<div class="crm-mut">valabilă până la {{ $o->valid_until->format('d.m.Y') }}</div></div></li>
                    @endforeach</ul>@endif
                </section>

                <section class="crm-card">
                    <h3>Erori <span class="crm-count">{{ $errors }}</span></h3>
                    @if(! $errors)<p class="crm-mut">Nicio eroare. Toate e-mailurile au plecat și fiecare cerere are responsabil.</p>@endif
                    @if($undelivered->isNotEmpty())
                        <p class="crm-mut" style="margin:0 0 .2rem">E-mailuri netrimise</p>
                        <ul class="crm-list">@foreach($undelivered as $m)
                            <li><div><span class="crm-strong">{{ Crm::OUTBOX_TYPES[$m->type] ?? $m->type }}</span> → {{ $m->recipient }} <span class="crm-pill {{ $m->status === 'dead' ? 'is-red' : 'is-amber' }}">{{ Crm::OUTBOX_STATUSES[$m->status] }}</span>
                                <div class="crm-red" style="font-size:.78rem">{{ \Illuminate\Support\Str::limit($m->last_error, 110) }}</div></div></li>
                        @endforeach</ul>
                        <p style="margin:.5rem 0 0"><a class="crm-link" href="{{ OutboxResource::getUrl() }}">Retrimite din „Netrimise” →</a></p>
                    @endif
                    @if($unassigned->isNotEmpty())
                        <p class="crm-mut" style="margin:.8rem 0 .2rem">Cereri fără responsabil</p>
                        <ul class="crm-list">@foreach($unassigned as $l)<li><div><a class="crm-link" href="{{ $leadUrl($l) }}">{{ $l->reference }}</a> — {{ $l->name }}<div class="crm-mut">{{ Crm::statusLabel($l->status) }} · {{ $l->created_at->diffForHumans() }}</div></div></li>@endforeach</ul>
                    @endif
                    @if($spamCount)<p style="margin:.8rem 0 0">{{ $spamCount }} în carantina spam — <a class="crm-link" href="{{ LeadResource::getUrl('index', ['activeTab' => 'spam']) }}">revizuiește</a></p>@endif
                </section>

                @if($shop || $studyToVerify->isNotEmpty())
                <section class="crm-card">
                    <h3>Plăți de verificat</h3>
                    @if($shop)
                        <dl class="crm-dl">
                            <dt>Dovezi de plată noi</dt><dd class="crm-strong">{{ $shop['proofs'] }}</dd>
                            <dt>Comenzi care așteaptă avansul</dt><dd class="crm-strong">{{ $shop['awaiting'] }}</dd>
                        </dl>
                        <ul class="crm-list" style="margin-top:.5rem">@foreach($shop['orders'] as $o)<li><div><span class="crm-strong">{{ $o->number }}</span><div class="crm-mut">de virat {{ money($o->deposit_minor, $o->currency, 'ro') }} · referință {{ $o->payment_reference }}</div></div></li>@endforeach</ul>
                        @if($shop['url'])<p style="margin:.5rem 0 0"><a class="crm-link" href="{{ $shop['url'] }}">Deschide comenzile →</a></p>@endif
                        <p class="crm-mut" style="margin-top:.4rem">O plată se confirmă numai din extrasul de cont, de către rolul financiar.</p>
                    @endif
                    @if($studyToVerify->isNotEmpty())
                        <p class="crm-mut" style="margin:.8rem 0 .2rem">Taxe de studiu (separate de avansul Tiny)</p>
                        <ul class="crm-list">@foreach($studyToVerify as $c)
                            <li><div>@if($c->offer)<a class="crm-link" href="{{ OfferResource::getUrl('view', ['record' => $c->offer]) }}">{{ $c->offer->number }}</a>@endif — {{ $c->lead?->name }}
                                <div class="crm-mut">{{ money($c->amount_minor, $c->currency, 'ro') }} · {{ $c->status === 'needs_review' ? 'revizuire manuală (monede diferite)' : 'ofertă acceptată, plată de verificat' }}</div></div></li>
                        @endforeach</ul>
                    @endif
                </section>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
