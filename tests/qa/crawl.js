// Crawler local (fără browser): pornește de la / și sitemap, urmează linkurile interne, și pentru fiecare pagină HTML extrage
// status, title, description, canonical, hreflang, robots, H1, JSON-LD (parsat) și caută urme de date confidențiale.
// Scrie JSON în OUT (implicit stdout). Nu atinge alt host decât BASE.
const BASE = process.env.BASE || 'http://127.0.0.1:8020'; const fs = require('fs');
const LEAK = [/(?<![\d.,])375(?![\d.,]\d)/, /(?<![\d.,])37[.,]?500\b/, /(€|EUR|euro|lei|RON)\s*\/\s*m(²|2|p)\b/i, /\d\s*(€|EUR|euro|lei|RON)?\s*pe\s*m(²|2|p)\b/i, /estimate_price_sqm|price_sqm|sqm_rate|generic_rate|tarif[_ ]generic/i, /cost[_ ]intern|cost_minor|marj[ăa]\b|profit_margin|"margin"/i, /\bIBAN\b|RO\d{2}\s?[A-Z]{4}/, /generic_test_mode/];
(async () => { const seen = new Map(); const queue = ['/']; const max = +(process.env.MAX || 600);
  const sm = await (await fetch(BASE + '/sitemap.xml')).text(); const sitemapUrls = [];
  for (const m of sm.matchAll(/<loc>([^<]+)<\/loc>/g)) { const u = m[1]; if (/sitemap-/.test(u)) { const t = await (await fetch(u)).text(); for (const k of t.matchAll(/<loc>([^<]+)<\/loc>/g)) sitemapUrls.push(k[1]); } else sitemapUrls.push(u); }
  for (const u of sitemapUrls) queue.push(u.replace(BASE, ''));
  for (const extra of (process.env.EXTRA || '').split(',').filter(Boolean)) queue.push(extra);
  while (queue.length && seen.size < max) { const p = queue.shift(); if (seen.has(p)) continue;
    let r; try { r = await fetch(BASE + p, { redirect: 'manual' }); } catch (e) { seen.set(p, { status: 'ERR' }); continue; }
    const ct = r.headers.get('content-type') || ''; const rec = { status: r.status, ct: ct.split(';')[0], loc: r.headers.get('location'), xrobots: r.headers.get('x-robots-tag') }; seen.set(p, rec);
    if (r.status >= 300 && r.status < 400 && rec.loc) { const l = rec.loc.replace(BASE, ''); if (l.startsWith('/')) queue.push(l); continue; }
    if (!ct.includes('html')) { await r.arrayBuffer(); continue; }
    const h = await r.text(); rec.bytes = h.length;
    const g = (re) => (h.match(re) || [])[1] || null;
    rec.title = g(/<title>([^<]*)<\/title>/); rec.desc = g(/<meta name="description" content="([^"]*)"/); rec.canonical = g(/<link rel="canonical" href="([^"]*)"/); rec.robots = g(/<meta name="robots" content="([^"]*)"/);
    rec.hreflang = [...h.matchAll(/<link rel="alternate" hreflang="([^"]*)" href="([^"]*)"/g)].map(m => m[1] + '=' + m[2].replace(BASE, ''));
    rec.h1 = [...h.matchAll(/<h1[^>]*>([\s\S]*?)<\/h1>/g)].map(m => m[1].replace(/<[^>]+>/g, '').trim());
    rec.lang = g(/<html[^>]*lang="([^"]*)"/);
    rec.jsonld = []; for (const m of h.matchAll(/<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)) { try { const j = JSON.parse(m[1]); const flat = JSON.stringify(j); rec.jsonld.push({ types: [...flat.matchAll(/"@type":"([^"]+)"/g)].map(x => x[1]), hasOffer: /"@type":"(Offer|AggregateOffer)"/.test(flat), price: (flat.match(/"price":"?([^",}]+)/) || [])[1] || null, leak: LEAK.filter(re => re.test(flat)).map(String) }); } catch (e) { rec.jsonld.push({ invalid: String(e).slice(0, 80) }); } }
    const text = h.replace(/<script type="application\/ld\+json"[\s\S]*?<\/script>/g, '');
    rec.leaks = []; for (const re of LEAK) { const m = text.match(re); if (m) rec.leaks.push(String(re) + ' :: ' + text.slice(Math.max(0, m.index - 60), m.index + 60).replace(/\s+/g, ' ')); }
    rec.mixed = /src="http:\/\/(?!127\.0\.0\.1)/.test(h);
    for (const m of h.matchAll(/href="([^"#]+)/g)) { let u = m[1]; if (u.startsWith(BASE)) u = u.slice(BASE.length); if (!u.startsWith('/') || u.startsWith('//')) continue; if (/\.(jpg|jpeg|png|webp|gif|svg|css|js|woff2?|mp4|ico|pdf|xml|avif)(\?|$)/i.test(u) || u.startsWith('/storage/') || u.startsWith('/build/') || u.startsWith('/admin')) continue; if (!seen.has(u) && !queue.includes(u)) queue.push(u); }
  }
  const out = { base: BASE, sitemapUrls: sitemapUrls.map(u => u.replace(BASE, '')), pages: Object.fromEntries(seen) };
  if (process.env.OUT) fs.writeFileSync(process.env.OUT, JSON.stringify(out, null, 1)); else console.log(JSON.stringify(out, null, 1));
})();
