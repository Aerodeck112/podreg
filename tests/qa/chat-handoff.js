// Transfer la echipă din chat, cu acord: întrebare fără răspuns → „Sunt de acord” → nume + telefon → un singur lead (dublu click + retrimitere).
const { BASE, launch, shot, watch } = require('./lib');
(async () => { const b = await launch(); const ctx = await b.newContext({ viewport: { width: 390, height: 780 }, isMobile: true, hasTouch: true }); const p = await ctx.newPage(); const errs = []; watch(p, errs); const net = [];
  p.on('response', async r => { if (r.url().includes('/chat/')) net.push({ status: r.status(), req: (r.request().postData() || '').slice(0, 400), body: (await r.text().catch(() => '')).slice(0, 700) }); });
  await p.goto(BASE + '/cabane-case-lemn/poiana-marului/', { waitUntil: 'networkidle' }); await p.locator('[data-consent-choice=necessary]').click(); await p.locator('[data-chat-open]').first().click(); await p.waitForTimeout(1500);
  const panel = p.locator('#pchat-panel'); const input = panel.locator('textarea').first();
  const say = async q => { const n = net.length; await input.fill(q); await p.keyboard.press('Enter'); for (let i = 0; i < 40 && net.length === n; i++) await p.waitForTimeout(250); await p.waitForTimeout(700); };
  await say('Am teren în Brașov și vreau o cabană cu 3 dormitoare până în vară. Mă numesc Ion Test.'); await say('Vreau să vorbesc cu cineva');
  console.log('înainte de acord — lead_reference:', net.map(n => (n.body.match(/"lead_reference":("[^"]*"|null)/) || [])[1]));
  await shot(p, 'chat-transfer-oferit-390');
  console.log('FORM', await panel.evaluate(e => [...e.querySelectorAll('input,select')].filter(x => x.offsetParent).map(x => x.type + ':' + x.name + '=' + x.value + (x.labels && x.labels[0] ? ' [' + x.labels[0].innerText.trim() + ']' : ' [FĂRĂ ETICHETĂ]'))));
  if (await panel.locator('input[name=name]:visible').count()) await panel.locator('input[name=name]').fill('Ion Test QA');
  await panel.locator('input[name=phone]').fill('0700000005'); await shot(p, 'chat-transfer-formular-390');
  await panel.getByRole('button', { name: /Sunt de acord/ }).dblclick(); await p.waitForTimeout(3000);
  for (const n of net.slice(-3)) console.log(n.status, n.req, '\n  ←', n.body);
  console.log('PANEL', (await panel.innerText()).replace(/\n+/g, ' ¦ ').slice(-600)); await shot(p, 'chat-transfer-confirmat-390');
  await say('Vreau să vorbesc cu cineva'); console.log('după transfer, cerere repetată ←', net[net.length - 1].body.slice(0, 500));
  console.log('ERRS', JSON.stringify(errs)); await b.close(); })();
