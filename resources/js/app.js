/*
 | PODREG public JS: îmbunătățire progresivă. Paginile funcționează fără JS (formulare clasice, <details>, linkuri).
 | Nucleu mic (suprafețe, acord, evenimente, favorite); modulele grele se încarcă doar când pagina le cere.
 */
import surfaces from './core/surfaces';
import './core/track';
import './core/consent';
import './core/google';
import './core/shortlist';

document.documentElement.classList.add('js');

// eveniment la afișarea paginii (ex. pagina unui model)
document.querySelectorAll('[data-track-view]').forEach((el) => window.podregTrack(el.dataset.trackView, JSON.parse(el.dataset.trackParams || '{}')));

// <details> din antet: Escape și click în afară le închid; focusul revine pe declanșator
const popups = () => document.querySelectorAll('details[data-popup][open]');
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    popups().forEach((d) => ((d.open = false), d.querySelector('summary')?.focus()));
});
document.addEventListener('click', (e) => {
    popups().forEach((d) => !d.contains(e.target) && (d.open = false));
});

// o singură bară de acțiune pe mobil; se retrage cât timp utilizatorul scrie sau vede deja formularul
const bar = document.querySelector('[data-action-bar]');
if (bar) {
    surfaces.register('action-bar', bar, { layer: 'bar' });
    const typing = (el) => el.matches?.('input:not([type=checkbox]):not([type=radio]):not([type=range]), textarea, select');
    document.addEventListener('focusin', (e) => typing(e.target) && surfaces.suppress('action-bar', true));
    document.addEventListener('focusout', (e) => typing(e.target) && setTimeout(() => !typing(document.activeElement) && surfaces.suppress('action-bar', false), 80));
    const target = document.querySelector(bar.dataset.hideOver || '[data-lead-form]');
    if (target && 'IntersectionObserver' in window) {
        new IntersectionObserver(([en]) => surfaces.suppress('action-bar', en.isIntersecting && !typing(document.activeElement)), { threshold: 0.05 }).observe(target);
    }
}

// conținut extern (tur virtual): scriptul furnizorului se încarcă doar la click
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-embed-play]');
    const box = btn?.closest('[data-script-embed]');
    if (!box) return;
    const s = document.createElement('script');
    s.src = box.dataset.src;
    s.async = true;
    try {
        Object.entries(JSON.parse(box.dataset.attrs || '{}')).forEach(([k, v]) => /^data-[a-z-]+$/.test(k) && s.setAttribute(k, v));
    } catch { /* atribute lipsă: scriptul pornește cu valorile lui implicite */ }
    s.setAttribute('width', '100%');
    s.setAttribute('height', '500px');
    btn.remove();
    box.classList.add('is-loaded');
    box.append(s);
    window.podregTrack('embed_open', { provider: new URL(s.src).hostname });
});

// video cu poster: playerul se creează abia la click
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-video-play]');
    if (!btn) return;
    const box = btn.closest('[data-video]');
    let el;
    if (box.dataset.embed) {
        el = document.createElement('iframe');
        el.src = box.dataset.embed + (box.dataset.embed.includes('?') ? '&' : '?') + 'autoplay=1';
        el.allow = 'autoplay; fullscreen; picture-in-picture';
        el.allowFullscreen = true;
        el.title = box.dataset.title || 'Video';
    } else {
        el = document.createElement('video');
        el.src = box.dataset.src;
        el.controls = true;
        el.autoplay = true;
        el.playsInline = true;
        (box.dataset.tracks ? JSON.parse(box.dataset.tracks) : []).forEach((tr) => el.append(Object.assign(document.createElement('track'), tr)));
    }
    btn.replaceWith(el);
    el.focus?.();
    window.podregTrack('video_play', { title: box.dataset.title });
});

const modules = {
    '[data-gallery]': () => import('./modules/gallery'),
    '[data-configurator]': () => import('./modules/configurator'),
    '[data-lead-form]': () => import('./modules/lead-form'),
    '[data-scene]': () => import('./modules/scene'),
    '[data-sqm]': () => import('./modules/sqm'),
    '[data-map]': () => import('./modules/map'),
};
Object.entries(modules).forEach(([selector, load]) => {
    const els = document.querySelectorAll(selector);
    if (els.length) load().then((m) => els.forEach((el) => m.default(el))).catch(() => {});
});
