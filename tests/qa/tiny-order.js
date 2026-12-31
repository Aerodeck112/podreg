// Checkout Tiny 22 (sesiunea din STATE trebuie să aibă deja coșul cu livrare verificată): eroare → starea se păstrează → manipulare sume → dublu click → pagina comenzii.
const { BASE, launch, shot, watch } = require('./lib'); const fs = require('fs');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 390, height: 780 }, isMobile: true, hasTouch: true, storageState: process.env.STATE });
  const page = await ctx.newPage(); const errs = []; watch(page, errs); const posts = [];
  page.on('response', r => { if (r.request().method() === 'POST') posts.push(r.url().replace(BASE, '') + ' ' + r.status()); });
  await page.goto(BASE + '/finalizare-comanda/', { waitUntil: 'networkidle' });
  await page.fill('#name', 'Client QA Tiny'); await page.fill('#email', process.env.EMAIL || 'qa.tiny1@example.test'); await page.fill('#phone', '0700000002');
  await page.fill('#billing-street', 'Str. Test 1'); await page.fill('#billing-city', 'Brașov'); await page.fill('#billing-county', 'Brașov'); await page.fill('#site-address', 'Teren test, nr. cad. 0000');
  await page.locator(`input[name=payment_choice][value=${process.env.PAY || 'deposit'}]`).check({ force: true });
  // fără termeni → eroare; verificăm păstrarea stării și anunțarea erorilor
  await page.locator('main form button[type=submit]').click(); await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);
  console.log('după eroare:', JSON.stringify(await page.evaluate(() => ({ name: document.querySelector('#name').value, city: document.querySelector('#billing-city').value, site: document.querySelector('#site-address').value, pay: document.querySelector('input[name=payment_choice]:checked')?.value,
    alert: [...document.querySelectorAll('[role=alert]')].map(e => e.innerText.trim().slice(0, 120)), invalid: [...document.querySelectorAll('[aria-invalid=true]')].map(e => e.name + '→' + e.getAttribute('aria-describedby')), focus: document.activeElement.tagName + '#' + document.activeElement.id }))));
  await page.locator('input[name=terms_accepted]').check({ force: true });
  await page.evaluate(() => { const f = document.querySelector('main form[action*="finalizare"]'); for (const [k, v] of [['total_minor', '100'], ['deposit_minor', '1'], ['amount_due_minor', '1'], ['price_minor', '1'], ['currency', 'EUR'], ['sku_id', '999']]) { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i); } });
  await page.locator('main form button[type=submit]').dblclick(); await page.waitForLoadState('networkidle'); await page.waitForTimeout(1500);
  console.log('URL', page.url()); console.log('POSTS', posts);
  console.log((await page.locator('main').innerText()).replace(/\n+/g, ' ¦ ').slice(0, 3500));
  console.log('FORMS', await page.evaluate(() => [...document.querySelectorAll('main form')].map(f => f.getAttribute('action') + ' ' + [...f.querySelectorAll('input:not([type=hidden]),textarea,button')].map(e => e.type + ':' + e.name + (e.accept ? '(' + e.accept + ')' : '')).join(','))));
  console.log('metrics', await page.evaluate(() => ({ ovf: document.documentElement.scrollWidth - document.documentElement.clientWidth, h1: document.querySelectorAll('h1').length, robots: document.querySelector('meta[name=robots]')?.content })));
  await shot(page, 'tiny22-comanda-390', { full: true }); await ctx.storageState({ path: process.env.STATE }); fs.writeFileSync(process.env.STATE + '.url', page.url());
  console.log(JSON.stringify(errs)); await b.close(); })();
