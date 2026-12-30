/* Favorite și comparație (max. 3) — doar în localStorage, nimic pe server. */
const read = (k) => {
    try {
        return JSON.parse(localStorage.getItem(k) || '[]');
    } catch {
        return [];
    }
};
const write = (k, v) => {
    try {
        localStorage.setItem(k, JSON.stringify(v));
    } catch {}
};
const FAV = 'podreg_fav';
const CMP = 'podreg_cmp';
const MAX = 3;
const live = () => document.querySelector('[data-live]');
const say = (t) => {
    const el = live();
    if (el) ((el.textContent = ''), setTimeout(() => (el.textContent = t), 30));
};
const t = (key, fallback) => document.body.dataset[key] || fallback;

function sync() {
    const fav = read(FAV);
    const cmp = read(CMP);
    document.querySelectorAll('[data-fav]').forEach((b) => b.setAttribute('aria-pressed', fav.some((f) => f.id == b.dataset.id) ? 'true' : 'false'));
    document.querySelectorAll('[data-compare]').forEach((b) => b.setAttribute('aria-pressed', cmp.some((f) => f.id == b.dataset.id) ? 'true' : 'false'));
    document.querySelectorAll('[data-fav-count]').forEach((el) => ((el.textContent = fav.length), (el.hidden = !fav.length)));

    const list = document.querySelector('[data-fav-list]');
    if (list) {
        list.innerHTML = '';
        fav.forEach((f) => {
            const li = document.createElement('li');
            const a = Object.assign(document.createElement('a'), { href: f.url, textContent: f.title });
            const rm = Object.assign(document.createElement('button'), { type: 'button', className: 'icon-btn', textContent: '×' });
            rm.setAttribute('aria-label', t('txtRemove', 'Scoate') + ': ' + f.title);
            rm.onclick = () => (write(FAV, read(FAV).filter((x) => x.id != f.id)), sync());
            li.append(a, rm);
            list.append(li);
        });
        const empty = document.querySelector('[data-fav-empty]');
        if (empty) empty.hidden = fav.length > 0;
    }

    const tray = document.querySelector('[data-compare-tray]');
    if (tray) {
        tray.hidden = cmp.length === 0 || tray.dataset.off === 'true';
        tray.querySelector('[data-compare-count]').textContent = cmp.length;
        tray.querySelector('a').href = tray.dataset.base + '?m=' + cmp.map((c) => c.id).join(',');
    }
}

document.addEventListener('click', (e) => {
    const fav = e.target.closest('[data-fav]');
    const cmp = e.target.closest('[data-compare]');
    const clear = e.target.closest('[data-compare-clear]');
    if (fav) {
        const list = read(FAV);
        const on = list.some((f) => f.id == fav.dataset.id);
        write(FAV, on ? list.filter((f) => f.id != fav.dataset.id) : [...list, { id: fav.dataset.id, title: fav.dataset.title, url: fav.dataset.url }].slice(-24));
        say(on ? t('txtFavOff', 'Scos de la favorite') : t('txtFavOn', 'Salvat la favorite'));
        window.podregTrack?.(on ? 'favorite_remove' : 'favorite_add', { item_id: fav.dataset.id });
        sync();
    } else if (cmp) {
        const list = read(CMP);
        const on = list.some((f) => f.id == cmp.dataset.id);
        if (!on && list.length >= MAX) return say(t('txtCmpMax', 'Poți compara cel mult 3 modele. Scoate unul din listă.'));
        write(CMP, on ? list.filter((f) => f.id != cmp.dataset.id) : [...list, { id: cmp.dataset.id, title: cmp.dataset.title }]);
        say(on ? t('txtCmpOff', 'Scos din comparație') : t('txtCmpOn', 'Adăugat la comparație'));
        window.podregTrack?.(on ? 'compare_remove' : 'compare_add', { item_id: cmp.dataset.id });
        sync();
    } else if (clear) {
        write(CMP, []);
        sync();
    }
});
window.addEventListener('storage', sync);
sync();
