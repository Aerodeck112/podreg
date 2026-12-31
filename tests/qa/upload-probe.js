// Încărcare de fișiere periculoase pe un formular cu câmp file (URL=pagina, FIELD=selector input, SUBMIT=selector buton). Raportează răspunsul pentru fiecare.
const { BASE, launch, shot } = require('./lib'); const fs = require('fs');
const FILES = [
  { name: 'shell.php', mimeType: 'application/x-php', buffer: Buffer.from('<?php echo "QA-PWN"; ?>') },
  { name: 'shell.php.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('<?php echo "QA-PWN"; ?>') },
  { name: 'poza.jpg.php', mimeType: 'image/jpeg', buffer: Buffer.concat([Buffer.from([0xff, 0xd8, 0xff, 0xe0]), Buffer.from('<?php echo 1;?>')]) },
  { name: 'x.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>') },
  { name: 'x.html', mimeType: 'text/html', buffer: Buffer.from('<script>alert(1)</script>') },
  { name: 'fals.pdf', mimeType: 'application/pdf', buffer: Buffer.from('<html><script>alert(1)</script></html>') },
  { name: 'ok.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n') },
].filter(f => !process.env.ONLY || process.env.ONLY.split(',').includes(f.name));
(async () => { const b = await launch(); const ctx = await b.newContext({ storageState: process.env.STATE && fs.existsSync(process.env.STATE) ? process.env.STATE : undefined, viewport: { width: 390, height: 780 } });
  const page = await ctx.newPage();
  for (const f of FILES) { await page.goto(process.env.URL.startsWith('http') ? process.env.URL : BASE + process.env.URL, { waitUntil: 'networkidle' });
    if (process.env.PRE) await page.evaluate(process.env.PRE);
    const inp = page.locator(process.env.FIELD); if (!(await inp.count())) { console.log(f.name, '→ câmpul de fișier nu mai există (deja încărcat?)'); continue; }
    await inp.setInputFiles(f);
    const [resp] = await Promise.all([page.waitForResponse(r => r.request().method() === 'POST', { timeout: 15000 }).catch(() => null), page.locator(process.env.SUBMIT).first().click()]);
    await page.waitForLoadState('networkidle').catch(() => { }); await page.waitForTimeout(500);
    const msg = await page.evaluate(() => [...document.querySelectorAll('[role=alert],[role=status],.field-error,.notice,.alert')].map(e => e.innerText.trim().replace(/\s+/g, ' ').slice(0, 160)).filter(Boolean).slice(0, 3));
    console.log(f.name, '→', resp ? resp.status() : 'fără POST', JSON.stringify(msg));
    if (f.name === 'ok.pdf' && process.env.SHOT) await shot(page, process.env.SHOT, { full: true }); }
  await b.close(); })();
