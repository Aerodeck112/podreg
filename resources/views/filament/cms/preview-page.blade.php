<x-filament-panels::page>
    <div x-data="{ device: window.innerWidth < 768 ? 'phone' : @js($this->device) }">
        <div style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-bottom:1rem;">
            <div role="group" aria-label="Dispozitiv" style="display:inline-flex; border:1px solid #DCE5DD; border-radius:.5rem; overflow:hidden;">
                <button type="button" x-on:click="device = 'phone'" x-bind:aria-pressed="device === 'phone'"
                    x-bind:style="device === 'phone' ? 'background:#2D6548;color:#fff' : 'background:#fff;color:#1E2C23'" style="padding:.5rem .9rem; font-size:.875rem; min-height:44px;">Telefon</button>
                <button type="button" x-on:click="device = 'desktop'" x-bind:aria-pressed="device === 'desktop'"
                    x-bind:style="device === 'desktop' ? 'background:#2D6548;color:#fff' : 'background:#fff;color:#1E2C23'" style="padding:.5rem .9rem; font-size:.875rem; min-height:44px;">Desktop</button>
            </div>
            <div role="group" aria-label="Limbă" style="display:inline-flex; border:1px solid #DCE5DD; border-radius:.5rem; overflow:hidden;">
                @foreach ($this->locales() as $code => $name)
                    <button type="button" wire:click="setLocale('{{ $code }}')" aria-pressed="{{ $this->locale === $code ? 'true' : 'false' }}" title="{{ $name }}"
                        style="padding:.5rem .8rem; font-size:.875rem; min-height:44px; {{ $this->locale === $code ? 'background:#173F2D;color:#fff' : 'background:#fff;color:#1E2C23' }}">{{ strtoupper($code) }}</button>
                @endforeach
            </div>
            <span style="font-size:.8rem; color:#68746B;">Așa arată pagina cu ultimele modificări SALVATE, chiar dacă nu este publicată.</span>
        </div>
        <div style="display:flex; justify-content:center; background:#F4F0E7; border-radius:.75rem; padding:.75rem;">
            <iframe
                wire:key="preview-{{ $this->locale }}"
                src="{{ $this->previewUrl() }}"
                title="Previzualizare pagină"
                x-bind:style="device === 'phone' ? 'width:390px; max-width:100%; height:760px;' : 'width:100%; height:80vh;'"
                style="border:1px solid #DCE5DD; border-radius:.75rem; background:#fff;"
                sandbox="allow-same-origin allow-scripts allow-forms allow-popups"
            ></iframe>
        </div>
    </div>
</x-filament-panels::page>
