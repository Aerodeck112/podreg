const { BASE, launch, shot, watch } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await login(ctx, 'vanzari.qa@podreg.test', 'parola-qa-locala-1'); const errs = []; watch(page, errs);
  await page.goto(BASE + '/admin/crm/cereri/' + (process.env.LEAD || 1), { waitUntil: 'networkidle' });
  await page.getByRole('button', { name: 'Creează deviz' }).first().click(); await page.waitForTimeout(1200);
  const dlg = page.locator('.fi-modal-window:visible').first();
  await dlg.getByRole('button', { name: 'Executați' }).dblclick(); // dublu click: tot o singură ofertă?
  await page.waitForLoadState('networkidle'); await page.waitForTimeout(2500);
  console.log('URL', page.url());
  console.log((await page.evaluate(() => [...document.querySelectorAll('main button, main a.fi-btn, main a.fi-link, main [role=tab]')].filter(e => e.offsetParent).map(e => (e.innerText || e.getAttribute('aria-label') || e.title || '').trim().replace(/\s+/g, ' ').slice(0, 50)).filter(Boolean))).join(' | '));
  console.log((await page.locator('main').innerText()).replace(/\n+/g, ' ¦ ').slice(0, 5000));
  console.log('LABELS', (await page.evaluate(() => [...document.querySelectorAll('main label')].map(l => l.innerText.trim())).catch(() => [])).join(' | '));
  await shot(page, 'admin-sales-oferta-editare', { full: true });
  console.log(JSON.stringify(errs.filter(e => !/ui-avatars/.test(JSON.stringify(e))))); await b.close(); })();
