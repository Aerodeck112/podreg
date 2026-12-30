<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle('{{ $getStatePath() }}'),
            set(e) {
                const r = e.currentTarget.getBoundingClientRect();
                const x = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
                const y = Math.min(1, Math.max(0, (e.clientY - r.top) / r.height));
                this.state = { x: Math.round(x * 10000) / 10000, y: Math.round(y * 10000) / 10000 };
            },
            nudge(dx, dy) {
                const x = Math.min(1, Math.max(0, (this.state?.x ?? 0.5) + dx));
                const y = Math.min(1, Math.max(0, (this.state?.y ?? 0.5) + dy));
                this.state = { x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100 };
            },
        }"
        style="max-width: 32rem"
    >
        @if ($url)
            <div
                style="position: relative; cursor: crosshair; line-height: 0; border-radius: .5rem; overflow: hidden; touch-action: manipulation;"
                tabindex="0" role="application"
                aria-label="Punct focal: apasă pe imagine sau folosește săgețile"
                x-on:click="set($event)"
                x-on:keydown.left.prevent="nudge(-0.05, 0)" x-on:keydown.right.prevent="nudge(0.05, 0)"
                x-on:keydown.up.prevent="nudge(0, -0.05)" x-on:keydown.down.prevent="nudge(0, 0.05)"
            >
                <img src="{{ $url }}" alt="" style="width: 100%; height: auto; display: block;">
                <span
                    x-show="state && state.x !== null && state.x !== undefined"
                    x-bind:style="`position:absolute; left:${(state?.x ?? 0.5) * 100}%; top:${(state?.y ?? 0.5) * 100}%; width:28px; height:28px; margin:-14px 0 0 -14px; border-radius:50%; border:3px solid #fff; background:rgba(45,101,72,.75); box-shadow:0 0 0 2px rgba(0,0,0,.45); pointer-events:none;`"
                ></span>
            </div>
            <p style="margin-top:.4rem; font-size:.8rem; color:#68746B;">
                <span x-show="state && state.x !== null && state.x !== undefined" x-text="`Punct ales: ${Math.round((state?.x ?? 0) * 100)}% din stânga, ${Math.round((state?.y ?? 0) * 100)}% de sus`"></span>
                <span x-show="!state || state.x === null || state.x === undefined">Niciun punct ales: imaginea se centrează.</span>
                <button type="button" x-show="state && state.x !== null && state.x !== undefined" x-on:click="state = { x: null, y: null }" style="margin-left:.5rem; text-decoration:underline;">Șterge punctul</button>
            </p>
        @endif
    </div>
</x-dynamic-component>
