/*
 | „De la buștean la casă”: cadre sincronizate la derulare (IntersectionObserver), control manual și pauză.
 | Fără JS, pe ecrane înguste sau cu prefers-reduced-motion rămâne lista statică din HTML.
 */
export default function scene(root) {
    const wide = matchMedia('(min-width: 60rem)');
    const calm = matchMedia('(prefers-reduced-motion: reduce)');
    const frames = [...root.querySelectorAll('[data-frame]')];
    const stage = root.querySelector('[data-scene-stage]');
    if (!frames.length || !stage || !('IntersectionObserver' in window)) return;
    let active = 0;
    let paused = false;
    let io;

    frames.forEach((f, i) => {
        const pic = f.querySelector('.pic')?.cloneNode(true);
        if (pic) {
            pic.dataset.stageFor = i;
            pic.querySelectorAll('img').forEach((img) => (img.loading = i ? 'lazy' : 'eager'));
            stage.append(pic);
        }
    });
    const progress = Object.assign(document.createElement('div'), { className: 'scene__progress', innerHTML: '<i></i>' });
    progress.setAttribute('aria-hidden', 'true');
    stage.append(progress);

    function set(i) {
        active = Math.max(0, Math.min(frames.length - 1, i));
        frames.forEach((f, k) => f.classList.toggle('is-active', k === active));
        stage.querySelectorAll('[data-stage-for]').forEach((p) => p.classList.toggle('is-active', +p.dataset.stageFor === active));
        progress.style.setProperty('--p', (active + 1) / frames.length);
        const count = root.querySelector('[data-scene-count]');
        if (count) count.textContent = `${active + 1} / ${frames.length}`;
    }

    function enable() {
        const on = wide.matches && !calm.matches;
        root.classList.toggle('is-live', on);
        io?.disconnect();
        if (!on) return;
        io = new IntersectionObserver(
            (entries) => entries.forEach((en) => en.isIntersecting && !paused && set(frames.indexOf(en.target))),
            { rootMargin: '-45% 0px -45% 0px' },
        );
        frames.forEach((f) => io.observe(f));
        set(active);
    }

    const go = (i) => {
        set(i);
        frames[active].scrollIntoView({ behavior: 'smooth', block: 'center' });
    };
    root.querySelector('[data-scene-prev]')?.addEventListener('click', () => go(active - 1));
    root.querySelector('[data-scene-next]')?.addEventListener('click', () => go(active + 1));
    const pause = root.querySelector('[data-scene-pause]');
    pause?.addEventListener('click', () => {
        paused = !paused;
        pause.setAttribute('aria-pressed', paused ? 'true' : 'false');
        pause.textContent = paused ? pause.dataset.txtResume : pause.dataset.txtPause;
    });
    wide.addEventListener('change', enable);
    calm.addEventListener('change', enable);
    enable();
}
