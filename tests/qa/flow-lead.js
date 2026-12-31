// Parcurs §12: Poiana Mărului → deviz rapid (server) → manipulare DOM/cerere → „Trimite-mi devizul” → dublu click / refresh / retrimitere.
// Afișează JSON; numărul de lead-uri se verifică separat în bază (vezi README).
const { BASE, launch, shot, watch } = require('./lib');
const EMAIL = process.env.EMAIL || `qa.flow.${Date.now()}@example.test`;
(async () => {
  const browser = await launch(); const out = { email: EMAIL, quoteResponses: [], posts: [] }; const errs = [];
  const ctx = await browser.newContext({ viewport: { width: 390, height: 780 }, isMobile: true, hasTouch: true });
  const page = await ctx.newPage(); watch(page, errs);
  page.on('response', async r => {
    if (r.url().includes('/api/quote')) { const t = await r.text().catch(() => ''); out.quoteResponses.push({ status: r.status(), req: r.request().postData(), body: t, leak: /375|37500|m²|m2|sqm|cost|margin|marj/i.test(t.replace(/Teras[^"]*"/g, '')) }); }
    if (r.request().method() === 'POST' && /\/cerere|\/api\/leads/.test(r.url())) out.posts.push({ url: r.url(), status: r.status() });
  });
  await page.goto(BASE + '/cabane-case-lemn/poiana-marului/', { waitUntil: 'networkidle' });
  await page.click('[data-consent-choice="necessary"]');
  await page.locator('#deviz > summary').click();
  await page.waitForTimeout(800);
  out.quoteOpenText = (await page.locator('[data-quote-body]').innerText()).replace(/\s+/g, ' ');
  await shot(page, 'flow-01-deviz-rapid-390');
  // opțiunea „Terasă 30 m²” — nu trebuie taxată
  await page.locator('input[name="opt[]"]').first().check();
  await page.waitForTimeout(1200);
  out.quoteWithTerraceText = (await page.locator('[data-quote-body]').innerText()).replace(/\s+/g, ' ');
  await shot(page, 'flow-02-deviz-terasa-390');
  await page.locator('input[name="opt[]"]').first().uncheck(); await page.waitForTimeout(800);
  // manipulare DOM: schimbăm prețul afișat și injectăm câmpuri de preț în formular
  await page.evaluate(() => {
    document.querySelectorAll('[data-price-amount]').forEach(e => e.textContent = '1 EUR');
    const f = document.querySelector('#cerere-model');
    for (const [k, v] of [['price_minor', '100'], ['total_minor', '100'], ['amount_minor', '100'], ['total', '1'], ['price', '1'], ['currency', 'RON']]) { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i); }
  });
  await page.locator('a[data-intent="send_quote"]').first().click();
  await page.waitForTimeout(500);
  await page.fill('#cerere-model-name', 'Test QA Flux');
  // bara mobilă vs. câmp activ
  await page.locator('#cerere-model-phone').focus();
  out.barVsField = await page.evaluate(() => {
    const a = document.activeElement.getBoundingClientRect();
    const fixed = [...document.querySelectorAll('body *')].filter(el => getComputedStyle(el).position === 'fixed' && el.getBoundingClientRect().height > 0 && getComputedStyle(el).visibility !== 'hidden' && getComputedStyle(el).opacity !== '0');
    return fixed.map(el => { const b = el.getBoundingClientRect(); return { n: el.tagName + '.' + String(el.className).slice(0, 30), y: Math.round(b.top), h: Math.round(b.height), covers: a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom }; });
  });
  await shot(page, 'flow-03-formular-camp-activ-390');
  await page.fill('#cerere-model-phone', '0700000001');
  await page.fill('#cerere-model-email', EMAIL);
  await page.fill('#cerere-model-location', 'Brașov');
  await page.fill('#cerere-model-message', 'Mesaj de test QA <script>alert(1)</script> "><img src=x onerror=alert(2)>');
  await page.locator('#cerere-model input[name="privacy"]').check();
  page.on('dialog', d => { out.xssDialog = d.message(); d.dismiss(); });
  const btn = page.locator('#cerere-model button[type="submit"]');
  await btn.scrollIntoViewIfNeeded();
  // dublu click real
  await Promise.all([page.waitForLoadState('networkidle').catch(() => { }), btn.dblclick({ delay: 30 }).catch(e => out.dbl = String(e).slice(0, 100))]);
  await page.waitForTimeout(1500);
  out.afterSubmitUrl = page.url();
  out.confirmText = (await page.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 600);
  await shot(page, 'flow-04-confirmare-390');
  // refresh
  await page.reload({ waitUntil: 'networkidle' }).catch(e => out.reloadErr = String(e).slice(0, 100));
  out.afterReloadUrl = page.url();
  // înapoi + retrimitere a aceluiași formular (aceeași cheie de idempotency)
  await page.goBack({ waitUntil: 'networkidle' }).catch(() => { });
  out.backUrl = page.url();
  const again = page.locator('#cerere-model button[type="submit"]');
  if (await again.count()) {
    if (!(await page.inputValue('#cerere-model-name'))) { out.stateLostOnBack = true; await page.fill('#cerere-model-name', 'Test QA Flux'); await page.fill('#cerere-model-phone', '0700000001'); await page.fill('#cerere-model-email', EMAIL); await page.locator('#cerere-model input[name="privacy"]').check(); }
    await again.click().catch(() => { }); await page.waitForLoadState('networkidle').catch(() => { }); await page.waitForTimeout(800);
    out.resubmitText = (await page.locator('main').innerText()).replace(/\s+/g, ' ').slice(0, 300);
  }
  out.errs = errs;
  console.log(JSON.stringify(out, null, 1));
  await browser.close();
})();
