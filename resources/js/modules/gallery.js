/* Galerie model: exterior / interior / plan, schimbare fluidă, lightbox accesibil (<dialog>: focus trap + Escape native). */
export default function gallery(root) {
    const main = root.querySelector('[data-gallery-main]');
    const mainLink = main?.querySelector('a');
    const mainImg = main?.querySelector('img');
    const thumbs = [...root.querySelectorAll('[data-gallery-thumbs] a')];
    const tabs = root.querySelector('[data-gallery-tabs]');
    if (!main || !mainLink) return;
    const L = root.dataset;
    let index = 0;
    const single = !thumbs.length; // o singură fotografie: doar lightbox
    if (single) mainLink.dataset.alt = mainImg.alt;
    let visible = single ? [mainLink] : thumbs;

    function show(i, focusThumb = false) {
        index = (i + visible.length) % visible.length;
        if (single) return;
        const a = visible[index];
        thumbs.forEach((t) => t.setAttribute('aria-current', t === a ? 'true' : 'false'));
        main.classList.add('is-swapping');
        main.classList.toggle('is-plan', a.dataset.collection === 'plan');
        const swap = () => {
            main.querySelectorAll('source').forEach((s) => s.remove());
            mainImg.srcset = a.dataset.srcset || '';
            mainImg.src = a.dataset.src;
            mainImg.alt = a.dataset.alt || '';
            mainLink.href = a.href;
            const done = () => main.classList.remove('is-swapping');
            mainImg.decode ? mainImg.decode().then(done, done) : done();
        };
        setTimeout(swap, matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 140);
        if (focusThumb) a.focus();
        a.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
    }

    thumbs.forEach((a) =>
        a.addEventListener('click', (e) => {
            e.preventDefault();
            show(visible.indexOf(a));
            window.podregTrack?.('gallery_view', { collection: a.dataset.collection });
        }),
    );

    if (tabs) {
        tabs.hidden = false;
        tabs.addEventListener('click', (e) => {
            const b = e.target.closest('button[data-tab]');
            if (!b) return;
            tabs.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
            visible = thumbs.filter((t) => b.dataset.tab === 'all' || t.dataset.collection === b.dataset.tab);
            thumbs.forEach((t) => (t.parentElement.hidden = !visible.includes(t)));
            show(0);
        });
    }

    // lightbox
    let dialog;
    function build() {
        dialog = document.createElement('dialog');
        dialog.className = 'lightbox on-dark';
        dialog.setAttribute('aria-label', L.txtDialog || 'Galerie foto');
        dialog.innerHTML = `
            <div class="lightbox__bar">
                <span class="small nums" data-count aria-live="polite"></span>
                <span>
                    <button type="button" class="icon-btn" data-prev aria-label="${L.txtPrev || 'Fotografia anterioară'}">←</button>
                    <button type="button" class="icon-btn" data-next aria-label="${L.txtNext || 'Fotografia următoare'}">→</button>
                    <button type="button" class="icon-btn" data-zoom aria-pressed="false">${L.txtZoom || 'Mărește'}</button>
                    <button type="button" class="icon-btn" data-close>${L.txtClose || 'Închide'} ✕</button>
                </span>
            </div>
            <div class="lightbox__stage" data-stage tabindex="0"><img alt=""></div>
            <p class="lightbox__caption" data-caption></p>`;
        document.body.append(dialog);
        const stage = dialog.querySelector('[data-stage]');
        const zoomBtn = dialog.querySelector('[data-zoom]');
        const setZoom = (on) => {
            stage.classList.toggle('is-zoomed', on);
            zoomBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            zoomBtn.textContent = on ? L.txtZoomOut || 'Micșorează' : L.txtZoom || 'Mărește';
        };
        dialog.render = () => {
            const a = visible[index];
            const img = stage.querySelector('img');
            img.src = a.href;
            // fără text alternativ în date: numele galeriei + poziția, ca fotografia mărită să nu rămână mută (QA m11)
            img.alt = a.dataset.alt || a.dataset.caption || `${L.txtDialog || 'Galerie foto'} — ${index + 1} / ${visible.length}`;
            dialog.querySelector('[data-caption]').textContent = a.dataset.caption || a.dataset.alt || '';
            dialog.querySelector('[data-prev]').hidden = dialog.querySelector('[data-next]').hidden = visible.length < 2;
            dialog.querySelector('[data-count]').textContent = `${index + 1} / ${visible.length}`;
            setZoom(false);
        };
        dialog.querySelector('[data-prev]').onclick = () => (show(index - 1), dialog.render());
        dialog.querySelector('[data-next]').onclick = () => (show(index + 1), dialog.render());
        dialog.querySelector('[data-close]').onclick = () => dialog.close();
        zoomBtn.onclick = () => setZoom(!stage.classList.contains('is-zoomed'));
        stage.querySelector('img').onclick = () => setZoom(!stage.classList.contains('is-zoomed'));
        dialog.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowLeft') (show(index - 1), dialog.render());
            if (e.key === 'ArrowRight') (show(index + 1), dialog.render());
            if (e.key !== 'Tab') return;
            // focusul rămâne în dialog: fără asta, Tab după ultimul control iese în interfața browserului (QA m11)
            const stops = [...dialog.querySelectorAll('button:not([hidden]):not([disabled]), [tabindex="0"]')].filter((el) => el.offsetParent !== null);
            if (!stops.length) return;
            const first = stops[0];
            const last = stops[stops.length - 1];
            const active = document.activeElement;
            if (e.shiftKey && (active === first || !dialog.contains(active))) (e.preventDefault(), last.focus());
            else if (!e.shiftKey && (active === last || !dialog.contains(active))) (e.preventDefault(), first.focus());
        });
        dialog.addEventListener('click', (e) => e.target === dialog && dialog.close());
        dialog.addEventListener('close', () => {
            window.PodregSurfaces?.unregister('lightbox');
            mainLink.focus();
        });
    }
    mainLink.addEventListener('click', (e) => {
        if (typeof HTMLDialogElement === 'undefined') return; // fără <dialog>: linkul deschide fotografia
        e.preventDefault();
        if (!dialog) build();
        dialog.render();
        dialog.showModal();
        window.PodregSurfaces?.register('lightbox', dialog, { layer: 'dialog' });
        window.podregTrack?.('gallery_zoom', {});
    });
}
