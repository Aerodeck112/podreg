# Raport QA independent — PODREG 2027

Data: 2026-12-31 · Verificator: agent QA independent (nu a scris codul) · Build verificat: arborele de lucru, `VERSION` 0.1.0.

**Mediu:** PHP 8.3, SQLite (bază proprie), `php artisan serve` local (`APP_ENV=local`, `APP_DEBUG=false`), `MAIL_MAILER=log`,
Playwright + Chromium headless. **Nu s-a făcut nicio cerere către site-ul live și nu s-a trimis niciun e-mail real.**

**Limite ale verificării (valabile pentru tot raportul):**
- **WebKit indisponibil în acest mediu** (`webkit.launch()`: executabil lipsă) — tot ce e „în browser” înseamnă doar Chromium.
- **MySQL/MariaDB real și cPanel real: neverificate.** Apache/`.htaccess` nu a rulat (serverul PHP integrat ignoră `.htaccess`).
- **Lighthouse indisponibil** (nu s-au instalat pachete) — performanța este măsurată în laborator cu Playwright, nu sunt scoruri Lighthouse.
- **Modul producție în browser neverificat:** cu `APP_ENV=production` aplicația răspunde 503 „nu este încă instalată” (lipsește
  `storage/installed.lock`); instalatorul nu a fost parcurs în browser. HSTS, robots de producție și instalatorul au doar teste automate.
- Scenariile dependente de timp (expirarea rezervării, link expirat) au fost **simulate** prin modificarea datelor în baza de test.
- Furnizorul AI extern nu este configurat: s-a verificat doar asistentul pe index local.
- Datele Tiny House 22 sunt **demonstrative** (`Tiny22LocalDemoSeeder`: preț, IBAN, termeni marcați TEST).

## 1. Suită și unelte

| Verificare | Rezultat |
|---|---|
| `php artisan test` | **531 trecute, 0 eșuate**, 30.238 aserțiuni, 87 s (SQLite in-memory) |
| `vendor/bin/pint --test` | **EȘUAT pe 2 fișiere**: `app/Providers/AppServiceProvider.php`, `routes/modules/crm.php` (doar stil; nereparat — nu sunt fișierele mele) |
| `php artisan route:list` | OK, 210 rute |
| `config:cache`, `route:cache`, `view:cache`, apoi `optimize:clear` | OK (rulate cu căi de cache izolate) |
| `dist/podreg-0.1.0-full.zip` | SHA256 corespunde cu `SHA256SUMS`; 17.072 fișiere; fără `.env`, `_kit`, `node_modules`, teste proprii, sqlite, loguri, cheie privată; conține `manifest.json` + `.sig`. **Pachet de update separat nu există în `dist/`.** Reproductibilitatea build-ului nu a fost reverificată. |

## 2. Defecte

Severitate: **blocant** = împiedică parcursul sau produce o sumă/un drept greșit; **major** = informație greșită către client, pierdere
SEO sau funcție din mandat care nu merge; **minor** = restul.

### Blocante

Niciun defect blocant găsit în parcursurile testate (cerere → ofertă → link privat; Tiny 22 demo → comandă → încasare → anulare/expirare).
Aceasta nu înseamnă „gata de producție”: vezi limitele de mai sus și `docs/ACCEPTANCE.md`.

### Majore

**M1. E-mailul de ofertă arată totalul cu TVA sub nota „Prețurile nu includ TVA”.** — nereparat
`resources/views/mail/offer/sent.blade.php:19-21` afișează `total_minor` (brut) urmat de `D::vatNote($doc)`.
Pași: ofertă cu TVA 21 % (total fără TVA 54.538,58; TVA 11.453,10; total 65.991,68 EUR) → „Trimite” → e-mailul din log:
„Valoarea ofertei 65.991,68 EUR / Prețurile nu includ TVA”. PDF-ul, DOCX-ul, XLSX-ul și pagina privată sunt corecte.

**M2. Migrare: 14 URL-uri vechi marcate `imported` răspund 404 fără redirecționare; tabelul `redirects` este gol.** — nereparat
`/en/`, `/en/contact/`, `/en/foisor-gradina-medias/`, `/en/foisor-gratar-poiana-marului/`, `/en/foisor-podreg-model-salard/`,
`/en/foisor-podreg-solovastru/`, `/en/scari-interioare-de-lemn-model-rastolita/`, `/en/scari-interioare-de-lemn-model-reghin-barnutiu/`,
`/en/scari-interioare-de-lemn-model-reghin/`, `/en/terasa-budiu/`, `/en/terasa-zefirului/`, `/en/layouts/footer-main-style-1/`,
`/en/layouts/header-main-style-1/`, plus `/termeni-si-conditii/` (excepție intenționată). Modelele EN au fost mutate sub
`/en/terase-foisoare/…` și `/en/scari-interioare-lemn/…` fără 301. Alte 41 de URL-uri EN vechi dau 404 ca excepții documentate
(netraduse), fără 301 către varianta RO.
Pași: după `podreg:import:load-snapshot`, cere fiecare `import_sources.url` (132 testate) și compară starea cu răspunsul.
Criteriul „fiecare URL are destinație sau excepție explicită” nu este îndeplinit pentru aceste 13 + 1.

**M3. Paginile EN publicate au linkuri interne rupte și conținut în română.** — nereparat
Cele 21 de pagini din `sitemap-en.xml` trimit către `/en/` (404), `/en/compara/` (404) și către modele existente doar în RO
(25 de ținte 404 distincte). Titlurile, meta descrierile, numele categoriilor și meniul sunt în română (title/description duplicate
RO/EN). Contravine regulii „nu publica traduceri incomplete”. Pași: `OUT=/tmp/c.json node tests/qa/crawl.js`.

**M4. Asistentul rămâne blocat după ce oferă transferul la echipă.** — nereparat
După o întrebare fără răspuns, orice întrebare următoare primește același „Nu pot confirma asta de aici…”, inclusiv întrebări la
care răspunde corect într-o sesiune nouă („Este montajul inclus la Poiana Mărului?”), până când vizitatorul acceptă sau refuză.
Pași: `node tests/qa/chat.js` (captură `chat-conversatie-390.jpg`).

**M5. E-mailurile de comandă sunt generate la trimitere, nu din starea de la plasare.** — nereparat (condițional)
`order.placed_client` pentru o comandă cu avans, procesat din coadă după o încasare ulterioară, a spus „Suma de virat acum
95.000,00 lei / Sold 0,00”. Dacă SMTP sau cronul întârzie, clientul primește instrucțiuni de plată greșite.
Pași: plasează comanda, nu rula `outbox`, confirmă o încasare, apoi procesează coada.

**M6. Erorile de validare se pierdeau la respingerea dovezii de plată.** — **REPARAT**
Redirecționarea „înapoi” ținea un URL fără bara finală; 301-ul din `EnsureTrailingSlash` consuma mesajele flash, iar clientul nu
vedea de ce i-a fost respins fișierul. Reparat în `app/Http/Middleware/EnsureTrailingSlash.php` (`session()->reflash()` înaintea
redirecționării). Verificat în browser („Acceptăm PDF, JPG, PNG sau WEBP.”) și cu testele Seo/Shop/LeadForm/Security (50 trecute).

**M7. Pop-upul de campanie pe mobil nu se închide cu Escape și stă peste formular.** — nereparat
La 390 px pop-upul Tiny 22 apare ca `role="region"` fix în partea de jos (374×152), acoperă butonul plutitor al asistentului și
câmpurile formularului de contact de sub el (captură `popup-campanie-390-contact.jpg`); Escape nu îl închide (pe desktop da, iar
acolo închiderea se reține 7 zile). Butonul × are 44×44 și funcționează. În timp ce un câmp este deja activ, pop-upul nu apare.
Pe desktop este dialog modal cu focus prins; focusul nu revine pe elementul anterior după închidere (rămâne pe `body`).
Pași: `node tests/qa/keyboard.js` (partea 3).

### Minore

| # | Defect | Loc / pași | Reparat |
|---|---|---|---|
| m1 | `pint --test` eșuează pe 2 fișiere | `app/Providers/AppServiceProvider.php`, `routes/modules/crm.php` | nu |
| m2 | Chei Filament netraduse vizibile în RO (`filament-tables::table.result_count`, `…table.loading`, `filament-forms::components.repeater.reordering.position`, `filament-schemas::components.section.actions.collapse…`, `filament-panels::layout.skip_to_content.label`); etichete „Lines”/„Sections” | orice listă din `/admin`; editarea ofertei | nu |
| m3 | Avatarul din admin (ui-avatars.com) este blocat de CSP → eroare în consolă pe fiecare pagină de admin | `/admin` | nu |
| m4 | Pagina comenzii arată în continuare „Ce urmează: Faci transferul…” după plată integrală sau expirare | `/comanda/{token}/` | nu |
| m5 | Configurator: „Estimarea se trimite exclusiv prin e-mail”, dar fără tarif confirmat e-mailul nu conține nicio estimare | `/configurator-cabane-lemn/` | nu |
| m6 | E-mailul intern arată valoarea brută „Stadiu land_and_project” | e-mail `lead.*` intern | nu |
| m7 | Chat pe `/tiny-house-22/` fără context de pagină: nu răspunde la „Ce trebuie să pregătesc pe teren?”; întrebat de „casa de 22 m² în Franța” pe pagina Poiana răspunde despre Poiana | `node tests/qa/chat.js` | nu |
| m8 | Eroarea formularului de transfer din chat cere „numele” deși numele este deja cunoscut | `node tests/qa/chat-handoff.js` | nu |
| m9 | Formularele de cerere: validare doar nativă a browserului la câmpuri goale — balon în limba browserului („Please fill out this field”), fără `aria-invalid`/rezumat de erori; mesajul de succes nu are `role="status"` | `/contact/`, `node tests/qa/keyboard.js` | nu |
| m10 | Checkout: `aria-invalid` pe bifa de termeni fără `aria-describedby` | `/finalizare-comanda/` | nu |
| m11 | Lightbox: `<dialog>` deschis nemodal — din 10 apăsări Tab, 2 scot focusul din dialog; `alt` gol pe fotografia mărită; butoanele anterior/următor au dimensiune 0 când există o singură fotografie. Escape închide și readuce focusul corect. | pagina de model, „Mărește fotografia” | nu |
| m12 | Ținte tactile sub 44 px: „Vezi casa de 22 m²” 176×27, „Descarcă ghidul (PDF)” 203×27, „Setări cookies” 98×24, firimituri 34 px, sugestii chat 36 px, linkuri subsol chat 32 px | `node tests/qa/sweep.js` | nu |
| m13 | Meta descriere lipsă pe `/tiny-house-22/pensiuni-comenzi-multiple/` (indexabilă) și `/compara/` (noindex); descrieri generate cu cuvinte lipite („CabanaPoiana MaruluiCabana…”) sau text-șablon | `node tests/qa/crawl.js` | nu |
| m14 | `/index.php/contact/` răspunde 200 (conținut duplicat; canonicalul indică adresa corectă) | — | nu |
| m15 | Motorul de redirecționări: rândurile cu status 302 sunt servite ca 301; șirul de interogare se pierde | rând de test în `redirects` | nu |
| m16 | Liniile de ofertă fără capitol apar sub titlul „Articole” | PDF ofertă | nu |
| m17 | Răspunsul clientului pe pagina privată creează sarcină, dar nu trimite e-mail vânzătorului | „Sunt interesat” | nu |
| m18 | Supraplata este acceptată fără avertisment la confirmare (comanda devine „plătită”, se deschide excepția „overpayment”) | admin financiar | nu (posibil intenționat) |
| m19 | `/_styleguide/` este public (200, noindex) în mediul local — de confirmat că e oprit în producție | — | nu |
| m20 | Tiny 22 demo la 1440 px: jumătatea dreaptă goală (fără imagine demo) | `1440-tiny-house-22.jpg` | nu |
| m21 | A doua cerere de la aceeași persoană în aceeași sesiune ajunge automat în „Carantină spam”, fără e-mailuri | `node tests/qa/flow-lead.js` | nu (de confirmat pragul) |

## 3. Ce a trecut (pe scurt, cu dovezi)

- **Responsive** (Chromium, 360/390/768/1440 × 11 pagini): fără derulare orizontală, un singur H1, fără imagini fără dimensiuni sau
  rupte, fără erori de consolă/5xx; bannerul de cookies și butonul de chat nu se suprapun; bara mobilă se ascunde peste formular.
  Capturi: `docs/screenshots/qa/{360,390,768,1440}-*.jpg`.
- **Cerere → ofertă:** deviz rapid Poiana Mărului calculat pe server (56.960 EUR fără TVA; terasa „Necesită ofertă”, total neschimbat);
  prețul modificat în DOM și câmpurile de preț injectate sunt ignorate; dublu click = o cerere; XSS afișat escapat în admin.
  Ofertă calculată de mână = ecran = PDF (3 pagini A4) = DOCX = XLSX (formule): 54.538,58 + 11.453,10 = **65.991,68 EUR**.
  Trimitere cu dublu click = un e-mail cu PDF și link privat. Link invalid 404, expirat 410 (simulat), revocat 403, fără CSRF 419.
- **Tiny 22 demo:** livrare cunoscută cu defalcare; destinație necunoscută → „Necesită cotare”, fără total; sumele injectate sunt
  ignorate; dublu click = o comandă; dovada nu schimbă suma încasată; fișiere php/svg/html/pdf fals respinse; doar rolul financiar
  (cu 2FA) confirmă încasări — administratorul și vânzările nu au acțiunea; referință bancară dublată refuzată; plată parțială;
  ultima unitate în paralel → o singură comandă; expirare (simulată) eliberează stocul o singură dată; anulare eliberează stocul.
  SKU-ul real în draft (fără preț/IBAN): toate adresele de magazin 404, zero comenzi, chiar cu statusul forțat „activ” în bază.
- **Confidențialitate:** 128 de URL-uri parcurse, JS/CSS compilate, `/api/quote`, `/api/leads`, e-mailuri, PDF/DOCX/XLSX — niciun tarif
  pe m², cost, marjă sau notă internă. `.env`, `storage`, `vendor`, `database`, `docs`, `_kit`, `dist` → 404; dovezile de plată 403.
- **Securitate:** CSRF pe toate POST-urile publice; limite de cereri cu 429 + `Retry-After`; XSS reflectat escapat; fără redirecționare
  deschisă; antete de securitate prezente (CSP cu `'unsafe-inline'`); matricea de roluri respectată (editor/traducător/vânzări 403 în
  afara zonei lor); 2FA impus pentru superadmin, administrator și financiar.
- **SEO:** canonical cu bară finală pe toate paginile indexabile; hreflang doar către pagini existente; 67 de URL-uri în sitemap,
  toate 200, fără draft/demo/noindex; JSON-LD valid, `Offer` doar unde prețul e aprobat; 404 și 410 reale; robots local blochează tot.
- **Asistent:** răspunde cu sursă la preț și montaj; refuză IBAN, injecția de instrucțiuni și regulile interne; XSS neexecutat;
  dialog cu focus prins și Escape; transferul cu acord creează exact o cerere cu rezumat.
- **Accesibilitate (calculat, fără axe):** 0 eșecuri de contrast pe ~2.300 de noduri de text verificate pe 9 pagini × 2 lățimi;
  toate câmpurile au etichetă; toate linkurile/butoanele au nume; fără id-uri duplicate; link „Sari la conținut”; focus vizibil pe
  toate opririle Tab; nicio animație activă cu `prefers-reduced-motion`; formularul de contact completat și trimis numai din
  tastatură (ordine logică, cerere creată).

## 4. Performanță — laborator Playwright (NU Lighthouse, NU date din teren)

Emulare mobil 390×844, CPU ×4, ~1,6 Mbps / 150 ms, mediana a 3 rulări, server PHP integrat fără compresie. Desktop și checkout nemăsurate.

| Pagină | LCP | FCP | CLS | TBT aprox. | Cereri | Total | JS comprimat |
|---|---|---|---|---|---|---|---|
| `/` | 1608 ms | 1312 ms | 0,008 | 130 ms | 15 | 522 KB | 11,3 KB |
| `/cabane-case-lemn/` | 2316 ms | 968 ms | 0 | 43 ms | 11 | 388 KB | 8,6 KB |
| `/cabane-case-lemn/poiana-marului/` | 1392 ms | — | 0,058 | 110 ms | 12 | 269 KB | 12,3 KB |
| `/configurator-cabane-lemn/` | 1044 ms | — | 0 | 71 ms | 10 | 185 KB | 9,3 KB |
| `/tiny-house-22/` | 1048 ms | — | 0,009 | 115 ms | 8 | 172 KB | 5,3 KB |

Fără cereri către terți. În bugetul din mandat (JS ≤ 150 KB, hero ≤ 250 KB). Antetele de cache lung pentru fișiere statice vin din
`.htaccess` și nu au putut fi verificate aici.

## 5. Modificări făcute de QA

- `app/Http/Middleware/EnsureTrailingSlash.php` — două linii (`reflash()`), defectul M6.
- Fișiere noi doar în `tests/qa/`, `docs/screenshots/qa/`, `docs/QA-RAPORT.md`, `docs/ACCEPTANCE.md`.
- Fișierele de test create la rulare în `storage/app/private` (o ofertă PDF, o dovadă) au fost șterse; în `storage/logs/laravel.log`
  au rămas e-mailurile de test (mailer `log`).
- `app/Providers/Filament/AdminPanelProvider.php` apare modificat în `git status` — **nu** este modificarea QA.
