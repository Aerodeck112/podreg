// Regresie QA M7 — pop-upul de campanie pe telefon (390 px). Are ASERȚIUNI: cod de ieșire 1 la primul eșec.
// Rulare: BASE=http://127.0.0.1:8021 NODE_PATH=$(npm root -g) node tests/qa/popup.js   (cere Tiny22LocalDemoSeeder)
const { BASE, launch, shot, watch } = require('./lib');
const fails = []; const ok = (cond, msg) => { console.log((cond ? '  ok   ' : '  EȘEC ') + msg); if (!cond) fails.push(msg); };
const state = p => p.evaluate(() => { const d = document.querySelector('[data-t22-dialog]'); const vis = e => !!e && !e.hidden && e.getBoundingClientRect().width > 0 && getComputedStyle(e).display !== 'none';
  if (!vis(d)) return { visible: false };
  const r = d.getBoundingClientRect(); const ov = e => { if (!vis(e)) return false; const o = e.getBoundingClientRect(); return r.left < o.right && o.left < r.right && r.top < o.bottom && o.top < r.bottom; };
  const c = d.querySelector('[data-t22-close]').getBoundingClientRect(); const a = document.activeElement;
  return { visible: true, role: d.getAttribute('role'), overFab: ov(document.querySelector('.pchat__fab')), overCookie: ov(document.querySelector('.cookie')), overActive: a && a !== document.body && !d.contains(a) && ov(a),
    overForm: [...document.querySelectorAll('[data-lead-form] input:not([type=hidden]), [data-lead-form] textarea, [data-lead-form] select, [data-lead-form] button')].some(ov), close: [Math.round(c.width), Math.round(c.height)], box: [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)] }; });
const fresh = async (b, path) => { const ctx = await b.newContext({ viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true }); const p = await ctx.newPage(); const errs = []; watch(p, errs); await p.goto(BASE + path, { waitUntil: 'networkidle' }); await p.locator('[data-consent-choice=necessary]').click(); return { ctx, p, errs }; };
const scrollTo = async (p, f) => { await p.evaluate(x => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * x), f); await p.waitForTimeout(1600); };
// derulează până apare panoul, într-o zonă fără formular de cerere
const reveal = async p => { for (const f of [0.32, 0.4, 0.5, 0.6]) { await scrollTo(p, f); if ((await state(p)).visible) return true; } return false; };
(async () => { const b = await launch();
  console.log('1) apare, nu acoperă chatul, Escape îl închide, închiderea se reține fără cookie');
  { const { ctx, p, errs } = await fresh(b, '/'); ok(!(await state(p)).visible, 'nu apare la încărcare');
    ok(await reveal(p), 'apare după derulare'); const s = await state(p); console.log('    ', JSON.stringify(s)); await shot(p, 'popup-campanie-390-home');
    ok(s.role === 'region', 'panou compact nemodal (role=region)'); ok(!s.overFab, 'nu acoperă butonul de chat'); ok(!s.overCookie, 'nu acoperă bannerul de cookies'); ok(s.close[0] >= 44 && s.close[1] >= 44, 'buton de închidere ≥ 44×44');
    ok(await p.evaluate(() => document.activeElement === document.body || !document.querySelector('[data-t22-dialog]').contains(document.activeElement)), 'nu fură focusul');
    await p.keyboard.press('Escape'); await p.waitForTimeout(400); ok(!(await state(p)).visible, 'Escape îl închide (focusul fiind în pagină)');
    const stored = await p.evaluate(() => ({ ss: sessionStorage.getItem('podreg_t22_closed'), ls: localStorage.getItem('podreg_t22_closed'), cookie: document.cookie }));
    ok(!!stored.ss, 'închiderea e reținută în sessionStorage'); ok(!stored.ls, 'fără acord: nimic persistent în localStorage'); ok(!/t22/.test(stored.cookie), 'niciun cookie de campanie');
    await p.reload({ waitUntil: 'networkidle' }); ok(!(await reveal(p)), 'după reîncărcare nu mai apare'); ok(errs.length === 0, 'fără erori în consolă ' + JSON.stringify(errs)); await ctx.close(); }
  console.log('2) butonul × îl închide și reține închiderea');
  { const { ctx, p } = await fresh(b, '/'); ok(await reveal(p), 'apare'); await p.locator('[data-t22-close]').click(); await p.waitForTimeout(300); ok(!(await state(p)).visible, 'închis cu butonul');
    await p.goto(BASE + '/cabane-case-lemn/', { waitUntil: 'networkidle' }); ok(!(await reveal(p)), 'nu reapare pe altă pagină în aceeași sesiune'); await ctx.close(); }
  console.log('3) nu stă peste formularul de cerere și nici peste câmpul activ');
  { const { ctx, p } = await fresh(b, '/contact/'); const has = await p.locator('[data-lead-form]').count(); ok(has > 0, 'pagina de contact are formular de cerere');
    for (const f of [0.2, 0.35, 0.5, 0.65, 0.8, 1]) { await scrollTo(p, f); const s = await state(p); if (s.visible && s.overForm) { ok(false, `acoperă formularul la ${f * 100}% ` + JSON.stringify(s.box)); await shot(p, 'popup-campanie-390-contact-EȘEC'); } }
    ok(true, 'parcurs /contact/ de sus până jos fără suprapunere peste câmpuri'); await shot(p, 'popup-campanie-390-contact'); await ctx.close(); }
  { const { ctx, p } = await fresh(b, '/cabane-case-lemn/poiana-marului/'); if (await reveal(p)) { await p.evaluate(() => { const i = document.querySelector('[data-lead-form] input:not([type=hidden]), [data-lead-form] textarea'); i && i.focus({ preventScroll: true }); }); await p.waitForTimeout(300); const s = await state(p); ok(!s.visible, 'se retrage când un câmp de formular primește focus'); } else ok(true, 'pe pagina de model nu a apărut (formular pe ecran) — nimic de retras'); await ctx.close(); }
  console.log('4) nu apare peste un formular în curs de completare');
  { const { ctx, p } = await fresh(b, '/contact/'); const i = p.locator('[data-lead-form] input[name=name]').first(); await i.fill('Ion'); await p.evaluate(() => document.activeElement.blur()); await scrollTo(p, 0); await scrollTo(p, 0.4); await scrollTo(p, 0.05); ok(!(await state(p)).visible, 'după ce s-a tastat în formular, panoul nu mai apare'); await ctx.close(); }
  console.log('5) desktop: dialog modal, Escape');
  { const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } }); const p = await ctx.newPage(); await p.goto(BASE + '/', { waitUntil: 'networkidle' }); await p.locator('[data-consent-choice=necessary]').click(); if (await reveal(p)) { const s = await state(p); ok(s.role === 'dialog', 'pe desktop este dialog modal'); await p.keyboard.press('Escape'); await p.waitForTimeout(300); ok(!(await state(p)).visible, 'Escape îl închide pe desktop'); } else ok(false, 'pop-upul nu a apărut pe desktop'); await ctx.close(); }
  await b.close(); console.log(fails.length ? `\nEȘUAT: ${fails.length}\n - ` + fails.join('\n - ') : '\nTOATE VERIFICĂRILE AU TRECUT'); process.exit(fails.length ? 1 : 0); })();
