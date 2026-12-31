// Utilitar pas-cu-pas pentru fluxul Tiny 22 (ține sesiunea în STATE). STEPS = JSON listă de pași:
// {goto:'/cale/'} {fill:{sel:val}} {check:[sel]} {select:{sel:val}} {click:sel} {dbl:sel} {shot:'nume'} {dump:true} {text:true} {upload:{sel:fișier}}
const { BASE, launch, shot, watch } = require('./lib'); const fs = require('fs');
(async () => { const b = await launch(); const st = process.env.STATE; const w = +(process.env.W || 390);
  const ctx = await b.newContext({ viewport: { width: w, height: w < 700 ? 780 : 900 }, isMobile: w < 700, hasTouch: w < 700, storageState: st && fs.existsSync(st) ? st : undefined });
  const page = await ctx.newPage(); const errs = []; watch(page, errs);
  for (const s of JSON.parse(process.env.STEPS)) {
    if (s.goto) { const r = await page.goto(s.goto.startsWith('http') ? s.goto : BASE + s.goto, { waitUntil: 'networkidle' }); console.log('GOTO', s.goto, r.status(), page.url().replace(BASE, '')); }
    if (s.fill) for (const [k, v] of Object.entries(s.fill)) await page.fill(k, v);
    if (s.select) for (const [k, v] of Object.entries(s.select)) await page.selectOption(k, v);
    if (s.check) for (const k of s.check) await page.locator(k).first().check({ force: true });
    if (s.upload) for (const [k, v] of Object.entries(s.upload)) await page.setInputFiles(k, v);
    if (s.click) { await Promise.all([page.waitForLoadState('networkidle').catch(() => { }), page.locator(s.click).first().click()]); await page.waitForTimeout(700); console.log('CLICK', s.click, '→', page.url().replace(BASE, '')); }
    if (s.dbl) { await page.locator(s.dbl).first().dblclick(); await page.waitForLoadState('networkidle').catch(() => { }); await page.waitForTimeout(1200); console.log('DBL', s.dbl, '→', page.url().replace(BASE, '')); }
    if (s.shot) await shot(page, s.shot, { full: !!s.full });
    if (s.text) console.log('TEXT', (await page.locator('main').innerText()).replace(/\n+/g, ' ¦ ').slice(0, s.text === true ? 2500 : s.text));
    if (s.dump) console.log('FORM', (await page.evaluate(() => [...document.querySelectorAll('main form')].map(f => 'FORM ' + f.method + ' ' + f.getAttribute('action') + '\n  ' + [...f.querySelectorAll('input:not([type=hidden]),select,textarea,button')].map(e => `${e.tagName.toLowerCase()}[${e.type || ''}] name=${e.name}${e.id ? ' #' + e.id : ''}${e.value && /radio|checkbox|submit/.test(e.type) ? ' =' + e.value : ''}${e.required ? ' *' : ''}${e.tagName === 'BUTTON' ? ' "' + e.innerText.trim() + '"' : ''}`).join('\n  ')).join('\n'))));
    if (s.metrics) console.log('METRICS', JSON.stringify(await page.evaluate(() => ({ ovf: document.documentElement.scrollWidth - document.documentElement.clientWidth, h1: document.querySelectorAll('h1').length, alerts: [...document.querySelectorAll('[role=alert],[aria-invalid=true],.field-error,.error')].map(e => (e.id || e.name || '') + ':' + e.innerText.trim().slice(0, 60)) }))));
  }
  if (st) await ctx.storageState({ path: st }); console.log('ERRS', JSON.stringify(errs)); await b.close(); })();
