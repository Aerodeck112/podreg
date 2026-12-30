{{-- Periodic autosave of the unsaved form (kept in "Istoric" as „Salvare automată”). Never blocks typing. --}}
<div
    x-data="{
        last: null,
        timer: null,
        init() {
            this.timer = setInterval(() => {
                if (document.hidden) return;
                $wire.autosave().then(() => { this.last = new Date().toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit' }); }).catch(() => {});
            }, 45000);
        },
        destroy() { clearInterval(this.timer); },
    }"
    style="font-size:.8rem; color:#68746B;"
    aria-live="polite"
>
    <span x-show="last" x-text="`Ciornă verificată automat la ${last}. Modificările nesalvate se păstrează în Istoric.`"></span>
    <span x-show="!last">Salvare automată activă: modificările nesalvate se păstrează în Istoric la fiecare 45 de secunde.</span>
</div>
