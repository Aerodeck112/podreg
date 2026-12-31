const { BASE, launch } = require('./lib'); const { login } = require('./admin-lib');
(async () => { const [email, pw, p] = process.argv.slice(2); const b = await launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await login(ctx, email, pw); await page.goto(BASE + p, { waitUntil: 'networkidle' }); await page.waitForTimeout(800);
  console.log((await page.evaluate(() => [...document.querySelectorAll('main input, main select, main textarea, main trix-editor, main [contenteditable]')].map(e => e.tagName + ' ' + (e.type || '') + ' id=' + e.id + ' val=' + String(e.value ?? '').slice(0, 30)))).join('\n')); await b.close(); })();
