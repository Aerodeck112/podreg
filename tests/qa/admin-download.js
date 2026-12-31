// Descarcă autentificat fișiere din admin: node admin-download.js <email> <parola> <dirIeșire> <cale1> [cale2...]; scrie cod HTTP, tip, mărime.
const { BASE, launch } = require('./lib'); const { login } = require('./admin-lib'); const fs = require('fs'); const path = require('path');
(async () => { const [email, pw, dir, ...paths] = process.argv.slice(2); const b = await launch(); const ctx = await b.newContext();
  const page = await login(ctx, email, pw); fs.mkdirSync(dir, { recursive: true });
  for (const p of paths) { const r = await ctx.request.get(BASE + p, { maxRedirects: 0 }); const body = await r.body(); const f = path.join(dir, p.replace(/[^a-z0-9.]+/gi, '_').replace(/^_/, ''));
    fs.writeFileSync(f, body); console.log(r.status(), r.headers()['content-type'], body.length, r.headers()['location'] || '', f); }
  await b.close(); })();
