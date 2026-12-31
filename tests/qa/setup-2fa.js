// Configurează 2FA (aplicație) pentru un cont local care îl are impus și salvează sesiunea + secretul în QA_STATE_DIR. node setup-2fa.js <email> <parolă>
const { BASE, launch, shot } = require('./lib'); const { login } = require('./admin-lib'); const { totp } = require('./totp'); const fs = require('fs'); const path = require('path'); const os = require('os');
(async () => { const [email, pw] = process.argv.slice(2); const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const p = await login(ctx, email, pw, { fresh: true }); console.log('landed', p.url());
  if (!p.url().includes('multi-factor')) { console.log('2FA NU este impus sau e deja configurat'); await b.close(); return; }
  await p.getByRole('button', { name: 'Configurează' }).first().click(); await p.waitForTimeout(1500);
  const dlg = p.locator('.fi-modal-window:visible'); const secret = (await dlg.innerText()).match(/\b[A-Z2-7]{16,32}\b/)[0];
  await dlg.locator('[id$=".code"]').fill(totp(secret)); await dlg.locator('[id$=".password"]').fill(pw);
  await p.getByRole('button', { name: 'Pasul următor' }).click({ timeout: 5000 }).catch(e => console.log('fără „Pasul următor”:', String(e).slice(0, 80))); await p.waitForTimeout(2500);
  let t = (await p.locator('body').innerText()).replace(/\n+/g, ' ¦ '); console.log(t.slice(0, 600));
  const dlg2 = p.locator('.fi-modal-window:visible'); if (await dlg2.count()) { console.log('MODAL2', (await dlg2.innerText()).slice(0, 300)); await dlg2.locator('button').last().click().catch(() => { }); await p.waitForTimeout(1500); }
  await p.goto(BASE + '/admin', { waitUntil: 'networkidle' }); console.log('acum', p.url());
  const dir = process.env.QA_STATE_DIR || path.join(os.tmpdir(), 'podreg-qa-state'); const base = path.join(dir, email.replace(/[^a-z0-9]/gi, '_'));
  fs.writeFileSync(base + '.json', JSON.stringify(await ctx.storageState())); fs.writeFileSync(base + '.totp', secret); await b.close(); })();
