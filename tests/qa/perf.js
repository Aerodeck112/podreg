// Măsurători de laborator cu Playwright (NU Lighthouse): LCP, CLS, FCP, TBT aproximativ (long tasks), greutate, cereri, JS/CSS.
// Emulare mobil 390×844 DPR 2, CPU ×4, rețea ~1,6 Mbps / 150 ms RTT (apropiat de profilul „Slow 4G” al Lighthouse). Mediana a RUNS rulări (implicit 3), cache rece.
// Atenție: `php artisan serve` nu comprimă răspunsurile — coloanele *_gz sunt calculate local (gzip -9) pentru bugetul de JS.
const { BASE, launch } = require('./lib'); const zlib = require('zlib');
const PAGES = (process.env.PAGES || '/,/cabane-case-lemn/,/cabane-case-lemn/poiana-marului/,/configurator-cabane-lemn/,/tiny-house-22/').split(','); const RUNS = +(process.env.RUNS || 3);
const med = a => { const s = [...a].sort((x, y) => x - y); return s[Math.floor(s.length / 2)]; };
(async () => { const b = await launch(); const rows = [];
  for (const path of PAGES) { const runs = [];
    for (let i = 0; i < RUNS; i++) { const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, userAgent: 'Mozilla/5.0 (Linux; Android 11; moto g power) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36' });
      const p = await ctx.newPage(); const cdp = await ctx.newCDPSession(p);
      if (!process.env.NOTHROTTLE) { await cdp.send('Network.enable'); await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 150, downloadThroughput: 1.6 * 1024 * 1024 / 8, uploadThroughput: 750 * 1024 / 8 }); await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 }); }
      await p.addInitScript(() => { window.__m = { lcp: 0, cls: 0, tbt: 0, lcpEl: '' };
        new PerformanceObserver(l => { for (const e of l.getEntries()) { window.__m.lcp = e.startTime; window.__m.lcpEl = (e.element ? e.element.tagName + '.' + String(e.element.className).slice(0, 30) : '') + ' ' + (e.url || '').split('/').pop().slice(0, 50) + ' ' + e.size; } }).observe({ type: 'largest-contentful-paint', buffered: true });
        new PerformanceObserver(l => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__m.cls += e.value; }).observe({ type: 'layout-shift', buffered: true });
        new PerformanceObserver(l => { for (const e of l.getEntries()) window.__m.tbt += Math.max(0, e.duration - 50); }).observe({ type: 'longtask', buffered: true }); });
      const res = []; p.on('response', async r => { try { const body = await r.body(); const u = r.url(); res.push({ u, type: r.request().resourceType(), bytes: body.length, gz: /\.(js|css)(\?|$)/.test(u) || r.request().resourceType() === 'document' ? zlib.gzipSync(body, { level: 9 }).length : body.length, enc: r.headers()['content-encoding'] || '', cache: r.headers()['cache-control'] || '' }); } catch (e) { } });
      await p.goto(BASE + path, { waitUntil: 'load' }); await p.waitForTimeout(2500);
      const beforeInteraction = res.slice();
      await p.mouse.wheel(0, 600); await p.waitForTimeout(800); // derulare: CLS târziu
      const m = await p.evaluate(() => ({ ...window.__m, fcp: (performance.getEntriesByName('first-contentful-paint')[0] || {}).startTime || 0, dcl: performance.timing.domContentLoadedEventEnd - performance.timing.navigationStart, load: performance.timing.loadEventEnd - performance.timing.navigationStart, dom: document.querySelectorAll('*').length }));
      const sum = (f, k = 'bytes') => beforeInteraction.filter(f).reduce((a, r) => a + r[k], 0);
      runs.push({ ...m, req: beforeInteraction.length, total: sum(() => true), js: sum(r => r.type === 'script'), jsGz: sum(r => r.type === 'script', 'gz'), css: sum(r => r.type === 'stylesheet'), cssGz: sum(r => r.type === 'stylesheet', 'gz'), img: sum(r => r.type === 'image'), font: sum(r => r.type === 'font'), html: sum(r => r.type === 'document'), htmlGz: sum(r => r.type === 'document', 'gz'), third: beforeInteraction.filter(r => !r.u.startsWith(BASE)).map(r => r.u.slice(0, 60)), bigImgs: beforeInteraction.filter(r => r.type === 'image').sort((a, b) => b.bytes - a.bytes).slice(0, 3).map(r => Math.round(r.bytes / 1024) + 'K ' + r.u.split('/').pop().slice(0, 45)), noCache: beforeInteraction.filter(r => /\/build\/|\/storage\/|\/fonts\//.test(r.u) && !/max-age=\d{5,}/.test(r.cache)).length });
      await ctx.close(); }
    const k = n => Math.round(med(runs.map(r => r[n])));
    rows.push({ path, LCP_ms: k('lcp'), FCP_ms: k('fcp'), CLS: +med(runs.map(r => r.cls)).toFixed(3), TBT_ms: k('tbt'), load_ms: k('load'), requests: k('req'), total_KB: Math.round(k('total') / 1024), html_KB: Math.round(k('html') / 1024), html_gz_KB: Math.round(k('htmlGz') / 1024), js_KB: Math.round(k('js') / 1024), js_gz_KB: +(k('jsGz') / 1024).toFixed(1), css_KB: Math.round(k('css') / 1024), css_gz_KB: +(k('cssGz') / 1024).toFixed(1), img_KB: Math.round(k('img') / 1024), font_KB: Math.round(k('font') / 1024), dom: k('dom'), lcpEl: runs[0].lcpEl, bigImgs: runs[0].bigImgs, third: runs[0].third, assetsWithoutLongCache: runs[0].noCache, runsLCP: runs.map(r => Math.round(r.lcp)) }); }
  console.log(JSON.stringify(rows, null, 1)); await b.close(); })();
