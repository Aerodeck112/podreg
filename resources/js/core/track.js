/*
 | window.podregTrack(event, params) — strat unic de evenimente, FĂRĂ date personale.
 | Emite CustomEvent('podreg:track'); core/google.js îl trimite mai departe, numai după acord.
 */
const PII = /^(name|nume|email|e-?mail|phone|telefon|tel|message|mesaj|address|adresa|location|localitate)$/i;

function clean(params) {
    const out = {};
    Object.entries(params || {}).forEach(([k, v]) => {
        if (PII.test(k) || v === undefined || v === null) return;
        if (typeof v === 'string' && (/@/.test(v) || /\+?\d[\d\s().-]{7,}/.test(v))) return;
        if (['string', 'number', 'boolean'].includes(typeof v)) out[k] = typeof v === 'string' ? v.slice(0, 120) : v;
    });
    return out;
}

window.podregTrack = function (event, params) {
    const detail = { event: String(event), params: clean(params), locale: document.documentElement.lang };
    document.dispatchEvent(new CustomEvent('podreg:track', { detail }));
    return detail;
};

document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-track]');
    if (!el) return;
    let params = {};
    try {
        params = JSON.parse(el.dataset.trackParams || '{}');
    } catch {}
    window.podregTrack(el.dataset.track, params);
});
