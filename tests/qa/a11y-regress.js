// Regresie QA m9 + m11 + m12 (cu ASERȚIUNI: cod de ieșire 1 la eșec): validare de server anunțată pe formularul de cerere,
// lightbox modal care ține focusul, ținte tactile ≥ 44 px la 390 px.
// Rulare: BASE=http://127.0.0.1:8021 NODE_PATH=$(npm root -g) node tests/qa/a11y-regress.js
const { BASE, launch, watch } = require('./lib');
const fails = []; const ok = (cond, msg) => { console.log((cond ? '  ok   ' : '  EȘEC ') + msg); if (!cond) fails.push(msg); };
const noPopup = ctx => ctx.addInitScript(() => { try { sessionStorage.setItem('podreg_t22_closed', '1'); } catch (e) {} }); // campania nu face obiectul acestui script
(async () => { const b = await launch();
  console.log('m9) formular de cerere: trimitere goală din tastatură');
  { const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-US' }); await noPopup(ctx); const p = await ctx.newPage();
    await p.goto(BASE + '/contact/', { waitUntil: 'networkidle' }); await p.locator('[data-consent-choice=necessary]').click();
    ok(await p.locator('[data-lead-form]').evaluate(f => f.noValidate), 'formularul are novalidate (fără baloane native în limba browserului)');
    await p.locator('[data-lead-form] button[type=submit]').focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
    const r = await p.evaluate(() => { const f = document.querySelector('[data-lead-form]'); const s = f.querySelector('[data-form-status]');
      return { alert: s.getAttribute('role') === 'alert' && !s.hidden ? s.textContent.trim() : null, focus: document.activeElement.name || document.activeElement.tagName,
        fields: [...f.querySelectorAll('[aria-invalid=true]')].map(e => { const m = document.getElementById(e.getAttribute('aria-describedby') || '-'); return { name: e.name, msg: m ? m.textContent.trim() : null }; }) }; });
    console.log('    ', JSON.stringify(r));
    ok(r.alert === 'Verifică câmpurile marcate.', 'rezumat de erori vizibil, role="alert", în română');
    ok(r.fields.length >= 3 && r.fields.every(f => f.msg && f.msg.length > 5 && !/validation\./.test(f.msg)), 'fiecare câmp greșit are aria-invalid + mesaj legat prin aria-describedby');
    ok(['message', 'name'].includes(r.focus), 'focusul ajunge pe primul câmp greșit (' + r.focus + ')'); await ctx.close(); }
  console.log('m11) lightbox');
  for (const u of ['/cabane-case-lemn/poiana-marului/', '/tiny-house-23/']) { const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } }); await noPopup(ctx); const p = await ctx.newPage(); const errs = []; watch(p, errs);
    await p.goto(BASE + u, { waitUntil: 'networkidle' }); await p.locator('[data-consent-choice=necessary]').click();
    const trig = p.locator('[data-gallery-main] a').first(); await trig.focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(700);
    const st = () => p.evaluate(() => { const d = document.querySelector('dialog.lightbox'); if (!d) return null; const pv = d.querySelector('[data-prev]'), nx = d.querySelector('[data-next]');
      return { open: d.open, modal: d.matches(':modal'), inside: d.contains(document.activeElement), alt: d.querySelector('img').alt, count: d.querySelector('[data-count]').textContent, navHidden: pv.hidden && nx.hidden, navSize: Math.min(pv.getBoundingClientRect().width, nx.getBoundingClientRect().width) }; });
    const s = await st(); console.log('    ', u, JSON.stringify(s));
    ok(s && s.open && s.modal, u + ' se deschide ca dialog modal'); ok(s.alt.trim().length > 3, 'fotografia mărită are text alternativ („' + s.alt + '”)');
    const single = / 1$/.test(s.count); ok(single ? s.navHidden : s.navSize >= 44, single ? 'o singură fotografie: anterior/următor ascunse' : 'anterior/următor ≥ 44 px');
    let out = 0; for (let i = 0; i < 14; i++) { await p.keyboard.press(i % 4 === 3 ? 'Shift+Tab' : 'Tab'); if (!(await st()).inside) out++; }
    ok(out === 0, '14 apăsări Tab / Shift+Tab: focusul rămâne în dialog (ieșiri: ' + out + ')');
    await p.keyboard.press('Escape'); await p.waitForTimeout(300);
    ok(await p.evaluate(() => !document.querySelector('dialog.lightbox').open && document.activeElement.getAttribute('aria-label') === 'Mărește fotografia'), 'Escape închide și readuce focusul pe declanșator');
    ok(errs.length === 0, 'fără erori în consolă ' + JSON.stringify(errs)); await ctx.close(); }
  console.log('m12) ținte tactile la 390 px');
  { const ctx = await b.newContext({ viewport: { width: 390, height: 780 }, isMobile: true, hasTouch: true }); await noPopup(ctx);
    for (const u of ['/', '/cabane-case-lemn/poiana-marului/', '/contact/', '/tiny-house-22/', '/tiny-house-22/livrare/', '/cos/']) { const p = await ctx.newPage(); await p.goto(BASE + u, { waitUntil: 'networkidle' });
      const small = await p.evaluate(() => { const vis = el => { const s = getComputedStyle(el), r = el.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && r.width > 0 && r.height > 0 && !el.closest('.hp, [hidden]'); };
        return [...document.querySelectorAll('a.btn, .btn, button, .link-btn, .crumbs a, summary, select, input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea')].filter(vis)
          .map(el => ({ el, r: el.getBoundingClientRect() })).filter(x => x.r.height < 43.5 || x.r.width < 43.5).map(x => `${x.el.tagName}.${String(x.el.className).slice(0, 30)} „${(x.el.innerText || x.el.getAttribute('aria-label') || '').trim().slice(0, 25)}” ${Math.round(x.r.width)}×${Math.round(x.r.height)}`); });
      ok(small.length === 0, u + ' fără ținte sub 44 px ' + (small.length ? JSON.stringify(small) : ''));
      if (u === '/') { await p.locator('[data-consent-choice=necessary]').click(); await p.locator('.pchat__fab').click(); await p.waitForTimeout(600);
        const chat = await p.evaluate(() => [...document.querySelectorAll('.pchat__chip, .pchat__contact a')].filter(e => e.getBoundingClientRect().height > 0).map(e => Math.round(e.getBoundingClientRect().height)));
        ok(chat.length > 0 && Math.min(...chat) >= 44, 'sugestiile și linkurile din chat ≥ 44 px ' + JSON.stringify(chat)); }
      await p.close(); }
    await ctx.close(); }
  await b.close(); console.log(fails.length ? `\nEȘUAT: ${fails.length}\n - ` + fails.join('\n - ') : '\nTOATE VERIFICĂRILE AU TRECUT'); process.exit(fails.length ? 1 : 0); })();
