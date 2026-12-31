// Verificări de accesibilitate fără axe: etichete, nume accesibile, alt, id-uri duplicate, contrast calculat (WCAG), focus vizibil la Tab, reduced-motion.
const { BASE, launch, shot } = require('./lib');
const PAGES = (process.env.PAGES || '/,/cabane-case-lemn/,/cabane-case-lemn/poiana-marului/,/configurator-cabane-lemn/,/contact/,/tiny-house-22/,/tiny-house-22/livrare/,/cos/,/politica-de-confidentialitate/').split(',');
(async () => { const b = await launch(); const out = [];
  for (const w of (process.env.WIDTHS || '390,1440').split(',').map(Number)) for (const path of PAGES) {
    const ctx = await b.newContext({ viewport: { width: w, height: 850 }, isMobile: w < 700, hasTouch: w < 700, reducedMotion: 'reduce', storageState: process.env.STATE || undefined }); const p = await ctx.newPage();
    await p.goto(BASE + path, { waitUntil: 'networkidle' }); const c = p.locator('[data-consent-choice=necessary]'); if (await c.count() && await c.isVisible()) await c.click(); await p.waitForTimeout(300);
    const r = await p.evaluate(() => {
      const vis = el => { const s = getComputedStyle(el), b = el.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && b.width > 0 && b.height > 0 && +s.opacity > 0; };
      const name = el => (el.getAttribute('aria-label') || (el.getAttribute('aria-labelledby') || '').split(' ').map(i => (document.getElementById(i) || {}).innerText || '').join(' ') || (el.labels && [...el.labels].map(l => l.innerText).join(' ')) || el.innerText || el.getAttribute('title') || el.getAttribute('alt') || (el.querySelector && el.querySelector('img[alt]') || { alt: '' }).alt || el.value || '').trim();
      const d = el => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (el.name ? '[name=' + el.name + ']' : '') + '.' + String(el.className).split(' ')[0];
      const unlabeled = [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]),select,textarea')].filter(e => !(e.name === 'website') && !name(e) && !e.closest('label')).map(d);
      const hp = [...document.querySelectorAll('input[name=website]')].map(e => { const w = e.closest('.hp') || e.parentElement; return (w.getAttribute('aria-hidden') === 'true' || e.getAttribute('aria-hidden') === 'true') ? 'ok' : 'honeypot fără aria-hidden'; });
      const unnamed = [...document.querySelectorAll('a[href],button,[role=button],summary')].filter(vis).filter(e => !name(e)).map(d);
      const noAlt = [...document.querySelectorAll('img:not([alt])')].map(i => (i.getAttribute('src') || '').split('/').pop());
      const emptyAltContent = [...document.querySelectorAll('main img[alt=""]')].filter(vis).filter(i => !i.closest('[aria-hidden=true]')).length;
      const ids = {}; document.querySelectorAll('[id]').forEach(e => ids[e.id] = (ids[e.id] || 0) + 1); const dupIds = Object.entries(ids).filter(([k, v]) => v > 1).map(([k, v]) => k + '×' + v);
      const lum = c => { const a = c.map(v => { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * a[0] + .7152 * a[1] + .0722 * a[2]; };
      const parse = s => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[, /]+/).map(Number); return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1]; };
      const bgOf = el => { let acc = null; for (let e = el; e; e = e.parentElement) { const s = getComputedStyle(e); if (s.backgroundImage && s.backgroundImage !== 'none') return null; const c = parse(s.backgroundColor); if (c && c[3] > 0) { if (c[3] >= 1) return c.slice(0, 3); return null; } } return [255, 255, 255]; };
      const fails = {}; let checked = 0, skipped = 0;
      for (const el of document.querySelectorAll('body *')) { if (!vis(el)) continue; const own = [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim().length > 1); if (!own) continue; if (el.closest('.sr-only,[aria-hidden=true]')) continue;
        const s = getComputedStyle(el); const fg = parse(s.color); const bg = bgOf(el); if (!fg || !bg) { skipped++; continue; } checked++;
        const f = fg[3] < 1 ? fg.slice(0, 3).map((v, i) => v * fg[3] + bg[i] * (1 - fg[3])) : fg.slice(0, 3); const L1 = lum(f), L2 = lum(bg); const ratio = (Math.max(L1, L2) + .05) / (Math.min(L1, L2) + .05);
        const size = parseFloat(s.fontSize), bold = +s.fontWeight >= 700; const large = size >= 24 || (size >= 18.66 && bold); const need = large ? 3 : 4.5;
        if (ratio < need) { const k = `${s.color} pe rgb(${bg.join(', ')}) = ${ratio.toFixed(2)} (necesar ${need})`; (fails[k] = fails[k] || []).push(d(el) + ' "' + el.innerText.trim().slice(0, 30) + '"'); } }
      const motion = [...document.querySelectorAll('body *')].filter(vis).filter(e => { const s = getComputedStyle(e); const dur = t => t.split(',').some(x => parseFloat(x) > 0.02); return (s.animationName !== 'none' && dur(s.animationDuration)) || false; }).slice(0, 5).map(d);
      return { lang: document.documentElement.lang, skip: !!document.querySelector('a[href^="#"][class*=skip], a.skip-link, a[href="#main"], a[href="#continut"]'), main: document.querySelectorAll('main').length, navLabeled: [...document.querySelectorAll('nav')].map(n => n.getAttribute('aria-label') || '(fără)'), unlabeled, hp: [...new Set(hp)], unnamed, noAlt, emptyAltContent, dupIds, contrast: { checked, skipped, fails: Object.entries(fails).map(([k, v]) => k + ' ← ' + v.slice(0, 3).join(' | ') + (v.length > 3 ? ` (+${v.length - 3})` : '')) }, motionUnderReduce: motion, scrollBehavior: getComputedStyle(document.documentElement).scrollBehavior };
    });
    // Tab: focus vizibil?
    const focus = []; await p.evaluate(() => window.scrollTo(0, 0)); await p.locator('body').click({ position: { x: 1, y: 1 } }).catch(() => { });
    for (let i = 0; i < +(process.env.TABS || 30); i++) { await p.keyboard.press('Tab'); const f = await p.evaluate(() => { const e = document.activeElement; if (!e || e === document.body) return null; const s = getComputedStyle(e); const b = e.getBoundingClientRect(); const ring = (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || (s.boxShadow && s.boxShadow !== 'none'); const inView = b.bottom > 0 && b.top < innerHeight; const hiddenTarget = b.width === 0 || b.height === 0;
        let covered = false; if (inView && !hiddenTarget) { const t = document.elementFromPoint(Math.min(innerWidth - 1, Math.max(0, b.left + b.width / 2)), Math.min(innerHeight - 1, Math.max(0, b.top + b.height / 2))); covered = !!t && !e.contains(t) && !t.contains(e) && getComputedStyle(t.closest('[style],[class]') || t).position !== 'static' && !(e.labels && [...e.labels].some(l => l.contains(t))); }
        return { el: e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + '.' + String(e.className).split(' ')[0] + ' "' + (e.innerText || e.getAttribute('aria-label') || e.name || '').trim().slice(0, 20) + '"', ring, inView, hiddenTarget, covered }; });
      if (f) focus.push(f); }
    r.focusNoRing = focus.filter(f => !f.ring).map(f => f.el); r.focusOffscreen = focus.filter(f => !f.inView || f.hiddenTarget).map(f => f.el); r.focusCovered = focus.filter(f => f.covered).map(f => f.el); r.firstStops = focus.slice(0, 4).map(f => f.el);
    out.push({ w, path, ...r }); await ctx.close(); }
  console.log(JSON.stringify(out, null, 1)); await b.close(); })();
