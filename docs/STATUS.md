# PODREG 2027 — stare

Actualizat: 2026-12-31. Ramura: `claude/wizardly-hawking-6zb1s5`. Versiune: vezi `VERSION`.
**Producția NU este declarată gata.** Lista a ceea ce lipsește este la final. Criteriile de acceptare, cu dovezi: `docs/ACCEPTANCE.md`.

## Module

| Modul | Stare | Unde | Documentație |
|---|---|---|---|
| Fundație (bani, preț, cereri, outbox, roluri, traduceri) | implementat, testat | `app/Support`, `app/Domain/{Pricing,Crm,Outbox}` | `docs/DECISIONS.md` |
| Site public (SSR, configurator inline, SEO) | implementat, testat; conținutul site-ului vechi, curățat și rearanjat (decizia 33) | `app/Http/Controllers/Public`, `resources/views/public`, `app/Domain/Seo` | `docs/DESIGN.md`, `docs/SEO-PLAN.md` |
| Google și SEO (panou, acord, Search Console, întrebări) | implementat, testat cu răspunsuri Google simulate; neprobat cu conturi reale | `app/Domain/Google`, `app/Domain/Seo`, `resources/js/core/google.js` | `docs/MANUAL-PATRON.md` |
| CMS | implementat, testat; parțial: salvare automată în wizard, subtitrări video | `app/Filament/Resources/Cms`, `app/Domain/Cms` | `docs/MANUAL-PATRON.md`, `docs/CMS-BLOCURI.md` |
| CRM și ofertare (PDF/DOCX/XLSX), devize cu „Aprob trimiterea” | implementat, testat | `app/Filament/{Resources,Pages}/Crm`, `app/Domain/Offers` | — |
| Magazin Tiny House 22 m² | publicat cu datele reale; comanda cu transfer închisă până la IBAN, avans, termen de rezervare și termeni aprobați | `app/Domain/Shop`, `resources/views/shop` | `docs/CHECKLIST-TINY22.md` |
| Import WordPress + CRM vechi | site-ul public importat din pagini; CRM-ul real NEimportat (doar date de probă) | `app/Domain/Import` | `docs/MIGRATION.md` |
| Asistent AI | implementat, testat; furnizor extern doar simulat | `app/Domain/Chat` | `docs/AI-ASISTENT.md` |
| Instalare, actualizări, backup, securitate | implementat; demonstrat pe SQLite și MariaDB 10.11; cPanel real netestat | `app/Domain/Ops`, `public/install.php`, `scripts/` | `docs/INSTALARE-CPANEL.md`, `docs/UPDATE-ROLLBACK.md`, `docs/RECUPERARE.md`, `docs/SECURITATE.md` |
| Localizare EN/FR/BG | interfața publică tradusă; nicio limbă activată | `lang/` | `docs/TRADUCERI.md` |
| Conținut, concurență, campanie | propuneri, neaprobate | `docs/{CONCURENTA,COPY-REVIZUIT,CAMPANIE-IANUARIE}.md` | — |

## Verificări

- `php artisan test`: 618 teste, 618 trecute (31 dec. 2026, SQLite in-memory).
- Instalare curată + actualizare A→B + pachete respinse + rollback: `scripts/test-update.sh sqlite|mysql` (73/73 fiecare), `scripts/test-htaccess.sh` (84/84).
- Verificarea independentă în browser: `docs/QA-RAPORT.md`.

## Ce lipsește pentru producție

Decizii luate de proprietar la 2026-12-31 (vezi `docs/DECISIONS.md` 24–31): fără exporturi, prețurile de pe site aprobate ca atare, Tiny House 22 m² cu date reale, pagini demo eliminate, devizul pleacă doar cu „Aprob trimiterea”.

De la proprietar:
- pentru comanda online Tiny House 22 m²: IBAN și beneficiar (din panou, rol Financiar), contul în RON și aprobarea termenilor de vânzare (avansul de 5.000 RON și rezervarea fără termen sunt setate) — `docs/CHECKLIST-TINY22.md`;
- fișa tehnică Tiny House 22 m², tarifele de transport, prețul de după cele 10 contracte de lansare;
- e-mail oficial, statutul de plătitor de TVA, reprezentant legal, conturi sociale;
- confirmarea cotei de TVA (21% în setări) și a șablonului de proformă de către contabil;
- o consultație juridică pe textele legale — întrebările sunt în `docs/JURIDIC.md`;
- revizia nativă a traducerilor înainte de activarea EN/FR/BG — `docs/TRADUCERI.md`;
- furnizorul AI extern și limitele de cost (din panou).

Tehnic, neverificat în acest mediu:
- un cont cPanel real (File Manager, Cron Jobs, limitele găzduirii), HTTPS real, SMTP real;
- MySQL (Oracle) și alte versiuni de MariaDB decât 10.11; baze mari;
- Safari (WebKit) și Lighthouse;
- concurența reală la ultima unitate din stoc;
- cheia de semnare a pachetelor trebuie generată și păstrată de proprietar (`php scripts/generate-signing-key.php`).

La instalare: `install.php` încarcă singur conținutul (`podreg:install-content`); fotografiile vin în arhivele separate `podreg-fotografii-NN.zip` — vezi `docs/INSTALARE-CPANEL.md`.
