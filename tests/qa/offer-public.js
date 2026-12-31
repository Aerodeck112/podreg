// Pagina privată a ofertei (TOKEN): captură, răspuns „Sunt interesat” (dublu click), reîncărcare.
const { BASE, launch, shot, watch } = require('./lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 390, height: 780 }, isMobile: true }); const page = await ctx.newPage(); const errs = []; watch(page, errs);
  const r = await page.goto(BASE + '/oferta/' + process.env.TOKEN, { waitUntil: 'networkidle' }); console.log(r.status());
  console.log((await page.locator('body').innerText()).replace(/\n+/g, ' ¦ ').slice(0, 2500)); await shot(page, 'oferta-publica-390', { full: true });
  console.log('overflow', await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'h1', await page.locator('h1').count());
  if (process.env.RESPOND) { await page.fill('[name=message]', 'Răspuns QA <b>test</b>'); await page.locator(`button[value="${process.env.RESPOND}"]`).dblclick(); await page.waitForLoadState('networkidle'); await page.waitForTimeout(800);
    console.log('AFTER', page.url(), (await page.locator('body').innerText()).replace(/\n+/g, ' ¦ ').slice(0, 700)); await shot(page, 'oferta-publica-raspuns-390'); }
  console.log(JSON.stringify(errs)); await b.close(); })();
