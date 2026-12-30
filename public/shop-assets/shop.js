/* PODREG — magazin: butoane „Copiază”, câmpuri de firmă, protecție la dublu click, evenimente de măsurare. Fără dependențe. */
(function () {
    'use strict';

    // evenimente înregistrate pe server (același event_id → deduplicare GA4/Meta)
    var q = document.getElementById('shop-track-queue');
    if (q) {
        try {
            JSON.parse(q.textContent || '[]').forEach(function (e) {
                var p = { event_id: e.event_id };
                if (e.value !== null && e.value !== undefined) { p.value = e.value; p.currency = e.currency; }
                if (e.variant) p.variant = e.variant;
                if (window.podregTrack) window.podregTrack(e.name, p);
            });
        } catch (e) { /* ignoră */ }
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-copy]');
        if (!b) return;
        var text = b.getAttribute('data-copy');
        var done = function () {
            var old = b.textContent;
            b.setAttribute('data-done', '');
            b.textContent = b.getAttribute('data-copied') || 'Copiat';
            var live = document.getElementById('shop-live');
            if (live) live.textContent = (b.getAttribute('data-label') || '') + ' — ' + b.textContent;
            window.setTimeout(function () { b.removeAttribute('data-done'); b.textContent = old; }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback);
        else fallback();
        function fallback() {
            var t = document.createElement('textarea');
            t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
            document.body.appendChild(t); t.select();
            try { document.execCommand('copy'); done(); } catch (err) { /* utilizatorul poate selecta manual */ }
            document.body.removeChild(t);
        }
    });

    // persoană fizică / juridică: câmpurile de firmă apar doar când sunt necesare (fără JS rămân vizibile)
    var company = document.querySelector('[data-company-fields]');
    if (company) {
        var sync = function () {
            var on = !!document.querySelector('input[name="customer_type"][value="company"]:checked');
            company.hidden = !on;
            company.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
        };
        document.querySelectorAll('input[name="customer_type"]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    }

    // dublu click: butonul se dezactivează după primul submit valid (serverul are oricum cheie de idempotență)
    document.querySelectorAll('form[data-once]').forEach(function (f) {
        f.addEventListener('submit', function () {
            var btn = f.querySelector('button[type="submit"]');
            if (!btn) return;
            window.setTimeout(function () { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }, 0);
        });
    });

    // după o eroare de validare: focus pe rezumatul erorilor
    var errs = document.querySelector('[data-error-summary]');
    if (errs) errs.focus();
})();
