/*
 | Google Analytics, Google Ads și Tag Manager. Configurația vine din panou („Google și SEO”) în #google-tags, numai în producție.
 | Nimic nu se încarcă de la Google înainte de acord; evenimentele de dinaintea alegerii rămân în pagină și pleacă doar dacă vizitatorul acceptă.
 */
const cfg = JSON.parse(document.getElementById('google-tags')?.textContent || 'null');
const GA_NAMES = { lead_submitted: 'generate_lead', view_model: 'view_item' };
const HOST = 'https://www.googletagmanager.com';
const waiting = [];
let started = false;

const allowed = () => window.PodregConsent?.has(cfg.ads || cfg.gtm ? 'marketing' : 'analytics');

function gtag() {
    window.dataLayer.push(arguments);
}

function consent(mode) {
    const marketing = window.PodregConsent.has('marketing') && mode === 'granted' ? 'granted' : 'denied';
    return { analytics_storage: mode, ad_storage: marketing, ad_user_data: marketing, ad_personalization: marketing };
}

function load(src) {
    document.head.append(Object.assign(document.createElement('script'), { src, async: true }));
}

function start() {
    window.dataLayer = window.dataLayer || [];
    if (started) return gtag('consent', 'update', consent('granted'));
    started = true;
    gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' });
    gtag('consent', 'update', consent('granted'));
    if (cfg.gtm) {
        window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
        load(`${HOST}/gtm.js?id=${cfg.gtm}`);
    } else {
        gtag('js', new Date());
        if (cfg.ga4) gtag('config', cfg.ga4);
        if (cfg.ads) gtag('config', cfg.ads);
        load(`${HOST}/gtag/js?id=${cfg.ga4 || cfg.ads}`);
    }
}

function stop() {
    if (started) gtag('consent', 'update', consent('denied'));
    const domain = location.hostname.replace(/^www\./, '');
    document.cookie.split('; ').map((c) => c.split('=')[0]).filter((n) => /^_(ga|gcl|gid)/.test(n)).forEach((n) => {
        ['', `; Domain=.${domain}`].forEach((d) => (document.cookie = `${n}=; Max-Age=0; Path=/${d}`));
    });
}

function send({ event, params }) {
    const name = GA_NAMES[event] || event;
    const data = { ...params };
    if (data.item_id !== undefined) {
        data.items = [{ item_id: String(data.item_id), ...(data.item_name ? { item_name: data.item_name } : {}) }];
    }
    if (cfg.gtm) return window.dataLayer.push({ event: name, ...data });
    if (cfg.ga4) gtag('event', name, { ...data, send_to: cfg.ga4 });
    const label = { lead_submitted: cfg.lead, phone_click: cfg.phone }[event];
    if (cfg.ads && label) gtag('event', 'conversion', { send_to: `${cfg.ads}/${label}` });
}

if (cfg) {
    const sync = () => {
        if (allowed()) {
            start();
            waiting.splice(0).forEach(send);
        } else if (window.PodregConsent.get()) {
            waiting.length = 0;
            stop();
        }
    };
    document.addEventListener('podreg:track', (e) => {
        if (allowed()) send(e.detail);
        else if (!window.PodregConsent.get() && waiting.length < 20) waiting.push(e.detail);
    });
    window.PodregConsent.onChange(sync);
    sync();
}
