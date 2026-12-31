# tests/qa — scripturi Playwright de verificare (QA independent)

Scripturi Node (CommonJS, vezi `package.json` local) care rulează împotriva unui server **local**. Nu ating site-ul live.

## Pregătire

```bash
export DB_DATABASE=/cale/proprie/qa.sqlite && touch $DB_DATABASE
php artisan migrate:fresh --seed && php artisan db:seed --class=PilotSeeder
php artisan podreg:import:load-snapshot && php artisan db:seed --class=Tiny22LocalDemoSeeder && php artisan chat:reindex
APP_ENV=local APP_DEBUG=false APP_URL=http://127.0.0.1:8020 php artisan serve --port=8020 &
export NODE_PATH=$(npm root -g)            # playwright instalat global; NU rula `playwright install`
export QA_STATE_DIR=/cale/proprie/state    # sesiunile de admin salvate (login-ul Filament e limitat la 5/minut)
```

Conturi: `admin@podreg.test` / `financiar@podreg.test` (parola din PilotSeeder; cer 2FA) și conturi create de tine cu rol
`sales` / `editor` / `translator` / `admin` în baza proprie. `BASE` schimbă adresa (implicit `http://127.0.0.1:8020`).
Formularele publice au limită de cereri pe minut: între rulări succesive așteaptă ~60 s (un 429 în rezultate înseamnă asta).

## Scripturi

| Script | Ce verifică |
|---|---|
| `sweep.js` | 360/390/768/1440 × pagini-cheie: overflow, H1, erori consolă/5xx, ținte <44 px, imagini fără dimensiuni, suprapuneri de elemente fixe; capturi. `ENGINE=webkit` încearcă WebKit (raportează dacă lipsește). |
| `flow-lead.js` | Poiana Mărului → deviz rapid → manipulare DOM/câmpuri → „Trimite-mi devizul” → dublu click / refresh / retrimitere. |
| `offer-edit.js`, `offer-discount.js`, `offer-send.js`, `offer-more.js`, `offer-public.js` | Ofertă în admin ca vânzări: linii, TVA, discount, trimitere (un e-mail), revocare link, pagina privată. |
| `admin-download.js` | Descarcă PDF/DOCX/XLSX autentificat (apoi `pdftotext`). |
| `roles.js`, `explore.js`, `dump-inputs.js` | Matrice de acces pe roluri; inspectarea unui ecran de admin. |
| `setup-2fa.js`, `totp.js` | Configurează 2FA pe un cont local care îl are impus (TOTP calculat local). |
| `tiny-step.js`, `tiny-cart.sh`, `tiny-order.js`, `order-action.js` | Tiny 22 demo: livrare, coș, checkout (erori, manipulare sume, dublu click), acțiuni pe comandă în admin (încasare, anulare). |
| `upload-probe.js` | Fișiere periculoase (php, svg, html, pdf fals) pe orice formular cu câmp de fișier. |
| `configurator.js` | Configuratorul generic: limite și răspunsuri fără tarif. Cu `PODREG_PRICING_TEST_MODE=true` pe server: 60 m² ⇒ 22.500 EUR doar în e-mail. |
| `chat.js`, `chat-handoff.js` | Asistentul: întrebările din mandat, injecție, IBAN, XSS, focus trap/Escape, transfer la echipă cu acord. |
| `crawl.js` | Crawler fără browser: status, title/description/canonical/hreflang/robots/H1/JSON-LD + căutare de date confidențiale. |
| `perf.js` | LCP/CLS/FCP/TBT aproximativ, greutate, cereri, JS/CSS (emulare mobil, CPU ×4, rețea lentă; mediana a 3). **Nu este Lighthouse.** |
| `a11y.js`, `keyboard.js` | Etichete, nume accesibile, contrast calculat, focus vizibil, reduced-motion; formular numai din tastatură, lightbox, pop-up campanie. |
| `popup.js` | **Regresie cu aserțiuni (cod de ieșire 1 la eșec), QA M7:** pop-upul de campanie la 390 px — apare după derulare, nu acoperă chatul/bannerul/formularul/câmpul activ, × și Escape îl închid, închiderea e reținută în `sessionStorage`, nimic persistent fără acord; pe desktop rămâne dialog modal. |
| `a11y-regress.js` | **Regresie cu aserțiuni, QA m9 + m11 + m12:** validare de server anunțată pe formularul de cerere (trimitere goală din tastatură), lightbox modal cu focus ținut în dialog și `alt`, ținte tactile ≥ 44 px la 390 px (inclusiv chat). |
| `resize-shots.php` | Reduce capturile la lățimea maximă de 1200 px. |

Exemple:

```bash
node tests/qa/sweep.js > /tmp/sweep.json
EMAIL=qa1@example.test node tests/qa/flow-lead.js
OUT=/tmp/crawl.json node tests/qa/crawl.js
node tests/qa/perf.js
```

Capturile se scriu în `docs/screenshots/qa/` (JPEG q55; `SHOTS=/alt/director` schimbă locul). Scripturile sunt de explorare/diagnostic:
afișează date, nu au aserțiuni cu cod de ieșire — interpretarea este în `docs/QA-RAPORT.md`. Excepții: `popup.js` și `a11y-regress.js`
sunt teste de regresie (ies cu 1 la primul eșec) pentru comportamentul din browser pe care PHPUnit nu îl poate verifica; se rulează
după orice modificare în `public/shop-assets/campaign.js`, `resources/js/modules/{gallery,lead-form}.js` sau în stilurile țintelor tactile.
