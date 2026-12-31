// Acces pe roluri: pentru fiecare cont listează meniul și codul HTTP pe câteva URL-uri sensibile.
const { BASE, launch, shot } = require('./lib'); const { login, nav } = require('./admin-lib');
const USERS = JSON.parse(process.env.USERS || '[]'); // [{email,password,label}]
const URLS = (process.env.URLS || '/admin,/admin/leads,/admin/offers,/admin/orders,/admin/payments,/admin/bank-accounts,/admin/users,/admin/catalog-items,/admin/pages,/admin/settings,/admin/updates,/admin/prices').split(',');
(async () => {
  const b = await launch(); const out = {};
  for (const u of USERS) {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await login(ctx, u.email, u.password);
    const o = out[u.label] = { landed: page.url().replace(BASE, ''), nav: await nav(page), urls: {} };
    await shot(page, 'admin-' + u.label + '-dupa-login');
    for (const p of URLS) { const r = await page.goto(BASE + p, { waitUntil: 'domcontentloaded' }).catch(e => null); o.urls[p] = (r ? r.status() : 'ERR') + ' ' + page.url().replace(BASE, ''); }
    await ctx.close();
  }
  console.log(JSON.stringify(out, null, 1)); await b.close();
})();
