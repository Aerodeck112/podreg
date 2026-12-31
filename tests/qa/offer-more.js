// Deschide meniul „Mai multe” al ofertei și (opțional) apasă acțiunea ACTION, confirmând modalul.
const { BASE, launch, shot } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await login(ctx, process.env.EMAIL || 'vanzari.qa@podreg.test', process.env.PW || 'parola-qa-locala-1');
  await page.goto(BASE + (process.env.PATHX || `/admin/crm/oferte/${process.env.OFFER || 1}`), { waitUntil: 'networkidle' });
  await page.getByRole('button', { name: 'Mai multe' }).first().click(); await page.waitForTimeout(600);
  console.log('MENU', (await page.locator('.fi-dropdown-panel:visible').innerText()).replace(/\n+/g, ' | '));
  if (process.env.ACTION) { await page.locator('.fi-dropdown-panel:visible').getByText(process.env.ACTION, { exact: false }).first().click(); await page.waitForTimeout(1200);
    const dlg = page.locator('.fi-modal-window:visible').first(); if (await dlg.count()) { console.log('MODAL', (await dlg.innerText()).replace(/\n+/g, ' ¦ ').slice(0, 600)); if (process.env.FILL) for (const [k, v] of Object.entries(JSON.parse(process.env.FILL))) await dlg.locator(`[id="${k}"]`).fill(v);
      await shot(page, 'admin-modal-' + process.env.ACTION.replace(/\W+/g, '-').toLowerCase()); await dlg.locator('.fi-modal-footer button').filter({ hasNotText: 'Anulare' }).first().click(); await page.waitForTimeout(2500); }
    console.log('NOTIF', (await page.locator('.fi-no-notification').allInnerTexts()).join(' | '), 'URL', page.url()); }
  await b.close(); })();
