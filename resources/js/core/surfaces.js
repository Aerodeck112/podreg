/*
 | window.PodregSurfaces — mic manager pentru suprafețele fixe (bara mobilă, banner cookies, chat, popup-uri).
 | Reguli: un singur „bar” jos; când un „banner” e vizibil, barele se ascund; popup-urile așteaptă până e liber.
 | Expune --surface-bottom (px) pe <html>, ca widgeturile plutitoare (chat) să se poziționeze deasupra.
 |
 |   PodregSurfaces.register('chat', el, { layer: 'floating' })   // layer: bar | banner | floating | dialog
 |   PodregSurfaces.show('cookie') / hide('cookie') / suppress('action-bar', true)
 |   PodregSurfaces.whenFree(() => openPopup())                   // rulează când nu e banner/dialog deschis
 |   PodregSurfaces.bottom()                                      // px ocupați jos
 |   PodregSurfaces.z                                             // { header, bar, floating, banner, overlay, dialog }
 */
const items = new Map();
const waiting = [];
const root = document.documentElement;
const ro = 'ResizeObserver' in window ? new ResizeObserver(() => recompute()) : null;

function visible(s) {
    return s.shown && !s.suppressed && s.el.isConnected;
}

function recompute() {
    const all = [...items.values()];
    const banners = all.filter((s) => s.layer === 'banner' && s.shown);
    const bars = all.filter((s) => s.layer === 'bar');
    let bottom = 0;
    bars.forEach((s) => {
        const hide = banners.length > 0 || !visible(s);
        s.el.dataset.hidden = hide ? 'true' : 'false';
        if (!hide && getComputedStyle(s.el).display !== 'none') bottom = Math.max(bottom, s.el.offsetHeight);
    });
    banners.forEach((s) => (bottom = Math.max(bottom, s.el.offsetHeight)));
    root.style.setProperty('--surface-bottom', bottom + 'px');
    document.dispatchEvent(new CustomEvent('podreg:surfaces', { detail: { bottom, blocked: isBlocked() } }));
    if (!isBlocked()) while (waiting.length) waiting.shift()();
}

function isBlocked() {
    return [...items.values()].some((s) => (s.layer === 'banner' || s.layer === 'dialog') && s.shown);
}

const css = (name) => parseInt(getComputedStyle(root).getPropertyValue(name), 10) || 0;

const api = {
    register(name, el, opts = {}) {
        if (!el) return;
        items.set(name, { el, layer: opts.layer || 'floating', shown: opts.shown !== false, suppressed: false });
        ro?.observe(el);
        recompute();
    },
    unregister(name) {
        const s = items.get(name);
        if (s) ro?.unobserve(s.el);
        items.delete(name);
        recompute();
    },
    show(name) {
        const s = items.get(name);
        if (s) ((s.shown = true), recompute());
    },
    hide(name) {
        const s = items.get(name);
        if (s) ((s.shown = false), recompute());
    },
    suppress(name, on) {
        const s = items.get(name);
        if (s && s.suppressed !== on) ((s.suppressed = on), recompute());
    },
    whenFree(cb) {
        isBlocked() ? waiting.push(cb) : cb();
    },
    isBlocked,
    bottom: () => css('--surface-bottom'),
    refresh: recompute,
    get z() {
        return { header: css('--z-header'), bar: css('--z-bar'), floating: css('--z-floating'), banner: css('--z-banner'), overlay: css('--z-overlay'), dialog: css('--z-dialog') };
    },
};

window.PodregSurfaces = api;
window.addEventListener('resize', recompute, { passive: true });
export default api;
