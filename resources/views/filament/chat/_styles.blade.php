{{-- Stiluri proprii pentru ecranele „Asistent AI” (CSS-ul precompilat al Filament nu conține utilitare Tailwind arbitrare). --}}
<style>
    .pai { --l: rgb(228 228 231); --m: rgb(82 82 91); --soft: rgb(250 250 250); --card: #fff; --ink: rgb(24 24 27); --g: #1f5a3d; color: var(--ink); font-size: .875rem; line-height: 1.5; display: grid; gap: 1.25rem; }
    .dark .pai { --l: rgb(63 63 70); --m: rgb(161 161 170); --soft: rgb(39 39 42); --card: rgb(24 24 27); --ink: rgb(244 244 245); --g: #7cc29a; }
    .pai-cards { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); }
    .pai-card { background: var(--card); border: 1px solid var(--l); border-radius: .75rem; padding: 1rem 1.1rem; min-width: 0; }
    .pai-card h3 { font-size: .95rem; font-weight: 600; margin: 0 0 .6rem; }
    .pai-kpi { font-size: 1.6rem; font-weight: 700; line-height: 1.1; font-variant-numeric: tabular-nums; }
    .pai-mut { color: var(--m); font-size: .8rem; }
    .pai-table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
    .pai-table th { text-align: left; font-weight: 600; color: var(--m); font-size: .78rem; padding: .4rem .5rem; border-bottom: 1px solid var(--l); white-space: nowrap; }
    .pai-table td { padding: .45rem .5rem; border-bottom: 1px solid var(--l); vertical-align: top; overflow-wrap: anywhere; }
    .pai-table .r { text-align: right; white-space: nowrap; }
    .pai-scroll { overflow-x: auto; }
    .pai-pill { display: inline-block; border-radius: 999px; padding: .05rem .55rem; font-size: .75rem; font-weight: 600; background: var(--soft); border: 1px solid var(--l); white-space: nowrap; }
    .pai-pill.is-green { background: rgb(220 252 231); color: rgb(22 101 52); border-color: rgb(134 239 172); }
    .pai-pill.is-amber { background: rgb(254 243 199); color: rgb(146 64 14); border-color: rgb(252 211 77); }
    .pai-pill.is-red { background: rgb(254 226 226); color: rgb(153 27 27); border-color: rgb(252 165 165); }
    .pai-warn { border: 1px solid rgb(252 211 77); background: rgb(255 251 235); color: rgb(146 64 14); border-radius: .75rem; padding: .7rem 1rem; }
    .dark .pai-warn { background: rgb(69 26 3); border-color: rgb(146 64 14); color: rgb(253 230 138); }
    .pai a { color: var(--g); font-weight: 600; }
    .pai-log { display: grid; gap: .6rem; max-width: 52rem; }
    .pai-msg { border: 1px solid var(--l); border-radius: .6rem; padding: .55rem .75rem; background: var(--card); white-space: pre-line; overflow-wrap: anywhere; max-width: 85%; }
    .pai-msg.is-user { justify-self: end; background: var(--soft); border-color: var(--g); }
    .pai-msg small { display: block; margin-top: .3rem; color: var(--m); font-size: .75rem; white-space: normal; }
    .pai-dl { display: grid; grid-template-columns: minmax(8rem, 30%) 1fr; gap: .3rem .75rem; margin: 0; }
    .pai-dl dt { color: var(--m); } .pai-dl dd { margin: 0; overflow-wrap: anywhere; }
</style>
