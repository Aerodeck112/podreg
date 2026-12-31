/*
 | Acord cookies: „ads” (măsurare + publicitate) | „all” (măsurare) | „necessary”.
 | Când în panou apare publicitatea, un acord dat doar pentru măsurare nu o acoperă: bara întreabă din nou. Scripturile opționale stau în pagină ca
 |   <script type="text/plain" data-consent="analytics" [data-src="…"]>…</script>
 | și sunt activate numai după acord. Fără alegere => nimic opțional nu rulează.
 */
import surfaces from './surfaces';

const KEY = 'podreg_consent';
const listeners = [];

const marketing = () => !!document.querySelector('[data-cookie-banner][data-marketing]');

function read() {
    const v = document.cookie.match(/(?:^|; )podreg_consent=(ads|all|necessary)/)?.[1] || null;
    return v === 'all' && marketing() ? null : v;
}

function write(value) {
    document.cookie = `${KEY}=${value}; Max-Age=${180 * 86400}; Path=/; SameSite=Lax` + (location.protocol === 'https:' ? '; Secure' : '');
}

function activate() {
    if (!api.has('analytics')) return;
    document.querySelectorAll('script[type="text/plain"][data-consent]').forEach((old) => {
        const s = document.createElement('script');
        if (old.dataset.src) s.src = old.dataset.src;
        else s.textContent = old.textContent;
        if (old.dataset.async !== undefined) s.async = true;
        old.replaceWith(s);
    });
}

const api = {
    get: read,
    has: (category) => category === 'necessary' || read() === 'ads' || (category === 'analytics' && read() === 'all'),
    set(value) {
        write(value === 'all' ? (marketing() ? 'ads' : 'all') : 'necessary');
        activate();
        listeners.forEach((cb) => cb(read()));
    },
    onChange: (cb) => listeners.push(cb),
    open: () => show(true),
};

function show(force) {
    const el = document.querySelector('[data-cookie-banner]');
    if (!el || (!force && read())) return;
    el.hidden = false;
    surfaces.register('cookie', el, { layer: 'banner' });
    el.querySelectorAll('[data-consent-choice]').forEach((b) => {
        b.onclick = () => {
            api.set(b.dataset.consentChoice);
            el.hidden = true;
            surfaces.unregister('cookie');
            window.podregTrack?.('consent_choice', { choice: b.dataset.consentChoice });
        };
    });
}

window.PodregConsent = api;
activate();
show(false);
document.addEventListener('click', (e) => {
    if (e.target.closest('[data-cookie-settings]')) {
        e.preventDefault();
        show(true);
        document.querySelector('[data-cookie-banner] button')?.focus();
    }
});
export default api;
