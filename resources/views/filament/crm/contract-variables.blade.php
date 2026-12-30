@include('filament.crm._styles')
<div class="crm">
    <p class="crm-mut" style="margin-bottom:.6rem">Scrie variabila în Word exact așa: <code>${nume_variabila}</code>. Valorile vin numai din versiunea acceptată a ofertei și din datele introduse la generare. O variabilă fără valoare apare ca „__________” și este semnalată.</p>
    <table class="crm-table">
        <thead><tr><th>Variabilă</th><th>Conținut</th></tr></thead>
        <tbody>@foreach($variables as $k => $label)<tr><td><code>${{ '{'.$k.'}' }}</code></td><td>{{ $label }}</td></tr>@endforeach</tbody>
    </table>
</div>
