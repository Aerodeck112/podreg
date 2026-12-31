<x-filament-panels::page>
    @include('filament.chat._styles')
    <div class="pai">
        @unless($this->revealed)
            <p class="pai-mut">E-mailul, telefonul și numele sunt mascate. Le poți afișa cu „Arată datele de contact” (acțiune înregistrată).</p>
        @else
            <div class="pai-warn" role="status">Datele personale sunt afișate în clar. Nu le copia în afara aplicației.</div>
        @endunless
        <section class="pai-card">
            <h3>Rezumat</h3>
            <dl class="pai-dl">
                @foreach($this->summary() as $label => $value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach
            </dl>
        </section>
        <section class="pai-card">
            <h3>Transcriere</h3>
            <div class="pai-log">
                @forelse($this->transcript() as $m)
                    <div class="pai-msg {{ $m['role'] === 'user' ? 'is-user' : '' }}">{{ $m['text'] }}@if($m['sources'])<small>Surse: @foreach($m['sources'] as $src){{ $src['title'] ?? '' }}@if(! empty($src['url'])) ({{ $src['url'] }})@endif{{ $loop->last ? '' : '; ' }}@endforeach</small>@endif<small>{{ $m['role'] === 'user' ? 'Vizitator' : 'Asistent' }} · {{ $m['at'] }}@if($m['meta']) · {{ $m['meta'] }}@endif</small></div>
                @empty
                    <p class="pai-mut">Conversația nu are mesaje.</p>
                @endforelse
            </div>
        </section>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
