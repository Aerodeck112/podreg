// Configurator generic: limite 9/10/300/301 și trimitere la 60 m². Verifică răspunsurile /api/leads (fără tarif) și mesajele.
const { BASE, launch, shot, watch } = require('./lib');
(async () => { const b = await launch(); const out = []; const errs = [];
  for (const sqm of (process.env.SQM || '9,301,10,300,60').split(',')) {
    const ctx = await b.newContext({ viewport: { width: 390, height: 780 }, isMobile: true }); const p = await ctx.newPage(); watch(p, errs); const rec = { sqm, responses: [] };
    p.on('response', async r => { if (r.request().method() === 'POST') { const t = await r.text().catch(() => ''); rec.responses.push({ url: r.url().replace(BASE, ''), status: r.status(), body: t.slice(0, 500), leak: /375|22[.,]?500|sqm_rate|price_sqm|\/m²/.test(t) }); } });
    await p.goto(BASE + '/configurator-cabane-lemn/', { waitUntil: 'networkidle' }); await p.locator('[data-consent-choice=necessary]').click();
    await p.fill('#cerere-configurator-sqm', sqm); await p.fill('#cerere-configurator-name', 'QA Configurator ' + sqm); await p.fill('#cerere-configurator-email', `qa.cfg${sqm}@example.test`); await p.fill('#cerere-configurator-phone', '0700000004');
    await p.selectOption('#cerere-configurator-stage', { index: 1 }); const priv = p.locator('form[data-lead-form] input[name=privacy]'); if (await priv.count()) await priv.check({ force: true });
    await p.evaluate(() => document.querySelector('form[data-lead-form]').setAttribute('novalidate', '')); // ocolim validarea HTML5 ca să testăm serverul
    await p.waitForTimeout(3200); // capcana de timp anti-spam
    await p.locator('form[data-lead-form] button[type=submit]').click(); await p.waitForTimeout(2000);
    rec.msg = await p.evaluate(() => [...document.querySelectorAll('[role=alert],[role=status],.field-error,[aria-invalid=true]')].map(e => (e.name || '') + ':' + e.innerText.trim().replace(/\s+/g, ' ').slice(0, 200)).filter(s => s.length > 1).slice(0, 4));
    if (sqm === '60') { await shot(p, 'configurator-trimis-390'); rec.visible = (await p.locator('main').innerText()).match(/\d[\d.,]*\s?(EUR|lei|€)/g); }
    out.push(rec); await ctx.close(); }
  console.log(JSON.stringify(out, null, 1), JSON.stringify(errs)); await b.close(); })();
