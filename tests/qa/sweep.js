// Baleiaj responsive: 4 lățimi × pagini-cheie. Verifică overflow, H1, erori consolă/5xx, ținte de atingere,
// imagini fără dimensiuni rezervate, suprapuneri între elementele fixe. Scrie JSON la stdout + capturi.
const { BASE, launch, shot, watch } = require('./lib');
const PAGES = (process.env.PAGES || '/,/cabane-case-lemn/,/cabane-case-lemn/poiana-marului/,/tiny-house-23/,/configurator-cabane-lemn/,/contact/,/tiny-house-22/,/tiny-house-22/livrare/,/cos/,/politica-de-confidentialitate/,/pagina-care-nu-exista/').split(',');
const WIDTHS = (process.env.WIDTHS || '360,390,768,1440').split(',').map(Number);
const ENGINE = process.env.ENGINE || 'chromium';
(async () => {
  let browser;
  try { browser = await launch(ENGINE); } catch (e) { console.log(JSON.stringify({ engine: ENGINE, unavailable: String(e).slice(0, 200) })); return; }
  const out = [];
  for (const w of WIDTHS) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w < 700 ? 780 : 900 }, isMobile: ENGINE === 'chromium' && w < 700, hasTouch: w < 700, deviceScaleFactor: 1 });
    for (const p of PAGES) {
      const page = await ctx.newPage(); const errs = []; watch(page, errs);
      const resp = await page.goto(BASE + p, { waitUntil: 'networkidle' }).catch(e => ({ status: () => 'ERR ' + e }));
      await page.waitForTimeout(400);
      const r = await page.evaluate(() => {
        const de = document.documentElement, vw = de.clientWidth;
        const vis = el => { const s = getComputedStyle(el), b = el.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && b.width > 0 && b.height > 0; };
        const wide = [...document.querySelectorAll('body *')].filter(el => { const b = el.getBoundingClientRect(); return vis(el) && (b.right > vw + 1 || b.left < -1) && getComputedStyle(el).position !== 'fixed'; })
          .filter(el => { let a = el.parentElement; while (a && a !== document.body) { const s = getComputedStyle(a); if (/(auto|scroll|hidden|clip)/.test(s.overflowX)) return false; a = a.parentElement; } return true; })
          .slice(0, 5).map(el => el.tagName + '.' + String(el.className).slice(0, 50));
        const small = [...document.querySelectorAll('a.btn, button, input:not([type=hidden]), select, textarea, [role=button], summary, nav a, .btn')].filter(vis)
          .map(el => ({ el, b: el.getBoundingClientRect() })).filter(({ el, b }) => {
            if (el.type === 'checkbox' || el.type === 'radio') { const l = el.closest('label'); if (l) { const lb = l.getBoundingClientRect(); return lb.height < 44; } }
            return b.height < 43.5 || b.width < 43.5; })
          .map(({ el, b }) => `${el.tagName}${el.id ? '#' + el.id : ''}.${String(el.className).slice(0, 40)} "${(el.innerText || el.value || el.getAttribute('aria-label') || '').trim().slice(0, 25)}" ${Math.round(b.width)}x${Math.round(b.height)}`);
        const imgs = [...document.querySelectorAll('img')].filter(i => !(i.getAttribute('width') && i.getAttribute('height')) && !/aspect-ratio/.test(i.getAttribute('style') || '') && getComputedStyle(i).aspectRatio === 'auto').map(i => (i.getAttribute('src') || '').slice(-60));
        const broken = [...document.querySelectorAll('img')].filter(i => i.complete && i.naturalWidth === 0 && i.loading !== 'lazy').map(i => (i.currentSrc || i.src).slice(-70));
        const fixed = [...document.querySelectorAll('body *')].filter(el => { const s = getComputedStyle(el); return (s.position === 'fixed' || s.position === 'sticky') && vis(el); })
          .map(el => { const b = el.getBoundingClientRect(); return { n: el.tagName + (el.id ? '#' + el.id : '') + '.' + String(el.className).slice(0, 40), x: Math.round(b.left), y: Math.round(b.top), w: Math.round(b.width), h: Math.round(b.height), pos: getComputedStyle(el).position }; });
        const fx = fixed.filter(f => f.pos === 'fixed'); const overlaps = [];
        for (let i = 0; i < fx.length; i++) for (let j = i + 1; j < fx.length; j++) { const a = fx[i], b = fx[j];
          const ea = document.querySelector(a.n.split('.')[0].includes('#') ? '#' + a.n.split('#')[1].split('.')[0] : null || 'x-none');
          if (a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h) overlaps.push(a.n + ' ∩ ' + b.n); }
        return { title: document.title, desc: (document.querySelector('meta[name=description]') || {}).content || null, h1: [...document.querySelectorAll('h1')].filter(vis).map(h => h.innerText.trim().slice(0, 60)), h1all: document.querySelectorAll('h1').length,
          overflow: de.scrollWidth - vw, wide, small: [...new Set(small)].slice(0, 14), smallN: small.length, imgsNoDims: imgs.slice(0, 6), imgsNoDimsN: imgs.length, broken: broken.slice(0, 5), fixed: fx, overlaps };
      }).catch(e => ({ evalError: String(e) }));
      const name = `${ENGINE === 'chromium' ? '' : ENGINE + '-'}${w}-${(p.replace(/\//g, '_').replace(/^_|_$/g, '') || 'home')}`;
      await shot(page, name);
      if (process.env.FULL) await shot(page, name + '-full', { full: true });
      out.push({ w, p, status: resp.status(), ...r, errs: errs.slice(0, 6) });
      await page.close();
    }
    await ctx.close();
  }
  await browser.close();
  console.log(JSON.stringify(out, null, 1));
})();
