// Editează oferta (OFFER=id) ca vânzări: cotă TVA 21%, linie 3,33 × 199,99, linie opțională, discount 7,5%, transport 1.234,56; salvează și citește totalurile.
// Calcul de mână așteptat: 56.960,00 + 665,97 = 57.625,97; discount 4.321,95; +transport 1.234,56 = 54.538,58; TVA 21% 11.453,10; total 65.991,68.
const { BASE, launch, shot, watch } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, acceptDownloads: true });
  const page = await login(ctx, 'vanzari.qa@podreg.test', 'parola-qa-locala-1'); const errs = []; watch(page, errs);
  const id = process.env.OFFER || 1;
  await page.goto(BASE + `/admin/crm/oferte/${id}/editeaza`, { waitUntil: 'networkidle' });
  const set = async (sel, v) => { const l = page.locator(sel); await l.fill(v); await l.blur(); await page.waitForTimeout(350); };
  await set('[id="form.vat_rate"]', '21');
  for (const [q, p, d, opt] of [['3,33', '199,99', 'Linie de test QA (3,33 × 199,99)', false], ['1', '1000,00', 'Opțional nebifat QA', true]]) {
    await page.getByRole('button', { name: 'Adaugă linie' }).click(); await page.waitForTimeout(900);
    const last = async f => page.locator(`[id^="form.lines."][id$=".${f}"]`).last();
    await (await last('qty')).fill(q); await (await last('unit_price')).fill(p); await (await last('description')).fill(d); await (await last('unit')).fill('buc');
    if (opt) { const cb = page.locator('[id^="form.lines."][id$=".is_optional"]').last(); await cb.check().catch(async () => cb.click()); await page.waitForTimeout(600);
      const sel = page.locator('[id^="form.lines."][id$=".is_selected"]').last(); if (await sel.count() && await sel.isChecked().catch(() => false)) await sel.uncheck().catch(() => sel.click()); }
  }
  await page.selectOption('[id="form.discount_type"]', { index: 1 }); await page.waitForTimeout(800);
  console.log('discount inputs', await page.evaluate(() => [...document.querySelectorAll('[id^="form.discount"]')].map(e => e.id)));
  await set('[id="form.discount_value"]', '7,5').catch(e => console.log('no discount_value', String(e).slice(0, 80)));
  await set('[id="form.transport_amount"]', '1234,56');
  await shot(page, 'admin-sales-oferta-editare-completata', { full: true });
  await page.getByRole('button', { name: 'Salvare' }).last().click(); await page.waitForTimeout(2500);
  console.log('URL', page.url(), (await page.locator('.fi-no-notification, .fi-fo-field-wrp-error-message').allInnerTexts()).join(' | '));
  await page.goto(BASE + `/admin/crm/oferte/${id}`, { waitUntil: 'networkidle' });
  console.log((await page.evaluate(() => [...document.querySelectorAll('main button, main a.fi-btn, main a.fi-link')].filter(e => e.offsetParent).map(e => (e.innerText || e.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 40) + (e.href ? '→' + e.getAttribute('href').replace(location.origin, '') : '')).filter(Boolean))).join(' | '));
  console.log((await page.locator('main').innerText()).replace(/\n+/g, ' ¦ ').slice(0, 3500));
  await shot(page, 'admin-sales-oferta-vizualizare', { full: true });
  console.log(JSON.stringify(errs.filter(e => !/ui-avatars/.test(JSON.stringify(e))))); await b.close(); })();
