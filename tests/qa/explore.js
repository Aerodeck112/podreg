// Utilitar: autentificare + deschidere URL admin, listă de butoane/linkuri vizibile și captură. node explore.js <email> <parola> <cale> <numeCaptură>
const { BASE, launch, shot, watch } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const [email, pw, p, name] = process.argv.slice(2); const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await login(ctx, email, pw); const errs = []; watch(page, errs);
  const r = await page.goto(BASE + p, { waitUntil: 'networkidle' }); await page.waitForTimeout(500);
  console.log(r.status(), page.url());
  console.log((await page.evaluate(() => [...document.querySelectorAll('main button, main a.fi-btn, main a.fi-link, main [role=tab]')].filter(e => e.offsetParent).map(e => e.tagName + ':' + (e.innerText || e.getAttribute('aria-label') || e.title || '').trim().replace(/\s+/g, ' ').slice(0, 50)).filter(Boolean))).join(' | '));
  console.log((await page.locator('main').innerText()).replace(/\n+/g, ' ¦ ').slice(0, +(process.env.LEN || 2500)));
  if (name) await shot(page, name, { full: true }); console.log(JSON.stringify(errs)); await b.close(); })();
