# Acceptare — PODREG 2027 (mandat §12 și cerințele-cheie din §11)

Data: 2026-12-31 · Întocmit de QA independent. Detalii, pași și defecte: `docs/QA-RAPORT.md`. Scripturi: `tests/qa/`.

**Concluzie: producția NU este declarată gata.** Lipsesc verificări pe mediul real (cPanel, MySQL/MariaDB, Apache, SMTP), WebKit,
Lighthouse, datele comerciale confirmate pentru Tiny House 22 și remedierea defectelor majore M1–M5 și M7.

## Legendă

| Status | Înseamnă |
|---|---|
| **testat automat** | implementat și acoperit de teste PHPUnit care trec (suita: 531 trecute, 0 eșuate) |
| **verificat în browser** | parcurs manual/scriptat în Chromium pe serverul local, de QA |
| **simulat** | condiția a fost provocată artificial (date modificate în bază, mailer `log`, provider fals) |
| **parțial** | o parte merge, o parte nu sau nu a fost verificată — vezi observația |
| **neimplementat** | nu există |
| **nu se poate verifica aici** | cere un mediu indisponibil |

Valabil pentru toate rândurile: **neverificat pe cPanel real, neverificat pe MySQL real, neverificat pe WebKit real**; e-mailurile
sunt doar în log; „în browser” înseamnă Chromium headless.

## §12 — criterii de acceptare

### Migrare

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Fiecare URL sursă are destinație sau excepție explicită | **parțial** | 132 de URL-uri `import_sources` cerute pe rând: 14 marcate `imported` răspund 404 fără redirecționare, tabelul `redirects` e gol (defect M2). 41 de URL-uri EN sunt excepții documentate (404). |
| Fiecare fișier sursă are destinație sau excepție | testat automat | `tests/Feature/Import/WpImportTest.php`, `Cms/ImportedContentIntactTest.php`; neverificat manual fișier cu fișier |
| Zero pierderi neexplicate | **parțial** | vezi M2; rapoartele de reconciliere din `docs/MIGRATION.md` nu au fost reconciliate independent |
| Delta | testat automat | `test_delta_updates_untouched_entities_and_never_overwrites_local_edits` (pe site vechi simulat — `FakesLegacySite`) |
| Reimport | testat automat | `test_reimport_twice_is_idempotent`, `test_reimport_twice_creates_zero_duplicates` |
| Rollback import | testat automat | `test_original_and_proposals_written_by_the_import_restore_only_their_language_exactly`; neverificat în browser |

### CMS

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Editorul creează și traduce un model (poze, video, plan, preț, opțiuni, categorie) fără dezvoltator | testat automat | `Cms/EditorPublishesModelTest::test_editor_creates_translates_and_publishes_a_model_and_restores_a_version`. **Neparcurs manual în browser cu 10 poze reale.** |
| Restaurarea versiunii | testat automat | `Cms/RevisionTest::test_restore_returns_exactly_the_old_content_and_adds_a_restore_revision` |
| Limitele rolurilor editor/traducător | verificat în browser + testat automat | `tests/qa/roles.js`: traducătorul nu creează pagini, câmpurile RO și netraductibile sunt dezactivate; `Cms/RoleAuthorizationTest` |
| Nu se publică traduceri incomplete | **parțial** | paginile EN publicate au titluri/meniu în română și linkuri rupte (defect M3) |

### Configurator

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Mod de test 375: 60 m² = 22.500 EUR | verificat în browser + testat automat | cu `PODREG_PRICING_TEST_MODE=true`: e-mail „22.500 EUR fără TVA”; `GenericConfiguratorTest`, `PricingRegressionTest` |
| Limite 9/10/300/301 | verificat în browser + testat automat | server: 9, 301, 9.99, „abc”, −5 → 422; 10 și 300 → 201; `test_limits_9_10_300_301` |
| Prețul de model | verificat în browser | Poiana Mărului 56.960 EUR fără TVA din `/api/quote`; preț modificat în DOM ignorat (în bază 5.696.000 unități minore) |
| Confidențialitatea tarifului | verificat în browser | „375” și tariful pe m² absente din HTML, JS, JSON, e-mail, PDF, chat (crawl 128 URL-uri); răspunsul public are sumele `null` |
| TVA | verificat în browser + testat automat | ofertă 21 %: 54.538,58 + 11.453,10 = 65.991,68 calculat de mână = PDF = DOCX = XLSX. **Excepție: e-mailul de ofertă etichetează greșit totalul (M1).** |
| Valori ambigue blochează calculul | verificat în browser | modelele cu `44,875` etc. afișează „preț afișat ca pe site” și „Necesită ofertă”; API cu sume `null` |
| Terasa opțională nu se taxează fără regulă | verificat în browser | opțiunea → „Necesită ofertă”, totalul rămâne 56.960 |

### CRM

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Contact → pipeline | verificat în browser | `tests/qa/flow-lead.js`, `keyboard.js`: POD-2026-00001, -00011 |
| Configurator → pipeline | verificat în browser | `tests/qa/configurator.js` |
| Chat → pipeline | verificat în browser | `tests/qa/chat-handoff.js`: o singură cerere, sursă `chat`, cu rezumat |
| Checkout → pipeline | verificat în browser | comanda CMD-2026-00001 creează cerere cu sursa `checkout` |
| SMTP căzut | **simulat** (doar testat automat) | `test_smtp_down_keeps_lead_and_retries_then_delivers`, `test_smtp_down_keeps_the_offer_shows_it_in_undelivered_and_manual_resend_works`. Neverificat cu un SMTP real. Atenție la M5. |
| Dublu click | verificat în browser + testat automat | o cerere, o ofertă, un e-mail, o comandă, o încasare la dublu click |
| Același client, proiecte diferite | testat automat | `test_same_contact_two_projects_are_linked`, `test_same_person_two_models_are_two_linked_requests`. În browser a doua cerere din aceeași sesiune a intrat în „Carantină spam” (m21). |
| PDF | verificat în browser | 3 pagini A4, diacritice corecte, cifre identice cu ecranul |
| DOCX | verificat în browser | descărcat, aceleași cifre |
| XLSX | verificat în browser | totaluri ca formule, diferență de control 0 |
| Contractul în patru limbi | testat automat | `Crm/StudyFeeAndContractTest`, `OfferDocumentsTest` (inclusiv `test_bulgarian_is_written_in_cyrillic`). **Negenerat și necitit manual; textele juridice nu sunt validate de specialiști.** |
| Taxa de studiu se scade o singură dată | testat automat | `test_study_fee_is_deducted_exactly_once`; neverificat în browser |
| Monede fără conversie implicită | testat automat | `Crm/OfferTotalsTest`, `App\Support\Money`; neverificat în browser |
| Link privat de ofertă | verificat în browser | noindex, no-store; invalid 404, expirat 410 (simulat), revocat 403 |

### Tiny House 22

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| SKU 22 separat de 23 | verificat în browser + testat automat | pagini, prețuri și date structurate separate; `Shop/SkuSeparationTest` |
| Fără IBAN/preț confirmat nu se acceptă transfer | verificat în browser + testat automat | SKU real în draft: toate adresele de magazin 404, zero comenzi, chiar cu status forțat „activ”; `Shop/TransferGateTest` |
| Ambele moduri (informare / vânzare) | **parțial** | vânzarea verificată în browser pe date demo; modul „doar informare” nu a putut fi activat manual (rămâne 404) — doar `Shop/CampaignGateTest` |
| Logistică necunoscută | verificat în browser | „Necesită cotare”, fără total, formular de cerere logistică |
| Plată parțială | verificat în browser | 5.000 → „plătit parțial”; apoi 40.000,50 |
| Dublură | verificat în browser | referință bancară dublată refuzată; dublu click = o încasare |
| Anulare | verificat în browser | stoc eliberat, e-mail către client |
| Rezervare expirată | **simulat** | termenul mutat în trecut în bază + `shop:expire-reservations`; a doua rulare 0; plata târzie deschide excepție |
| Ultima unitate simultan | verificat în browser (2 sesiuni paralele) + testat automat | o singură comandă; celălalt primește mesaj clar |
| Doar financiarul confirmă încasări | verificat în browser | administratorul și vânzările nu au acțiunea; 2FA obligatoriu |
| Date comerciale reale (preț, IBAN, termeni, stoc) | **în așteptare** | totul este demonstrativ, marcat TEST; `docs/CHECKLIST-TINY22.md` |

### Asistent AI

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Surse | verificat în browser | răspunsurile despre preț și montaj citează sursa |
| Actualizare | testat automat | `Chat/ChatKnowledgeTest`; în browser doar `chat:reindex` |
| Escaladare | **parțial** | transferul cu acord funcționează (o cerere); conversația se blochează după oferta de transfer (defect M4) |
| Confidențialitate | verificat în browser | refuză IBAN, reguli interne, injecție; `Chat/ChatSafetyTest` |
| Lipsa unui răspuns | verificat în browser | mesaj onest + ofertă de transfer; pe `/tiny-house-22/` lipsește contextul paginii (m7) |
| Indisponibilitatea providerului | **simulat** (doar testat automat) | `Chat/ChatProviderTest` (provider fals, circuit breaker, limite de cost). Niciun furnizor extern real configurat sau apelat. |

### UX și SEO

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Playwright mobil și desktop | verificat în browser | Chromium, `tests/qa/sweep.js` |
| WebKit | **nu se poate verifica aici** | WebKit indisponibil în acest mediu (executabil lipsă; nu s-a instalat) |
| 360/390/768/1440 px | verificat în browser | 11 pagini × 4 lățimi, fără derulare orizontală; `docs/screenshots/qa/` |
| Tastatură | **parțial** | formular de contact trimis numai din tastatură; chat OK; lightbox scapă focusul (m11); pop-up mobil fără Escape (M7). Checkout parcurs din tastatură: neverificat cap-coadă. |
| reduced-motion | verificat în browser | nicio animație activă cu `prefers-reduced-motion: reduce` pe 9 pagini |
| Formulare fără pierdere de stare | verificat în browser | checkout păstrează valorile la eroare; eroarea la dovada respinsă se pierdea — reparat (M6) |
| URL-uri localizate | **parțial** | RO corect; EN cu linkuri rupte și `/en/` 404 (M3) |
| Date structurate | verificat în browser | JSON-LD valid pe toate paginile; `Offer` doar unde prețul e aprobat |
| Capturi comparative | **parțial** | capturi noi în `docs/screenshots/qa/`; comparația cu site-ul vechi nu a fost făcută (site-ul live nu a fost atins) |
| Canonical, hreflang, sitemap, robots, 404/410 | verificat în browser | 67 de URL-uri în sitemap, toate 200. Robots de producție: doar testat automat. |
| Contrast | verificat în browser (calculat) | 0 eșecuri WCAG AA pe ~2.300 de noduri de text; fără axe/Lighthouse |

### Operare

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| ZIP de instalare | **parțial** | `dist/podreg-0.1.0-full.zip` există, conținut verificat (fără secrete/dev). **Neinstalat pe cPanel; instalatorul neparcurs în browser** (`Ops/InstallerTest` trece). |
| ZIP de update | **parțial** | niciun pachet de update în `dist/`; fluxul are doar teste (`Ops/UpdateRunnerTest`, `PackageVerifierTest`) |
| Reproductibilitate | neverificat | build-ul nu a fost repetat pentru a compara hash-urile |
| Hash-uri | verificat | `sha256sum -c dist/SHA256SUMS` OK |
| Update valid și respins | testat automat | `test_update_page_verifies_a_package_and_rejects_a_tampered_one`; neexecutat între două build-uri reale de QA |
| Recuperare / rollback | testat automat | `test_failure_during_migration_restores_files_and_database`, `test_database_is_not_restored_over_recent_payments`, `Ops/BackupTest` (restaurare într-o bază temporară SQLite) |
| Coadă cron | **simulat** | `outbox` și `shop:expire-reservations` rulate manual din CLI; cron cPanel neverificat |
| Fișiere private inaccesibile public | verificat în browser + testat automat | 404 pe `.env`, storage, vendor, database, docs; dovezi 403; `Ops/PrivateFilesTest`. Regulile `.htaccess` neexercitate (fără Apache). |

### Lighthouse și performanță

| Criteriu | Status | Dovadă / observație |
|---|---|---|
| Lighthouse 100 (performanță, accesibilitate, bune practici, SEO), mediana a 3, mobil și desktop | **nu se poate verifica aici** | Lighthouse indisponibil; niciun scor Lighthouse nu este raportat |
| LCP/CLS în laborator, mobil | verificat în browser (Playwright, nu Lighthouse) | LCP 1,0–2,3 s, CLS ≤ 0,058 pe 5 pagini; tabel în `QA-RAPORT.md` §4. Desktop și checkout nemăsurate. |
| INP și date din teren (p75) | **nu se poate verifica aici** | nu există trafic real |
| Buget JS ≤ 150 KB, hero ≤ 250 KB, fără terți | verificat în browser | JS 5–12 KB comprimat; fără cereri către terți |
| Build de producție | **parțial** | asseturile sunt cele compilate; aplicația a rulat cu `APP_ENV=local` (producția cere instalare) |

## §11 — cerințe-cheie

| Cerință | Status | Dovadă / observație |
|---|---|---|
| Laravel stabil, Blade SSR, Filament pentru administrare | verificat | Laravel 13, PHP 8.3; `route:list` 210 rute |
| MySQL/MariaDB utf8mb4 | **nu se poate verifica aici** | toate testele și rulările sunt pe SQLite |
| Fără Node/Redis/worker/SSH în producție; cron cu scheduler | parțial | arhitectura respectă (coadă `database`); cron real neverificat |
| `config:cache` / `route:cache` funcționează | verificat | rulate cu succes, apoi `optimize:clear` |
| Nu se expun `.env`, vendor, loguri, storage privat | verificat în browser (server PHP) | Apache neverificat |
| Pachet fără date reale, chei, dump, node_modules, debug | verificat | inspecția arhivei `full` |
| `install.php` (secret, CSRF, verificări, blocare după succes) | testat automat | `Ops/InstallerTest`; în browser doar: `/install.php` → 403 fără secret |
| Update ZIP cu manifest, hash, semnătură; respinge pachete modificate | testat automat | `Ops/PackageVerifierTest`, `UpdateRunnerTest` |
| Blocare concurentă, backup verificat, rollback, nu restaurează peste încasări recente | testat automat | `test_concurrent_update_is_blocked_by_lock`, `test_database_is_not_restored_over_recent_payments` |
| Instalare curată și update între două build-uri reale | **nu se poate verifica aici** | cere cPanel și două pachete; doar teste automate |
| Roluri cu privilegii minime | verificat în browser + testat automat | `tests/qa/roles.js`; `Cms/RoleAuthorizationTest`, `Ops/UsersResourceTest` |
| 2FA pentru acces sensibil | verificat în browser | superadmin, administrator, financiar trimiși la configurarea 2FA; TOTP configurat și folosit |
| Audit | parțial | jurnalul există și e restricționat pe rol; conținutul nu a fost auditat intrare cu intrare |
| Rate limit | verificat în browser | 429 + `Retry-After` pe quote, leads, chat, ofertă, livrare, dovadă, login |
| Validări server-side | verificat în browser | sume și prețuri din client ignorate; limite configurator; fișiere |
| Fișiere private cu verificări de tip și acces | verificat în browser | php/svg/html/extensie dublă/pdf fals respinse la cerere și la dovadă |
| Backup și test de restaurare | testat automat | `Ops/BackupTest` (SQLite); MySQL neverificat |
| Retenție, export și ștergere date | testat automat | `Ops/PrivacyAndStatusTest`; neverificat în browser |
| Cookie-uri opționale izolate | verificat în browser | cu „Doar necesare” nu pleacă nicio cerere către terți |
| Texte contractuale/fiscale/confidențialitate validate de beneficiar și specialiști | **în așteptare** | `/termeni-si-conditii/` nepublicat (404); termenii Tiny 22 sunt text TEST |
| Calitatea codului (`pint`) | **parțial** | `pint --test` eșuează pe 2 fișiere |

## Ce trebuie făcut înainte de orice declarație „gata de producție”

1. Remedierea M1–M5 și M7 din `docs/QA-RAPORT.md` și retestare.
2. Instalare reală pe cPanel cu MySQL/MariaDB: instalator, cron, SMTP, `.htaccess`, un update valid și unul respins, o restaurare.
3. Rulare pe WebKit/Safari real și Lighthouse (mobil + desktop, mediana a 3) pe build de producție.
4. Date confirmate pentru Tiny House 22 (preț, IBAN, stoc, termeni) și texte juridice validate.
5. Decizie pentru cele 14 URL-uri fără destinație și pentru versiunea EN (publicare completă sau retragere + 301).
