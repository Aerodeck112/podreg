// Utilitare comune pentru scripturile QA Playwright (PODREG).
// Rulare: NODE_PATH=$(npm root -g) node tests/qa/<script>.js   (BASE=http://127.0.0.1:8020 implicit)
const path = require('path');
const fs = require('fs');
const { chromium, webkit } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8020';
const SHOTS = process.env.SHOTS || path.join(__dirname, '..', '..', 'docs', 'screenshots', 'qa');
fs.mkdirSync(SHOTS, { recursive: true });

async function launch(engine = 'chromium') {
  if (engine === 'webkit') return webkit.launch(); // aruncă dacă browserul lipsește
  return chromium.launch({ args: ['--no-sandbox'] });
}
// Captură JPEG, lățime max 1200 (scalare CSS), calitate 55, înălțime plafonată.
async function shot(page, name, { full = false } = {}) {
  const file = path.join(SHOTS, name + '.jpg');
  const vp = page.viewportSize();
  let clip;
  if (full) {
    const h = await page.evaluate(() => Math.min(document.documentElement.scrollHeight, 6000));
    clip = { x: 0, y: 0, width: vp.width, height: h };
  }
  await page.screenshot({ path: file, type: 'jpeg', quality: 55, fullPage: full, clip, scale: 'css' });
  return file;
}
function watch(page, sink) {
  page.on('console', m => { if (m.type() === 'error') sink.push({ t: 'console', url: page.url(), text: m.text().slice(0, 300) }); });
  page.on('pageerror', e => sink.push({ t: 'pageerror', url: page.url(), text: String(e).slice(0, 300) }));
  page.on('response', r => { if (r.status() >= 500) sink.push({ t: 'http' + r.status(), url: r.url() }); });
  page.on('requestfailed', r => sink.push({ t: 'reqfailed', url: r.url(), text: r.failure() && r.failure().errorText }));
}
module.exports = { BASE, SHOTS, launch, shot, watch, chromium, webkit };
