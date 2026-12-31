// „Trimite clientului” pe oferta OFFER (dublu click pe confirmare) — verifică în bază/outbox că pleacă un singur e-mail.
const { BASE, launch, shot } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await login(ctx, 'vanzari.qa@podreg.test', 'parola-qa-locala-1'); const id = process.env.OFFER || 1;
  await page.goto(BASE + `/admin/crm/oferte/${id}`, { waitUntil: 'networkidle' });
  await page.getByRole('button', { name: 'Trimite clientului' }).first().click(); await page.waitForTimeout(1200);
  const dlg = page.locator('.fi-modal-window:visible').first(); console.log('MODAL', (await dlg.innerText()).replace(/\n+/g, ' ¦ ').slice(0, 900));
  await shot(page, 'admin-sales-oferta-trimite-modal');
  const btns = await dlg.locator('button').allInnerTexts(); console.log(btns);
  await dlg.locator('button[type=submit], .fi-modal-footer button').first().dblclick(); await page.waitForTimeout(3000);
  console.log((await page.locator('.fi-no-notification').allInnerTexts()).join(' | '));
  await page.goto(BASE + `/admin/crm/oferte/${id}`, { waitUntil: 'networkidle' });
  const t = (await page.locator('main').innerText()).replace(/\n+/g, ' ¦ '); console.log(t.slice(0, 250), '...', t.slice(t.indexOf('Trimitere și link privat')));
  console.log((await page.evaluate(() => [...document.querySelectorAll('main button, main a.fi-btn')].filter(e => e.offsetParent).map(e => (e.innerText || '').trim()).filter(Boolean))).join(' | '));
  await shot(page, 'admin-sales-oferta-trimisa', { full: true }); await b.close(); })();
