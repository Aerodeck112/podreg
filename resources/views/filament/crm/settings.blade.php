<x-filament-panels::page>
    @include('filament.crm._styles')
    <form wire:submit="save" style="display:grid; gap:1.5rem;">
        {{ $this->form }}
        <div><x-filament::button type="submit" icon="heroicon-o-check">Salvează setările</x-filament::button></div>
    </form>

    <div class="crm">
        <section class="crm-card">
            <h3>API pentru pluginurile vechi (WordPress)</h3>
            <dl class="crm-dl" style="max-width:44rem">
                <dt>Stare</dt><dd>@if($this->legacyApiEnabled())<span class="crm-pill is-green">activ</span> <code>POST /api/leads.php</code> · <code>GET /api/ping.php</code>@else<span class="crm-pill">dezactivat</span> — se activează din fișierul de mediu cu <code>PODREG_LEGACY_API_ENABLED=true</code>@endif</dd>
                <dt>Token</dt><dd>{{ $this->legacyTokenExists() ? 'există (se păstrează doar amprenta lui; nu poate fi afișat din nou)' : 'negenerat — API-ul refuză toate cererile' }}</dd>
            </dl>
            @if($newToken)
                <div class="crm-warn" style="margin-top:.8rem" role="status">
                    <strong>Tokenul nou — afișat o singură dată:</strong>
                    <pre class="crm-pre" style="font-family:ui-monospace,monospace;margin:.4rem 0;user-select:all">{{ $newToken }}</pre>
                    Copiază-l acum în setările pluginului (antet <code>Authorization: Bearer …</code> sau <code>X-Podreg-Token</code>). După ce părăsești pagina nu mai poate fi recuperat; poți doar genera altul.
                </div>
            @endif
            <div style="margin-top:.8rem">{{ $this->rotateTokenAction }}</div>
        </section>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
