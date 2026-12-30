@php use App\Filament\Resources\Crm\Support\Crm; @endphp
@include('filament.crm._styles')
<div class="crm">
    <dl class="crm-dl">
        <dt>Mesaj</dt><dd>{{ Crm::OUTBOX_TYPES[$m->type] ?? $m->type }}</dd>
        <dt>Destinatar</dt><dd>{{ $m->recipient }}</dd>
        <dt>Stare</dt><dd>{{ Crm::OUTBOX_STATUSES[$m->status] ?? $m->status }} · {{ $m->attempts }} încercări</dd>
        <dt>Următoarea încercare</dt><dd>{{ Crm::dt($m->next_attempt_at) }}</dd>
    </dl>
    <p class="crm-mut" style="margin:.8rem 0 .2rem">Ultima eroare</p>
    <pre class="crm-pre crm-red">{{ $m->last_error }}</pre>
    <p class="crm-mut" style="margin-top:.8rem">Cererea sau oferta nu se pierde când e-mailul eșuează. După remedierea cauzei (SMTP, adresă), folosește „Retrimite”.</p>
</div>
