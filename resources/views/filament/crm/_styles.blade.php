{{-- Stiluri proprii pentru ecranele CRM (CSS-ul precompilat al Filament nu conține utilitare Tailwind arbitrare). --}}
<style>
    .crm { --c-line: rgb(228 228 231); --c-mut: rgb(113 113 122); --c-soft: rgb(250 250 250); --c-card: #fff; --c-ink: rgb(24 24 27); --c-g: #2D6548; --c-red: rgb(185 28 28); --c-amber: rgb(180 83 9); color: var(--c-ink); font-size: .875rem; line-height: 1.5; }
    .dark .crm { --c-line: rgb(63 63 70); --c-mut: rgb(161 161 170); --c-soft: rgb(39 39 42); --c-card: rgb(24 24 27); --c-ink: rgb(244 244 245); --c-g: #7CC29A; --c-red: rgb(252 165 165); --c-amber: rgb(252 211 77); }
    .crm-grid { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); align-items: start; }
    .crm-col { display: grid; gap: 1.25rem; min-width: 0; }
    .crm-cards { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); }
    .crm-card { background: var(--c-card); border: 1px solid var(--c-line); border-radius: .75rem; padding: 1rem 1.1rem; min-width: 0; }
    .crm-card h3 { font-size: .95rem; font-weight: 600; margin: 0 0 .65rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .crm-count { font-weight: 500; color: var(--c-mut); font-size: .8rem; }
    .crm-kpi { font-size: 1.75rem; font-weight: 700; line-height: 1.1; }
    .crm-kpi-label { color: var(--c-mut); font-size: .8rem; margin-top: .15rem; }
    .crm-alert { border: 1px solid rgb(252 165 165); background: rgb(254 242 242); color: rgb(153 27 27); border-radius: .75rem; padding: .7rem 1rem; font-weight: 500; }
    .dark .crm-alert { background: rgb(69 10 10); border-color: rgb(127 29 29); color: rgb(254 202 202); }
    .crm-warn { border: 1px solid rgb(252 211 77); background: rgb(255 251 235); color: rgb(146 64 14); border-radius: .75rem; padding: .7rem 1rem; }
    .dark .crm-warn { background: rgb(69 26 3); border-color: rgb(146 64 14); color: rgb(253 230 138); }
    .crm-dl { display: grid; grid-template-columns: minmax(7rem, 38%) 1fr; gap: .3rem .75rem; margin: 0; }
    .crm-dl dt { color: var(--c-mut); } .crm-dl dd { margin: 0; overflow-wrap: anywhere; }
    .crm-list { list-style: none; margin: 0; padding: 0; display: grid; }
    .crm-list > li { padding: .55rem 0; border-top: 1px solid var(--c-line); display: flex; gap: .75rem; justify-content: space-between; align-items: flex-start; }
    .crm-list > li:first-child { border-top: 0; padding-top: 0; }
    .crm-mut { color: var(--c-mut); font-size: .8rem; } .crm-strong { font-weight: 600; } .crm-red { color: var(--c-red); } .crm-amber { color: var(--c-amber); }
    .crm a.crm-link, .crm-link { color: var(--c-g); font-weight: 600; text-decoration: none; } .crm a.crm-link:hover { text-decoration: underline; }
    .crm-pill { display: inline-block; border-radius: 999px; padding: .05rem .55rem; font-size: .75rem; font-weight: 600; background: var(--c-soft); border: 1px solid var(--c-line); white-space: nowrap; }
    .crm-pill.is-red { background: rgb(254 226 226); color: rgb(153 27 27); border-color: rgb(252 165 165); } .crm-pill.is-green { background: rgb(220 252 231); color: rgb(22 101 52); border-color: rgb(134 239 172); }
    .crm-pill.is-amber { background: rgb(254 243 199); color: rgb(146 64 14); border-color: rgb(252 211 77); } .crm-pill.is-blue { background: rgb(219 234 254); color: rgb(30 64 175); border-color: rgb(147 197 253); }
    .crm-timeline { list-style: none; margin: 0; padding: 0 0 0 1rem; border-left: 2px solid var(--c-line); display: grid; gap: .8rem; }
    .crm-timeline li { position: relative; } .crm-timeline li::before { content: ""; position: absolute; left: -1.38rem; top: .4rem; width: .6rem; height: .6rem; border-radius: 50%; background: var(--c-g); }
    .crm-table { width: 100%; border-collapse: collapse; } .crm-table th { text-align: left; font-weight: 600; color: var(--c-mut); font-size: .78rem; padding: .4rem .5rem; border-bottom: 1px solid var(--c-line); white-space: nowrap; }
    .crm-table td { padding: .45rem .5rem; border-bottom: 1px solid var(--c-line); vertical-align: top; } .crm-table .r { text-align: right; white-space: nowrap; }
    .crm-table tr.is-add td { background: rgb(240 253 244); } .crm-table tr.is-del td { background: rgb(254 242 242); text-decoration: line-through; } .crm-table tr.is-chg td { background: rgb(255 251 235); }
    .dark .crm-table tr.is-add td { background: rgb(5 46 22); } .dark .crm-table tr.is-del td { background: rgb(69 10 10); } .dark .crm-table tr.is-chg td { background: rgb(69 26 3); }
    .crm-scroll { overflow-x: auto; }
    .crm-btn { border: 1px solid var(--c-line); background: var(--c-card); color: var(--c-ink); border-radius: .5rem; padding: .25rem .6rem; font-size: .78rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .crm-btn:hover { border-color: var(--c-g); color: var(--c-g); }
    .crm-pre { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; font: inherit; }
    .crm-board { display: flex; gap: .75rem; overflow-x: auto; padding-bottom: .75rem; align-items: flex-start; }
    .crm-colk { flex: 0 0 16.5rem; background: var(--c-soft); border: 1px solid var(--c-line); border-radius: .75rem; padding: .6rem; min-height: 8rem; }
    .crm-colk.is-over { outline: 2px dashed var(--c-g); outline-offset: -2px; }
    .crm-colk h3 { font-size: .85rem; font-weight: 700; margin: 0 0 .5rem; display: flex; justify-content: space-between; }
    .crm-kcard { background: var(--c-card); border: 1px solid var(--c-line); border-radius: .6rem; padding: .55rem .65rem; margin-bottom: .5rem; cursor: grab; display: grid; gap: .2rem; }
    .crm-kcard:active { cursor: grabbing; } .crm-kcard select { width: 100%; font-size: .75rem; border: 1px solid var(--c-line); border-radius: .4rem; padding: .15rem .3rem; background: var(--c-card); color: var(--c-ink); margin-top: .25rem; }
    .crm-filters { display: flex; gap: .75rem; flex-wrap: wrap; align-items: end; } .crm-filters label { display: grid; gap: .2rem; font-size: .78rem; color: var(--c-mut); }
    .crm-filters select, .crm-filters input { border: 1px solid var(--c-line); border-radius: .5rem; padding: .35rem .5rem; background: var(--c-card); color: var(--c-ink); font-size: .85rem; min-width: 11rem; }
    @media (max-width: 1024px) { .crm-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
