// Aplică discount (TYPE=percent|amount|none; VALUE) pe oferta OFFER și afișează totalurile din ecran.
const { BASE, launch, shot } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await login(ctx, 'vanzari.qa@podreg.test', 'parola-qa-locala-1'); const id = process.env.OFFER || 1;
  await page.goto(BASE + `/admin/crm/oferte/${id}/editeaza`, { waitUntil: 'networkidle' });
  console.log('opts', await page.locator('[id="form.discount_type"] option').evaluateAll(o => o.map(x => x.value + ':' + x.text)));
  await page.selectOption('[id="form.discount_type"]', process.env.TYPE || 'percent'); await page.waitForTimeout(2000);
  const ids = await page.evaluate(() => [...document.querySelectorAll('main input')].map(e => e.id).filter(i => /discount/.test(i))); console.log(ids);
  if (ids[0]) { await page.locator(`[id="${ids[0]}"]`).fill(process.env.VALUE || '7,5'); await page.locator(`[id="${ids[0]}"]`).blur(); await page.waitForTimeout(500); }
  if (process.env.VAT_MODE) { await page.selectOption('[id="form.vat_mode"]', process.env.VAT_MODE); await page.waitForTimeout(600); }
  if (process.env.CURRENCY) { await page.selectOption('[id="form.currency"]', process.env.CURRENCY); await page.waitForTimeout(600); }
  await page.getByRole('button', { name: 'Salvare' }).last().click(); await page.waitForTimeout(2500);
  console.log('URL', page.url(), (await page.locator('.fi-no-notification, .fi-fo-field-wrp-error-message').allInnerTexts()).join(' | '));
  await page.goto(BASE + `/admin/crm/oferte/${id}`, { waitUntil: 'networkidle' });
  const t = (await page.locator('main').innerText()).replace(/\n+/g, ' ¦ '); console.log(t.slice(t.indexOf('Subtotal') - 200, t.indexOf('Document')));
  if (process.env.SHOT) await shot(page, process.env.SHOT, { full: true }); await b.close(); })();
