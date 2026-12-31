const { BASE } = require('./lib'); const fs = require('fs'); const os = require('os'); const path = require('path');
const STATE_DIR = process.env.QA_STATE_DIR || path.join(os.tmpdir(), 'podreg-qa-state'); fs.mkdirSync(STATE_DIR, { recursive: true });
// Autentificare în Filament (cu refolosirea sesiunii salvate, ca să nu lovim limita de 5 încercări/minut a formularului de login).
// Dacă rolul cere 2FA, URL-ul final va fi cel al configurării 2FA.
async function login(ctx, email, password, { fresh = false } = {}) {
  const f = path.join(STATE_DIR, email.replace(/[^a-z0-9]/gi, '_') + '.json');
  const page = await ctx.newPage();
  if (!fresh && fs.existsSync(f)) {
    await ctx.addCookies(JSON.parse(fs.readFileSync(f, 'utf8')).cookies);
    await page.goto(BASE + '/admin', { waitUntil: 'networkidle' });
    if (!page.url().includes('/admin/login')) return page;
  }
  await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
  await page.fill('input[type="email"]', email);
  await page.fill('input[type="password"]', password);
  await Promise.all([page.waitForURL(u => !String(u).endsWith('/admin/login'), { timeout: 15000 }).catch(() => { }), page.click('button[type="submit"]')]);
  await page.waitForLoadState('networkidle').catch(() => { });
  if (!page.url().includes('/admin/login')) fs.writeFileSync(f, JSON.stringify(await ctx.storageState()));
  return page;
}
async function nav(page) {
  return page.evaluate(() => [...document.querySelectorAll('.fi-sidebar a, nav a')].map(a => a.innerText.trim().replace(/\s+/g, ' ') + ' → ' + a.getAttribute('href').replace(location.origin, '')).filter((v, i, a) => a.indexOf(v) === i));
}
module.exports = { login, nav };
