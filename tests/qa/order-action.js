// Acțiune pe comandă în admin: EMAIL/PW, ORDER, ACTION (numele butonului), FILL={"sufixId":"valoare"}; TOTP=1 completează codul dacă se cere.
const { BASE, launch, shot } = require('./lib'); const { login } = require('./admin-lib'); const { totp } = require('./totp'); const fs = require('fs'); const path = require('path');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } }); const email = process.env.EMAIL;
  const p = await login(ctx, email, process.env.PW); await p.goto(BASE + (process.env.PATHX || `/admin/magazin/comenzi/${process.env.ORDER || 1}`), { waitUntil: 'networkidle' });
  console.log('BUTTONS', await p.evaluate(() => [...document.querySelectorAll('main button, main a.fi-btn')].filter(e => e.offsetParent).map(e => e.innerText.trim()).filter(Boolean)));
  if (!process.env.ACTION) { await b.close(); return; }
  const btn = p.getByRole('button', { name: process.env.ACTION }).first(); if (!(await btn.count())) { console.log('butonul lipsește pentru acest rol'); await b.close(); return; }
  await btn.click(); await p.waitForTimeout(1500); const dlg = p.locator('.fi-modal-window:visible').first();
  console.log('MODAL', (await dlg.innerText()).replace(/\n+/g, ' ¦ ').slice(0, 900)); console.log('INPUTS', await dlg.evaluate(d => [...d.querySelectorAll('input,select,textarea')].map(e => e.id + ':' + e.type + (e.value ? '=' + e.value : ''))));
  for (const [k, v] of Object.entries(JSON.parse(process.env.FILL || '{}'))) { const l = dlg.locator(`[id$="${k}"]`).first(); if ((await l.evaluate(e => e.tagName)) === 'SELECT') await l.selectOption(v); else await l.fill(v); await p.waitForTimeout(200); }
  if (process.env.SHOT) await shot(p, process.env.SHOT);
  const sub = dlg.locator('.fi-modal-footer button').filter({ hasNotText: 'Anulare' }).first(); if (process.env.DBL) await sub.dblclick(); else await sub.click(); await p.waitForTimeout(3000);
  console.log('NOTIF', (await p.locator('.fi-no-notification').allInnerTexts()).join(' | '), '| ERR', (await p.locator('.fi-fo-field-wrp-error-message, .fi-modal-window:visible [role=alert]').allInnerTexts()).join(' | '));
  await b.close(); })();
