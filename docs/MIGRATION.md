# PODREG 2027 — Migrarea conținutului și a CRM-ului vechi

> **Stare reală (nu „migrare completă”)**: tot ce se află acum în aplicație provine dintr-un **crawl public, politicos
> (doar GET)** al site-ului https://podreg.ro și dintr-un **fixture anonim** pentru CRM. Migrarea se poate declara
> completă abia după ce proprietarul livrează exporturile din secțiunea 3 și reconcilierea se reface pe ele.
> Implicit tot conținutul importat este **draft**; publicarea „ca pe site” se face doar explicit, cu `--publish-as-is`
> (folosită în baza de import și în snapshot, pentru comparație 1:1). Niciun preț nu este aprobat automat.

## 1. Ce face importatorul

| Comandă | Rol |
|---|---|
| `php artisan podreg:import:discover` | Unifică sursele: CSV-ul cu 44 URL-uri, URL-urile din mandat (§3.1), `robots.txt`, sitemap-uri, REST public WordPress, meniuri/subsol, linkuri interne, `hreflang`, `/en/`. Verifică varianta `www` și stabilește domeniul canonic din răspunsuri reale. Scrie `import_sources`. |
| `php artisan podreg:import:run` (alias `podreg:import:fetch`, `podreg:import`) | Arhivează HTML-ul original (`storage/app/import/raw/`, cu `.meta.json`: sursă, limbă, dată, sha256), extrage semantic și mapează în Category / CatalogItem / Page / Media / Price / Redirect. |
| `php artisan podreg:import:reconcile` | Rapoarte CSV + Markdown în `storage/app/import/reports/`. `--strict` întoarce cod 1 dacă vreo sursă nu are destinație sau excepție. |
| `php artisan podreg:import:report --update-docs` | Rezumatul rulărilor; actualizează secțiunea 7 din acest document. |
| `php artisan podreg:import:delta` | Reimport incremental după hash; nu suprascrie editările locale. |
| `php artisan podreg:import:crm` | Importul CRM-ului vechi v0.3.1 din dump SQL (fără server MySQL) sau dintr-o conexiune secundară. |
| `php artisan podreg:import:snapshot` | Exportă rezultatul importului în `database/fixtures/import/site-snapshot/*.json` (chei stabile, fără ID-uri, fără fișiere media). |
| `php artisan podreg:import:load-snapshot` | Încarcă snapshotul comis într-o bază nouă, fără re-crawl. Idempotent; `--as-draft`, `--dry-run`. |
| `php artisan podreg:import:site-facts` | Fișă pentru echipa de UI: domeniu, meniu, subsol, logo, culori, fonturi, contact. |

Toate comenzile au `--dry-run` (tranzacție anulată la final; jurnalul JSONL rămâne în `storage/app/import/logs/`),
iar cele de import au loturi (`--limit`, `--only=/cale/*`) și reluare (`--resume`).

```bash
# descoperire completă, apoi pilot pe câteva pagini, apoi tot
php artisan podreg:import:discover
php artisan podreg:import:run --only=/ --only=/tiny-house-23/ --only=/cabane-case-lemn/poiana-marului/ --dry-run
php artisan podreg:import:run --resume            # reia de unde a rămas
php artisan podreg:import:run --locale=en --retry-challenged --limit=10
php artisan podreg:import:reconcile --strict && php artisan podreg:import:report --update-docs
php artisan podreg:import:delta --discover        # sincronizare incrementală
php artisan podreg:import:crm --dump=/cale/privata/crm.sql --storage=/cale/privata/storage --dry-run
```

Configurare: `config/import.php` (variabile `IMPORT_BASE_URL`, `IMPORT_DELAY_MS`, `IMPORT_STORAGE_ROOT`). Clientul HTTP
trimite un singur fir, cu pauză ≥ 1,1 s, `User-Agent: PodregMigrationBot/1.0`, respectă `robots.txt`, nu trimite formulare
și nu face POST. După trei ecrane de verificare consecutive rularea se oprește singură.

### „Datele identic cum sunt pe site” (instrucțiunea proprietarului)

- Textele, titlurile, denumirile, ordinea secțiunilor și a galeriilor, imaginile, alt-urile, legendele și cifrele se preiau
  **literal**. Importatorul nu rescrie, nu corectează și nu rezumă; elimină doar scripturile și marcajul builder-ului.
- Prețul se păstrează exact cum e afișat (`prices.raw_source_value`, plus blocul `price_note` în poziția lui din pagină), ca să
  poată fi afișat identic. Regula de siguranță rămâne: valoarea ambiguă nu primește `amount_minor`, nu se aprobă și nu intră
  în calcul automat.
- Anomaliile (secțiunea 7) **nu sunt corectate în date**; sunt doar propuneri editoriale pentru proprietar.
- `podreg:import:run --publish-as-is` publică exact ce s-a importat (`status = published`, limba în `published_locales`):
  RO pentru toate paginile, EN doar unde `/en/` are traducere reală. Prețurile rămân neaprobate și nepublice. Excepție de
  siguranță: o pagină care conține un tarif generic pe m² rămâne draft (acum: `/termeni-si-conditii/`) până la decizia editorială.
- Reproducere fără crawl: `php artisan podreg:import:load-snapshot` (apoi fișierele media din `storage/app/public/media/import`;
  snapshotul conține doar `source_url` + `path`). Conținutul din snapshot înlocuiește textele locale de rezervă ale
  entităților cu același `source_key` / `code`.

### Titluri, fișă tehnică și forma blocurilor

- **Titlul** unei pagini este H1-ul ei când există exact unul. Paginile cu mai multe H1 (categoriile, unde fiecare produs
  listat are H1) primesc titlul real al paginii din `<title>` (fără sufixul „– PODREG …”), nu H1-ul primului produs; ele nu
  primesc rezumat automat (primul paragraf aparține unui produs).
- **Fișa tehnică structurată** (`area_built_m2`, `area_useful_m2`, `area_terrace_m2` + `terrace_is_optional`, `levels`,
  `dimensions`, `rooms`) se completează **doar** din rânduri etichetate explicit în pagina românească (ex. „Suprafață
  construită: 57,75 m²”). Etichetă cu calificative, valoare „aproximativ”, separator ambiguu sau valori contradictorii în
  aceeași pagină → câmpul rămâne `NULL` (nimic dedus). `spec_sources[câmp]` reține URL-ul și textul exact
  (`source`, `text`, `via = import`). Textul literal rămâne oricum în blocuri. Importul nu suprascrie o valoare pusă local.
- **Forma blocurilor** scrisă de import este cea **plată**: `{"type": "rich_text", "heading": {"level", "text"}, "html"}`,
  `gallery` (`images[]` cu `media_key`, `url`, `alt`, `caption`, `media_id`), `specs_table` (`rows`), `price_note` (`raw` =
  șirul exact de pe site), `faq` (`items[]` cu `question`/`answer`), `cta`, `video`, `embed`. Ea este citită fără pierderi de
  `App\Domain\Cms\BlockRegistry::normalize()` (CMS) și `App\View\Content::flatten()` (public); contractul este verificat
  de `tests/Feature/Cms/ImportedContentIntactTest.php` și `tests/Feature/Public/SnapshotFidelityTest.php`. Importul nu
  rescrie blocurile în altă formă, ca originalul să rămână comparabil cu arhiva.
- **`load-snapshot` pe entități existente** (seed, pilot, CMS): se actualizează conținutul de pe site, dar **nu** se ating
  câmpurile care nu vin de pe site — `price_display`, `configurator_enabled`, `package_id`, `sku`, `is_featured`, `position`,
  `delivery_stage`, `construction_type`, `template`, `includes/excludes/conditions/delivery`, programarea publicării — și nici
  prețurile aprobate sau publice (se înlocuiesc doar ciornele de preț provenite din import). O valoare tehnică existentă
  local nu este înlocuită și nu este ștearsă cu `NULL`. Entitățile noi primesc `price_display = none`; șirul exact al
  prețului rămâne în blocul `price_note`.

### Reguli de mapare (WordPress → aplicația nouă)

- **Cheie stabilă**: `source_key = wp:/cale/` (independentă de domeniu), respectiv `wpmedia:/wp-content/uploads/…` pentru
  fișierul original (fără sufixul `-LxH`). Idempotența se ține în `legacy_id_maps` (`system=wordpress`, `legacy_table=url`):
  `source_hash` = hash-ul extragerii semantice, `local_hash` = hash-ul câmpurilor locale la ultimul import.
- **Slug-uri și căi păstrate**: `catalog_items.path_ro` reproduce calea veche, inclusiv pentru modelele aflate la rădăcina
  site-ului (ex. `/cabana-comandau/`, `/tiny-house-23/`). Redirecturile se creează doar unde calea nu poate fi păstrată.
- **Tipul construcției și stadiul livrării sunt separate.** Tipul se deduce din categorie/meniu/cale (`config/import.php`).
  Coloana `delivery_stage` este NOT NULL în schemă, deci importul pune valoarea implicită `executed_project`
  („proiect executat”) — **de confirmat manual pe fiecare model**. Specificațiile fără rând etichetat explicit rămân `NULL`.
- **Blocuri**: builder-ul Elementor este recompus în `blocks` JSON (`rich_text`, `gallery`, `specs_table`, `price_note`,
  `faq`, `cta`, `video`, `embed`). Scripturile vechi, nonce-urile și handler-ele inline se elimină; embed-urile externe
  (ex. tururi virtuale) se păstrează doar ca referință (furnizor + atribute), nu ca script executabil.
- **Media**: se descarcă originalul (cel mai mare candidat din `srcset` / lazy-load / fundal CSS / imagine reprezentativă),
  cu `sha256`, deduplicare după cheie și după conținut, variante 480/960/1600 px + WebP (GD). Colecții: `hero`, `gallery`,
  `plan`, `video`, `document`. O imagine lipsă **nu** se înlocuiește cu alta; apare în `media.csv`.
- **Prețuri**: textul original se păstrează în `raw_source_value`. Interpretarea trece prin `App\Support\LegacyPriceParser`;
  un format ambiguu (ex. `56.960 EUR`, `44,875 Euro*`) dă `amount_minor = NULL` + `ambiguity`. Toate prețurile importate
  sunt `approval_status = draft`, `is_public = false`. Lei și EUR nu se convertesc între ele.
- **Totul este draft**, cu o `Revision` de tip `original` (text, blocuri, URL sursă, sha256 al HTML-ului arhivat) —
  originalul rămâne recuperabil.
- **Traduceri**: `/en/…` se importă ca limba `en` a aceleiași entități doar dacă textul diferă de română; paginile `/en/`
  cu ≥ 90 % rânduri identice cu RO (netraduse de TranslatePress) devin excepții „de tradus în CMS”.
- **Ecranele de verificare / captcha / 403** nu se importă niciodată ca pagini; sursa devine excepție `challenge`.
- **Editări locale**: dacă entitatea a fost modificată în CMS după import (`local_hash` diferit), un reimport sau delta
  **nu** o suprascrie: se creează `Revision` `editorial_proposal` / `pending_review`. La fel pentru o entitate care exista
  deja (ex. din seed) și are conținut.

### Importul CRM v0.3.1

| Vechi | Nou | Observații |
|---|---|---|
| `users` | `users` | Parolele **nu** se reutilizează: parolă aleatoare + `must_reset_password = true`. Roluri: `super_admin→superadmin`, `admin→admin`, `sales→sales`, **`viewer→sales`, dezactivat (`is_active=false`)** — noul CRM nu are rol „doar citire”; un administrator decide rolul și reactivează contul. Un cont local cu același e-mail este legat, nu suprascris. |
| `leads` | `contacts` + `leads` | Contactul se deduplică după e-mail / telefon normalizat. Se păstrează referința, statusul (status necunoscut → `new`, raportat), `estimate_total` ca unități minore **fără recalculare**, moneda, UTM, `legacy_source = crm_v031`, `legacy_id`. |
| `notes`, `tasks`, `activities` | `lead_notes`, `tasks`, `activities` | Datele zero din MySQL devin `NULL`. |
| `offers` + `offer_meta` | `offers` (`meta.legacy`) | Versiunile aceluiași lead se leagă prin `parent_offer_id`. Ofertele trimise se blochează (`locked_at`) după scrierea pozițiilor. **`public_token` nu se copiază** — linkurile se reemit controlat din noul CRM. |
| `offer_items` + `offer_item_meta` | `offer_items` | `code`, `chapter`, `is_optional` din meta. |
| `offer_sections` | `offer_sections` | |
| `settings` | `settings` (`legacy.crm_v031.*`) | Secretele (`api_token`, parole SMTP etc.) **nu se importă**; sunt listate la „de rotit”. Tariful generic pe m² se importă doar ca setare marcată secretă și nu ajunge în HTML/JS/API/PDF. |
| `update_history` | `audit_logs` (`legacy.update_history`) | |
| `lead_documents` | `lead_documents` + fișiere pe discul privat | Fișierele lipsă din `--storage` sunt raportate, nu inventate. |

Datele vechi sunt în `Europe/Bucharest` și se convertesc în UTC. După import se apelează `App\Support\Reference::bump('lead', …)`,
astfel încât numerotarea continuă după cea mai mare referință importată. Idempotență: `legacy_id_maps` (`system=crm_v031`,
câte o mapare pe rând); reimportul aceluiași export nu creează nimic; un export mai nou actualizează doar rândurile
neatinse local, iar cele editate local apar la „conflicte”. Raportul de reconciliere
(`storage/app/import/reports/crm-reconcile.{json,md}`) compară numărul pe tabel și pe status, totalurile pe monedă și pe
versiune, fișierele și orfanii.

## 2. Ce provine din crawl-ul public și ce NU se poate obține așa

| Din crawl-ul public (făcut) | Necesită exportul proprietarului |
|---|---|
| HTML-ul randat al paginilor publice RO și EN, arhivat integral | Conținutul sursă din baza de date (Elementor JSON, revizii, ciorne, pagini private sau protejate) |
| Structura meniului și a subsolului, titluri, meta SEO vizibile, canonical, hreflang | Setările complete SEO (plugin), redirecturile configurate în server/plugin, `.htaccess` |
| Imaginile referite în pagini, la rezoluția maximă disponibilă public | Biblioteca media completă (`wp-content/uploads`), inclusiv fișierele nefolosite în pagini și originalele necomprimate |
| Textele EN afișate de TranslatePress | Tabelele de traduceri TranslatePress (inclusiv șiruri de interfață și traduceri nepublicate) |
| Existența și câmpurile formularelor (niciun formular trimis) | Mesajele primite prin formulare, abonații, exporturile din pluginurile de formulare |
| Lista publică a tipurilor de conținut din REST | Produse/comenzi/clienți WooCommerce, utilizatori WordPress |
| — | CRM-ul vechi: dump SQL real + directorul `storage/` (documente, PDF-uri de ofertă) |

Câteva pagini au răspuns sporadic cu ecranul de verificare al serverului (HTTP 403); ecranul nu a fost arhivat ca pagină, iar la o reîncercare ulterioară, rară, toate au fost preluate în original.
Redirectul `http → https` nu a putut fi verificat din acest mediu (doar HTTPS prin proxy).

## 3. Ce trebuie cerut proprietarului (pe canal privat, niciodată în repo)

1. **Export WordPress WXR** complet (Unelte → Export → „Tot conținutul”).
2. **Dump SQL** al bazei WordPress (toate tabelele, inclusiv `wp_postmeta`, `wp_trp_*`, `wp_options`, tabelele WooCommerce).
3. **Arhiva `wp-content/uploads/`** (integral, cu structura de directoare).
4. **Configurația builder-ului**: șabloane Elementor (antet/subsol/layouts), kit-ul global (culori, fonturi), setările temei.
5. **Traducerile**: exportul TranslatePress (șiruri + traduceri de conținut) și limbile active.
6. **SEO**: exportul pluginului SEO (titluri, descrieri, canonical, noindex), Search Console (pagini indexate, interogări), sitemap-urile.
7. **Redirecturi**: `.htaccess`, regulile din pluginuri și din cPanel.
8. **Formulare**: definițiile și exporturile de mesaje (cu acordul GDPR aferent), adresele de notificare.
9. **CRM v0.3.1**: dump SQL al bazei CRM și directorul `storage/` (documente, PDF-uri), plus versiunea exactă instalată.
10. **Confirmări editoriale**: lista de prețuri valabilă (valoare, monedă, TVA, ce include), stadiul livrării pe fiecare model,
    conturile reale de social media, deciziile pentru anomaliile din secțiunea 7.

După primirea lor: se rulează `podreg:import:crm --dump=… --storage=… --dry-run`, se verifică reconcilierea, apoi importul real;
pentru site se compară WXR/SQL cu arhiva crawl-ului (URL-uri lipsă, pagini private, media nefolosită) și se reface `reconcile`.

**De rotit după migrare** (valorile nu au fost și nu vor fi importate): tokenul API al CRM-ului vechi, parola SMTP, toate
tokenurile publice de ofertă, parolele utilizatorilor (resetare obligatorie la prima autentificare), cheile din `wp-config.php`.

## 4. Procedura de tranziție (§3.6)

1. **T-14 zile — repetiție**: restaurare într-un mediu de probă, `discover` + `run` + `crm --dry-run` pe exporturile reale;
   se rezolvă toate „NEREZOLVATE” și conflictele; echipa revizuiește ciornele și aprobă prețurile.
2. **T-2 zile — sincronizare**: `podreg:import:delta --discover` (site) și `podreg:import:crm` cu un dump proaspăt.
   Cheile de idempotență (`source_key`, `legacy_id_maps`) garantează că se adaugă doar ce e nou sau schimbat; editările
   locale rămân, diferențele apar ca propuneri editoriale / conflicte.
3. **Înghețare**: proprietarul oprește editările pe site-ul vechi și în CRM-ul vechi (interval anunțat).
4. **Ultimul delta**: aceleași două comenzi; `podreg:import:reconcile --strict` trebuie să dea 0 nerezolvate, iar
   reconcilierea CRM „OK” pe toate liniile. Lead-urile apărute între ultimul export și lansare intră prin acest pas
   (rânduri noi → create; nimic dublat).
5. **Lansare**: comutarea DNS/document root o face proprietarul; se verifică harta URL vechi → nou
   (`reports/url-map.csv`, `podreg:import:reconcile --verify-base=https://…`), redirecturile și canonicalele.
6. **Rollback**: înainte de fiecare import real se face backup la baza nouă și la `storage/`; site-ul și CRM-ul vechi rămân
   neatinse (importul doar citește) și pot fi repuse în funcțiune prin revenirea DNS/document root. Un import greșit se
   anulează prin restaurarea backupului; arhiva brută (`storage/app/import/raw/`) și reviziile `original` permit refacerea.
7. **După lansare**: rotirea secretelor din secțiunea 3, reemiterea linkurilor de ofertă active, dezactivarea accesului la
   CRM-ul vechi după perioada de păstrare.

## 5. Migrări adăugate de importator

- `2026_12_31_100001_create_import_tables.php` — `import_sources`, `import_runs`, `import_logs` (tabele noi; nicio coloană
  nouă pe tabelele comune).

## 6. Teste

`php artisan test --filter=Import` — teste cu fixture-uri HTML locale (`database/fixtures/import/site/`) și un dump SQL
anonim (`database/fixtures/import/crm_v031_sample.sql`); nu folosesc rețeaua (`Http::fake`).

## 7. Rezultatul rulării pe site-ul real

<!-- IMPORT-REPORT:START (generat de `php artisan podreg:import:report --update-docs`; nu edita manual) -->

### Rezultatul ultimei reconcilieri (2026-12-31T07:38 UTC)

- Domeniu canonic stabilit din răspunsuri reale: **https://podreg.ro**
- Surse-pagină descoperite: **133** (din care 44 în inventarul CSV și 89 descoperite suplimentar).
- Din inventarul CSV: 44 / 44 importate.
- Stare pe limbă: ro:imported = 60, ro:exception = 9, en:imported = 27, en:exception = 37.
- Entități create/actualizate (**59 publicate „ca pe site” cu --publish-as-is**, restul draft): 4 categorii, 33 modele de catalog, 23 pagini, 406 fișiere media (194.4 MB), 26 prețuri (26 cu ambiguitate, 0 publice, 0 aprobate), 0 redirecturi, 110 revizii „original”, 0 propuneri editoriale în așteptare.
- Media (surse): excepție = 1, neutilizat în pagini = 271, importat = 441.
- Pagini /en/: 27 importate ca traducere, 33 netraduse (identice cu RO), 0 blocate de ecran de verificare.
- **Surse nerezolvate (fără destinație și fără excepție): 0**
- **Limbi neactivate** (`site.published_locales`, decizia 20): adresele lor nu servesc pagini; răspund **302** către aceeași entitate în română (sau către prima pagină dacă echivalentul nu e publicat). Coloana „URL nou” arată destinația din limba sursei, valabilă din clipa activării limbii; adresele vechi mutate (ex. modele EN de la rădăcină) ajung acolo prin 301.

#### Excepții explicite (47)

| URL vechi | Tip | Motiv |
|---|---|---|
| `/author/vitim/` | rule | Arhivă de autor WordPress — fără echivalent; 410 sau redirect decis la lansare. |
| `/contact` | redirect | Redirect 301 → https://podreg.ro/contact/ (HTTP final 200) |
| `/contact-us/` | http_error | HTTP 404 pe site-ul vechi (link rupt / pagină inexistentă). |
| `/despre-noi` | redirect | Redirect 301 → https://podreg.ro/despre-noi/ (HTTP final 200) |
| `/get-a-quote/` | http_error | HTTP 404 pe site-ul vechi (link rupt / pagină inexistentă). |
| `/our-process/` | http_error | HTTP 404 pe site-ul vechi (link rupt / pagină inexistentă). |
| `/politica-de-confidentialitate` | redirect | Redirect 301 → https://podreg.ro/politica-de-confidentialitate/ (HTTP final 200) |
| `/shop/` | rule | Pagină funcțională WooCommerce/wishlist — înlocuită de fluxul nou (magazin/checkout), nu se migrează ca text. |
| `/termeni-si-conditii` | redirect | Redirect 301 → https://podreg.ro/termeni-si-conditii/ (HTTP final 200) |
| `/termeni-si-conditii/` | withheld | Importat, dar NEPUBLICAT (decizia 15): textul conține tariful generic pe m², interzis în HTML de mandatul §5. Răspunde 404 până la decizia proprietarului; conținutul literal este păstrat ca ciornă. |
| `/en/404-page/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabana-comandau/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-apuseni-zakopane/` | untranslated | Pagina /en/ are text 98% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-enchastrayes/` | untranslated | Pagina /en/ are text 99% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-ibanesti/` | untranslated | Pagina /en/ are text 97% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-les-thuiles/` | untranslated | Pagina /en/ are text 99% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-pont-de-fosse/` | untranslated | Pagina /en/ are text 99% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-posaga/` | untranslated | Pagina /en/ are text 98% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/cabana-valea-doftanei/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/cabane-case-lemn/poiana-marului/` | untranslated | Pagina /en/ are text 97% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/carport-sambata-de-sus/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/` | untranslated | Pagina /en/ are text 98% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/casute-de-lemn/cabana-disney/` | untranslated | Pagina /en/ are text 98% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/configurator-cabane-lemn/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/contact-us/` | http_error | HTTP 404 pe site-ul vechi (link rupt / pagină inexistentă). |
| `/en/despre-noi/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/get-a-quote/` | http_error | HTTP 404 pe site-ul vechi (link rupt / pagină inexistentă). |
| `/en/layouts/header-default-single/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/header-default/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/header-main-sticky/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/header-main-style-2/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/header-main-style-3/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/header-main-style-4/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/header-shop-single/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/layouts/panel-bar-1/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/our-clients/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/our-process/` | http_error | HTTP 404 pe site-ul vechi (link rupt / pagină inexistentă). |
| `/en/politica-de-confidentialitate/` | untranslated | Pagina /en/ are text 99% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/politica-de-cookie/` | untranslated | Pagina /en/ are text 98% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/privacy-policy/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/scara-gornesti/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/scara-si-riflaje-cluj/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/service-plus/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/shop/` | rule | Pagină funcțională WooCommerce/wishlist — înlocuită de fluxul nou (magazin/checkout), nu se migrează ca text. |
| `/en/termeni-si-conditii/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/tiny-house-23/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |
| `/en/tiny-house-caransebes/` | untranslated | Pagina /en/ are text 100% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS. |

#### Prețuri: semnal CSV față de pagina reală

| Pagină | Semnal CSV | În pagină | TVA | Asterisc | Verdict |
|---|---|---|---|---|---|
| `/` | — | 10.970 € | excluded | nu | preț în pagină, CSV fără semnal |
| `/cabana-comandau/` | 23.856 EUR | 23.856 euro | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/cabana-apuseni-zakopane/` | 38.375 EUR | 38.375 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/cabana-enchastrayes/` | 19.525 EUR | 19.525 EUR | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/cabana-ibanesti/` | — | 28.950 EUR | excluded | nu | preț în pagină, CSV fără semnal |
| `/cabane-case-lemn/cabana-les-thuiles/` | — | 87.281 EUR | excluded | nu | preț în pagină, CSV fără semnal |
| `/cabane-case-lemn/cabana-pont-de-fosse/` | — | 40.931 EUR | excluded | nu | preț în pagină, CSV fără semnal |
| `/cabane-case-lemn/cabana-posaga/` | 34.970 EUR | 34.970 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/cabana-saint-denis/` | 44,875 EUR | 44,875 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/cabana-valea-doftanei/` | 58.970 EUR | 58.970 Euro | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/casa-carcassonne/` | — | 41,293 Euro** | excluded | da | preț în pagină, CSV fără semnal |
| `/cabane-case-lemn/casa-din-lemn-saissac/` | 47,017 EUR | 47,017 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/cabane-case-lemn/poiana-marului/` | 56.960 EUR | 56.960 EUR | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/` | 14,245 EUR | 14,245 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/` | — | 14.970 Euro | excluded | nu | preț în pagină, CSV fără semnal |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/` | 10,058 EUR | 10,058 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/` | — | 13,158 Euro* | excluded | da | preț în pagină, CSV fără semnal |
| `/casute-de-lemn/cabana-disney/` | 11.970 EUR | 11.970 Euro | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/` | 4.100 EUR | 4.100 Euro | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/casute-de-lemn/observator-vanatoare-fancel/` | — | 3,199 €* | excluded | da | preț în pagină, CSV fără semnal |
| `/foisor-gradina-medias/` | 11,737 RON | 11,737 lei* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/foisor-gratar-poiana-marului/` | 5,339 EUR | 5,339 € | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/foisor-podreg-model-salard/` | 7,468 RON | 7,468 lei* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/foisor-podreg-solovastru/` | 7,789 RON | 7,789 lei* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/proces/` | — | 1000 RON | unknown | nu | preț în pagină, CSV fără semnal |
| `/terasa-budiu/` | 6,719 RON | 6,719 lei* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/tiny-house-23/` | 11.700 EUR | 11.700 Euro* | excluded | da | coincide cu CSV (ca text); valoarea rămâne de confirmat |
| `/tiny-house-caransebes/` | 10.970 EUR | 10.970 € | excluded | nu | coincide cu CSV (ca text); valoarea rămâne de confirmat |

Monede întâlnite pe paginile de model: EUR = 23 pagini, RON = 5 pagini. Nicio valoare nu a fost convertită sau aprobată automat.

#### Anomalii editoriale

`alt_missing` × 78, `h1_missing` × 74, `english_in_ro_ui` × 53, `price_ambiguous` × 27, `embed_external` × 24, `text_coverage_low` × 20, `h1_multiple` × 16, `price_asterisk_note` × 12, `price_not_in_csv` × 7, `meta_description_url` × 4, `price_in_lei` × 4, `footer_demo_social` × 4, `meta_description_duplicate` × 3, `price_asterisk_without_note` × 2, `meta_description_missing` × 2, `english_content_in_ro` × 2, `shortcode_leftover` × 2, `generic_rate_public` × 2, `poiana_sarata` × 2, `footer_link_no_trailing_slash` × 2, `footer_cookie_link_wrong` × 1, `label_mismatch` × 1

**Severitate mare:**

- `/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „10.970 €”. _(Separator ambiguu „.” în „10.970”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabana-comandau/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „23.856 euro”. _(Separator ambiguu „.” în „23.856”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-apuseni-zakopane/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „38.375 Euro*”. _(Separator ambiguu „.” în „38.375”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-enchastrayes/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „19.525 EUR”. _(Separator ambiguu „.” în „19.525”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-ibanesti/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „28.950 EUR”. _(Separator ambiguu „.” în „28.950”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-les-thuiles/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „87.281 EUR”. _(Separator ambiguu „.” în „87.281”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-pont-de-fosse/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „40.931 EUR”. _(Separator ambiguu „.” în „40.931”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-posaga/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „34.970 Euro*”. _(Separator ambiguu „.” în „34.970”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-posaga/` — **price_asterisk_without_note**: Preț cu asterisc, dar pagina nu conține nicio notă care începe cu „*”. _(34.970 Euro*)_
- `/cabane-case-lemn/cabana-saint-denis/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „44,875 Euro*”. _(Separator ambiguu „,” în „44,875”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/cabana-valea-doftanei/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „58.970 Euro”. _(Separator ambiguu „.” în „58.970”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/casa-carcassonne/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „41,293 Euro**”. _(Separator ambiguu „,” în „41,293”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/casa-din-lemn-saissac/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „47,017 Euro*”. _(Separator ambiguu „,” în „47,017”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/cabane-case-lemn/poiana-marului/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „56.960 EUR”. _(Separator ambiguu „.” în „56.960”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „14,245 Euro*”. _(Separator ambiguu „,” în „14,245”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „14.970 Euro”. _(Separator ambiguu „.” în „14.970”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „10,058 Euro*”. _(Separator ambiguu „,” în „10,058”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „13,158 Euro*”. _(Separator ambiguu „,” în „13,158”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/cabana-disney/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „11.970 Euro”. _(Separator ambiguu „.” în „11.970”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „4.100 Euro”. _(Separator ambiguu „.” în „4.100”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/casute-de-lemn/observator-vanatoare-fancel/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „3,199 €*”. _(Separator ambiguu „,” în „3,199”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/foisor-gradina-medias/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „11,737 lei*”. _(Separator ambiguu „,” în „11,737”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/foisor-gratar-poiana-marului/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „5,339 €”. _(Separator ambiguu „,” în „5,339”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/foisor-podreg-model-salard/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „7,468 lei*”. _(Separator ambiguu „,” în „7,468”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/foisor-podreg-solovastru/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „7,789 lei*”. _(Separator ambiguu „,” în „7,789”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/privacy-policy/` — **english_content_in_ro**: Conținutul paginii românești este predominant în engleză (probabil pagină demo a temei). _(1. Introduction ThemeRex (website url address: https://themerex.net) appreciates your business and trust. We are Cyprus based company, creating products to enha)_
- `/service-plus/` — **english_content_in_ro**: Conținutul paginii românești este predominant în engleză (probabil pagină demo a temei). _(Dear Customers, Our primary goal is developing a secure and customizable theme framework that meets the needs of the end user. Therefore, our customers are able)_
- `/terasa-budiu/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „6,719 lei*”. _(Separator ambiguu „,” în „6,719”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/termeni-si-conditii/` — **generic_rate_public**: Un tarif generic pe m² apare într-o pagină publică — conform mandatului nu trebuie expus; de eliminat înainte de publicarea ciornei. _(zări a prezentelor condiții, pentru anumite estimări website-ul poate utiliza un preț orientativ de [valoare omisă] EUR/m², fără TVA, cu manoperă inclusă în condițiile indicate de configurator)_
- `/tiny-house-23/` — **poiana_sarata**: 10 referințe la „Poiana Sărată” în pagina Tiny House 23 — de verificat dacă descriu același produs (NU se presupune). _(Cabana Poiana Sarata 23 mp ‖ Cabana Poiana Sărată — o căsuță cochetă, cu farmecul lemnului masiv ‖ Cabana Poiana Sărată aduce aceste momente într-o construcție artizanală de 23 m² suprafață construită, cu prop)_
- `/tiny-house-23/` — **price_ambiguous**: Preț cu format ambiguu sau neconfirmat: „11.700 Euro*”. _(Separator ambiguu „.” în „11.700”: poate fi separator de mii sau zecimal. Necesită confirmare manuală.)_
- `/tiny-house-23/` — **price_asterisk_without_note**: Preț cu asterisc, dar pagina nu conține nicio notă care începe cu „*”. _(11.700 Euro*)_
- `/ (subsol / meniu, pe toate paginile)` — **footer_demo_social**: Link social din subsol către contul demo al temei, nu către PODREG. _(facebook-1 → https://www.facebook.com/ThemeRexStudio)_
- `/ (subsol / meniu, pe toate paginile)` — **footer_demo_social**: Link social din subsol către contul demo al temei, nu către PODREG. _(twitter-x → https://x.com/ThemerexThemes)_
- `/ (subsol / meniu, pe toate paginile)` — **footer_demo_social**: Link social din subsol către contul demo al temei, nu către PODREG. _(dribble-new → https://dribbble.com/ThemeREX)_
- `/ (subsol / meniu, pe toate paginile)` — **footer_demo_social**: Link social din subsol către contul demo al temei, nu către PODREG. _(instagram → https://www.instagram.com/themerex_net/)_
- `/ (subsol / meniu, pe toate paginile)` — **footer_cookie_link_wrong**: Linkul „Politica de cookie” din subsol NU duce la politica de cookie, ci la https://podreg.ro/casute-de-lemn/ (aceeași destinație ca secțiunea de căsuțe). _(Pagina corectă există: /politica-de-cookie/ (de verificat în raportul de URL-uri).)_

#### Linkuri rupte sau către redirecturi (8)

- `/contact-us/` („Look Here”, content) — link rupt (HTTP 404); apare în 50 pagini (ex. `/`)
- `/get-a-quote/` („Let’s Talk”, header) — link rupt (HTTP 404); apare în 17 pagini (ex. `/cabana-comandau/`)
- `/our-process/` („Vezi Produsul”, content) — link rupt (HTTP 404); apare în 1 pagini (ex. `/casute-de-lemn/`)
- `/get-a-quote/` („Let’s Talk”, content) — link rupt (HTTP 404); apare în 2 pagini (ex. `/layouts/header-main-style-1/`)
- `/en/contact-us/` („Look Here”, content) — link rupt (HTTP 404); apare în 50 pagini (ex. `/en/`)
- `/en/get-a-quote/` („Let’s Talk”, header) — link rupt (HTTP 404); apare în 17 pagini (ex. `/en/cabana-comandau/`)
- `/en/our-process/` („View product”, content) — link rupt (HTTP 404); apare în 1 pagini (ex. `/en/casute-de-lemn/`)
- `/en/get-a-quote/` („Let’s Talk”, content) — link rupt (HTTP 404); apare în 2 pagini (ex. `/en/layouts/header-main-style-1/`)

#### Formulare găsite (22 apariții) — niciunul trimis

- Formular „contact” (GET) — se înlocuiește cu fluxul nou LeadIntake; nu a fost trimis. | câmpuri: sqm, name, phone, email, location, project_stage, message, gdpr — 4 pagini: `/`, `/configurator-cabane-lemn/`, `/en/`, `/en/configurator-cabane-lemn/`
- Formular „contact” (GET) — se înlocuiește cu fluxul nou LeadIntake; nu a fost trimis. | câmpuri: name, phone, email, location, message, gdpr — 18 pagini: `/`, `/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/`, `/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/`, `/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/`, `/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/`, `/casute-de-lemn/cabana-disney/`, `/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/`, `/casute-de-lemn/observator-vanatoare-fancel/` …

Gazde externe legate din pagini: www.facebook.com (2), x.com (1), dribbble.com (1), www.instagram.com (1), wa.me (1), www.anpc.ro (1), ec.europa.eu (1), www.vitim.ro (1), www.campinglachaup.fr (1), lescabanesdanslesbois.fr (1), www.lescabanesdanslesbois.fr (1), www.leboisderosoy.com (2), themerex.net (5), www.hetzner.com (1), ticksy.com (1), www.zoho.com (1), tools.google.com (1), twitter.com (1), www.youtube.com (1), www.cloudflare.com (1), envato.com (1), www.eugdpr.org (1).

#### URL vechi → entitate → URL nou

| URL vechi | HTTP | Rezolvare | Entitate | URL nou | Traduceri |
|---|---|---|---|---|---|
| `/` | 200 | importat | Page#1 (home) | `/` | ro(publicat) en(publicat) |
| `/404-page/` | 200 | importat | Page#6 (404-page) | `/404-page/` | ro(publicat) |
| `/author/vitim/` |  | excepție |  | — |  |
| `/cabana-comandau/` | 200 | importat | CatalogItem#6 (cabana-comandau) | `/cabana-comandau/` | ro(publicat) |
| `/cabane-case-lemn/` | 200 | importat | Category#1 (cabane-case) | `/cabane-case-lemn/` | ro(publicat) en(publicat) |
| `/cabane-case-lemn/cabana-apuseni-zakopane/` | 200 | importat | CatalogItem#26 (cabana-apuseni-zakopane) | `/cabane-case-lemn/cabana-apuseni-zakopane/` | ro(publicat) |
| `/cabane-case-lemn/cabana-enchastrayes/` | 200 | importat | CatalogItem#21 (cabana-enchastrayes) | `/cabane-case-lemn/cabana-enchastrayes/` | ro(publicat) |
| `/cabane-case-lemn/cabana-ibanesti/` | 200 | importat | CatalogItem#17 (cabana-ibanesti) | `/cabane-case-lemn/cabana-ibanesti/` | ro(publicat) |
| `/cabane-case-lemn/cabana-les-thuiles/` | 200 | importat | CatalogItem#19 (cabana-les-thuiles) | `/cabane-case-lemn/cabana-les-thuiles/` | ro(publicat) |
| `/cabane-case-lemn/cabana-pont-de-fosse/` | 200 | importat | CatalogItem#22 (cabana-pont-de-fosse) | `/cabane-case-lemn/cabana-pont-de-fosse/` | ro(publicat) |
| `/cabane-case-lemn/cabana-posaga/` | 200 | importat | CatalogItem#16 (cabana-posaga) | `/cabane-case-lemn/cabana-posaga/` | ro(publicat) |
| `/cabane-case-lemn/cabana-saint-denis/` | 200 | importat | CatalogItem#20 (cabana-saint-denis) | `/cabane-case-lemn/cabana-saint-denis/` | ro(publicat) en(publicat) |
| `/cabane-case-lemn/cabana-valea-doftanei/` | 200 | importat | CatalogItem#24 (cabana-valea-doftanei) | `/cabane-case-lemn/cabana-valea-doftanei/` | ro(publicat) |
| `/cabane-case-lemn/casa-carcassonne/` | 200 | importat | CatalogItem#18 (casa-carcassonne) | `/cabane-case-lemn/casa-carcassonne/` | ro(publicat) en(publicat) |
| `/cabane-case-lemn/casa-din-lemn-saissac/` | 200 | importat | CatalogItem#25 (casa-din-lemn-saissac) | `/cabane-case-lemn/casa-din-lemn-saissac/` | ro(publicat) en(publicat) |
| `/cabane-case-lemn/poiana-marului/` | 200 | importat | CatalogItem#2 (poiana-marului) | `/cabane-case-lemn/poiana-marului/` | ro(publicat) |
| `/carport-sambata-de-sus/` | 200 | importat | CatalogItem#11 (carport-sambata-de-sus) | `/carport-sambata-de-sus/` | ro(publicat) |
| `/casute-de-lemn/` | 200 | importat | Category#2 (casute) | `/casute-de-lemn/` | ro(publicat) en(publicat) |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/` | 200 | importat | CatalogItem#31 (cabana-din-lemn-masiv-model-cahute) | `/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/` | ro(publicat) en(publicat) |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/` | 200 | importat | CatalogItem#32 (cabana-din-lemn-masiv-model-cassine) | `/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/` | ro(publicat) |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/` | 200 | importat | CatalogItem#30 (cabana-din-lemn-masiv-model-fuste) | `/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/` | ro(publicat) en(publicat) |
| `/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/` | 200 | importat | CatalogItem#33 (cabana-din-lemn-masiv-model-la-chaup) | `/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/` | ro(publicat) en(publicat) |
| `/casute-de-lemn/cabana-disney/` | 200 | importat | CatalogItem#14 (cabana-disney) | `/casute-de-lemn/cabana-disney/` | ro(publicat) |
| `/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/` | 200 | importat | CatalogItem#3 (casuta-de-gradina-din-lemn-profilat) | `/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/` | ro(publicat) en(publicat) |
| `/casute-de-lemn/observator-vanatoare-fancel/` | 200 | importat | CatalogItem#28 (observator-vanatoare-fancel) | `/casute-de-lemn/observator-vanatoare-fancel/` | ro(publicat) en(publicat) |
| `/configurator-cabane-lemn/` | 200 | importat | Page#4 (configurator-cabane-lemn) | `/configurator-cabane-lemn/` | ro(publicat) |
| `/contact` | 301 | excepție |  | — |  |
| `/contact-us/` | 404 | excepție |  | — |  |
| `/contact/` | 200 | importat | Page#3 (contact) | `/contact/` | ro(publicat) en(publicat) |
| `/despre-noi` | 301 | excepție |  | — |  |
| `/despre-noi/` | 200 | importat | Page#7 (despre-noi) | `/despre-noi/` | ro(publicat) |
| `/foisor-gradina-medias/` | 200 | importat | CatalogItem#10 (foisor-gradina-medias) | `/foisor-gradina-medias/` | ro(publicat) en(publicat) |
| `/foisor-gratar-poiana-marului/` | 200 | importat | CatalogItem#15 (foisor-gratar-poiana-marului) | `/foisor-gratar-poiana-marului/` | ro(publicat) en(publicat) |
| `/foisor-podreg-model-salard/` | 200 | importat | CatalogItem#13 (foisor-podreg-model-salard) | `/foisor-podreg-model-salard/` | ro(publicat) en(publicat) |
| `/foisor-podreg-solovastru/` | 200 | importat | CatalogItem#12 (foisor-podreg-solovastru) | `/foisor-podreg-solovastru/` | ro(publicat) en(publicat) |
| `/get-a-quote/` | 404 | excepție |  | — |  |
| `/layouts/footer-main-style-1/` | 200 | importat | Page#17 (layouts--footer-main-style-1) | `/layouts/footer-main-style-1/` | ro(publicat) en(publicat) |
| `/layouts/header-default-single/` | 200 | importat | Page#23 (layouts--header-default-single) | `/layouts/header-default-single/` | ro(publicat) |
| `/layouts/header-default/` | 200 | importat | Page#14 (layouts--header-default) | `/layouts/header-default/` | ro(publicat) |
| `/layouts/header-main-sticky/` | 200 | importat | Page#16 (layouts--header-main-sticky) | `/layouts/header-main-sticky/` | ro(publicat) |
| `/layouts/header-main-style-1/` | 200 | importat | Page#18 (layouts--header-main-style-1) | `/layouts/header-main-style-1/` | ro(publicat) en(publicat) |
| `/layouts/header-main-style-2/` | 200 | importat | Page#19 (layouts--header-main-style-2) | `/layouts/header-main-style-2/` | ro(publicat) |
| `/layouts/header-main-style-3/` | 200 | importat | Page#20 (layouts--header-main-style-3) | `/layouts/header-main-style-3/` | ro(publicat) |
| `/layouts/header-main-style-4/` | 200 | importat | Page#21 (layouts--header-main-style-4) | `/layouts/header-main-style-4/` | ro(publicat) |
| `/layouts/header-shop-single/` | 200 | importat | Page#15 (layouts--header-shop-single) | `/layouts/header-shop-single/` | ro(publicat) |
| `/layouts/panel-bar-1/` | 200 | importat | Page#13 (layouts--panel-bar-1) | `/layouts/panel-bar-1/` | ro(publicat) |
| `/our-clients/` | 200 | importat | Page#8 (our-clients) | `/our-clients/` | ro(publicat) |
| `/our-process/` | 404 | excepție |  | — |  |
| `/politica-de-confidentialitate` | 301 | excepție |  | — |  |
| `/politica-de-confidentialitate/` | 200 | importat | Page#22 (politica-de-confidentialitate) | `/politica-de-confidentialitate/` | ro(publicat) |
| `/politica-de-cookie/` | 200 | importat | Page#11 (politica-de-cookie) | `/politica-de-cookie/` | ro(publicat) |
| `/privacy-policy/` | 200 | importat | Page#10 (privacy-policy) | `/privacy-policy/` | ro(publicat) |
| `/proces/` | 200 | importat | Page#2 (proces) | `/proces/` | ro(publicat) en(publicat) |
| `/scara-gornesti/` | 200 | importat | CatalogItem#5 (scara-gornesti) | `/scara-gornesti/` | ro(publicat) |
| `/scara-si-riflaje-cluj/` | 200 | importat | CatalogItem#9 (scara-si-riflaje-cluj) | `/scara-si-riflaje-cluj/` | ro(publicat) |
| `/scari-interioare-de-lemn-model-rastolita/` | 200 | importat | CatalogItem#27 (scari-interioare-de-lemn-model-rastolita) | `/scari-interioare-de-lemn-model-rastolita/` | ro(publicat) en(publicat) |
| `/scari-interioare-de-lemn-model-reghin-barnutiu/` | 200 | importat | CatalogItem#29 (scari-interioare-de-lemn-model-reghin-barnutiu) | `/scari-interioare-de-lemn-model-reghin-barnutiu/` | ro(publicat) en(publicat) |
| `/scari-interioare-de-lemn-model-reghin/` | 200 | importat | CatalogItem#23 (scari-interioare-de-lemn-model-reghin) | `/scari-interioare-de-lemn-model-reghin/` | ro(publicat) en(publicat) |
| `/scari-interioare-lemn/` | 200 | importat | Category#3 (scari) | `/scari-interioare-lemn/` | ro(publicat) en(publicat) |
| `/service-plus/` | 200 | importat | Page#9 (service-plus) | `/service-plus/` | ro(publicat) |
| `/servicii/` | 200 | importat | Page#5 (servicii) | `/servicii/` | ro(publicat) en(publicat) |
| `/shop/` |  | excepție |  | — |  |
| `/terasa-budiu/` | 200 | importat | CatalogItem#4 (terasa-budiu) | `/terasa-budiu/` | ro(publicat) en(publicat) |
| `/terasa-zefirului/` | 200 | importat | CatalogItem#7 (terasa-zefirului) | `/terasa-zefirului/` | ro(publicat) en(publicat) |
| `/terase-foisoare/` | 200 | importat | Category#4 (terase-foisoare) | `/terase-foisoare/` | ro(publicat) en(publicat) |
| `/termeni-si-conditii` | 301 | excepție |  | — |  |
| `/termeni-si-conditii/` | 200 | importat, nepublicat (excepție) | Page#12 (termeni-si-conditii) | `/termeni-si-conditii/` | ro(draft) |
| `/tiny-house-23/` | 200 | importat | CatalogItem#1 (tiny-house-23) | `/tiny-house-23/` | ro(publicat) |
| `/tiny-house-caransebes/` | 200 | importat | CatalogItem#8 (tiny-house-caransebes) | `/tiny-house-caransebes/` | ro(publicat) |
| `/en/` | 200 | importat | Page#1 (home) | `/en/` | ro(publicat) en(publicat) |
| `/en/404-page/` | 200 | excepție | Page#6 (404-page) | — | ro(publicat) |
| `/en/cabana-comandau/` | 200 | excepție | CatalogItem#6 (cabana-comandau) | — | ro(publicat) |
| `/en/cabane-case-lemn/` | 200 | importat | Category#1 (cabane-case) | `/en/cabane-case-lemn/` | ro(publicat) en(publicat) |
| `/en/cabane-case-lemn/cabana-apuseni-zakopane/` | 200 | excepție | CatalogItem#26 (cabana-apuseni-zakopane) | — | ro(publicat) |
| `/en/cabane-case-lemn/cabana-enchastrayes/` | 200 | excepție | CatalogItem#21 (cabana-enchastrayes) | — | ro(publicat) |
| `/en/cabane-case-lemn/cabana-ibanesti/` | 200 | excepție | CatalogItem#17 (cabana-ibanesti) | — | ro(publicat) |
| `/en/cabane-case-lemn/cabana-les-thuiles/` | 200 | excepție | CatalogItem#19 (cabana-les-thuiles) | — | ro(publicat) |
| `/en/cabane-case-lemn/cabana-pont-de-fosse/` | 200 | excepție | CatalogItem#22 (cabana-pont-de-fosse) | — | ro(publicat) |
| `/en/cabane-case-lemn/cabana-posaga/` | 200 | excepție | CatalogItem#16 (cabana-posaga) | — | ro(publicat) |
| `/en/cabane-case-lemn/cabana-saint-denis/` | 200 | importat | CatalogItem#20 (cabana-saint-denis) | `/en/cabane-case-lemn/cabana-saint-denis/` | ro(publicat) en(publicat) |
| `/en/cabane-case-lemn/cabana-valea-doftanei/` | 200 | excepție | CatalogItem#24 (cabana-valea-doftanei) | — | ro(publicat) |
| `/en/cabane-case-lemn/casa-carcassonne/` | 200 | importat | CatalogItem#18 (casa-carcassonne) | `/en/cabane-case-lemn/casa-carcassonne/` | ro(publicat) en(publicat) |
| `/en/cabane-case-lemn/casa-din-lemn-saissac/` | 200 | importat | CatalogItem#25 (casa-din-lemn-saissac) | `/en/cabane-case-lemn/casa-din-lemn-saissac/` | ro(publicat) en(publicat) |
| `/en/cabane-case-lemn/poiana-marului/` | 200 | excepție | CatalogItem#2 (poiana-marului) | — | ro(publicat) |
| `/en/carport-sambata-de-sus/` | 200 | excepție | CatalogItem#11 (carport-sambata-de-sus) | — | ro(publicat) |
| `/en/casute-de-lemn/` | 200 | importat | Category#2 (casute) | `/en/casute-de-lemn/` | ro(publicat) en(publicat) |
| `/en/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/` | 200 | importat | CatalogItem#31 (cabana-din-lemn-masiv-model-cahute) | `/en/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/` | ro(publicat) en(publicat) |
| `/en/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/` | 200 | excepție | CatalogItem#32 (cabana-din-lemn-masiv-model-cassine) | — | ro(publicat) |
| `/en/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/` | 200 | importat | CatalogItem#30 (cabana-din-lemn-masiv-model-fuste) | `/en/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/` | ro(publicat) en(publicat) |
| `/en/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/` | 200 | importat | CatalogItem#33 (cabana-din-lemn-masiv-model-la-chaup) | `/en/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/` | ro(publicat) en(publicat) |
| `/en/casute-de-lemn/cabana-disney/` | 200 | excepție | CatalogItem#14 (cabana-disney) | — | ro(publicat) |
| `/en/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/` | 200 | importat | CatalogItem#3 (casuta-de-gradina-din-lemn-profilat) | `/en/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/` | ro(publicat) en(publicat) |
| `/en/casute-de-lemn/observator-vanatoare-fancel/` | 200 | importat | CatalogItem#28 (observator-vanatoare-fancel) | `/en/casute-de-lemn/observator-vanatoare-fancel/` | ro(publicat) en(publicat) |
| `/en/configurator-cabane-lemn/` | 200 | excepție | Page#4 (configurator-cabane-lemn) | — | ro(publicat) |
| `/en/contact-us/` | 404 | excepție |  | — |  |
| `/en/contact/` | 200 | importat | Page#3 (contact) | `/en/contact/` | ro(publicat) en(publicat) |
| `/en/despre-noi/` | 200 | excepție | Page#7 (despre-noi) | — | ro(publicat) |
| `/en/foisor-gradina-medias/` | 200 | importat | CatalogItem#10 (foisor-gradina-medias) | `/en/terase-foisoare/foisor-gradina-medias/` | ro(publicat) en(publicat) |
| `/en/foisor-gratar-poiana-marului/` | 200 | importat | CatalogItem#15 (foisor-gratar-poiana-marului) | `/en/terase-foisoare/foisor-gratar-poiana-marului/` | ro(publicat) en(publicat) |
| `/en/foisor-podreg-model-salard/` | 200 | importat | CatalogItem#13 (foisor-podreg-model-salard) | `/en/terase-foisoare/foisor-podreg-model-salard/` | ro(publicat) en(publicat) |
| `/en/foisor-podreg-solovastru/` | 200 | importat | CatalogItem#12 (foisor-podreg-solovastru) | `/en/terase-foisoare/foisor-podreg-solovastru/` | ro(publicat) en(publicat) |
| `/en/get-a-quote/` | 404 | excepție |  | — |  |
| `/en/layouts/footer-main-style-1/` | 200 | importat | Page#17 (layouts--footer-main-style-1) | `/en/footer-main-style-1/` | ro(publicat) en(publicat) |
| `/en/layouts/header-default-single/` | 200 | excepție | Page#23 (layouts--header-default-single) | — | ro(publicat) |
| `/en/layouts/header-default/` | 200 | excepție | Page#14 (layouts--header-default) | — | ro(publicat) |
| `/en/layouts/header-main-sticky/` | 200 | excepție | Page#16 (layouts--header-main-sticky) | — | ro(publicat) |
| `/en/layouts/header-main-style-1/` | 200 | importat | Page#18 (layouts--header-main-style-1) | `/en/header-main-style-1/` | ro(publicat) en(publicat) |
| `/en/layouts/header-main-style-2/` | 200 | excepție | Page#19 (layouts--header-main-style-2) | — | ro(publicat) |
| `/en/layouts/header-main-style-3/` | 200 | excepție | Page#20 (layouts--header-main-style-3) | — | ro(publicat) |
| `/en/layouts/header-main-style-4/` | 200 | excepție | Page#21 (layouts--header-main-style-4) | — | ro(publicat) |
| `/en/layouts/header-shop-single/` | 200 | excepție | Page#15 (layouts--header-shop-single) | — | ro(publicat) |
| `/en/layouts/panel-bar-1/` | 200 | excepție | Page#13 (layouts--panel-bar-1) | — | ro(publicat) |
| `/en/our-clients/` | 200 | excepție | Page#8 (our-clients) | — | ro(publicat) |
| `/en/our-process/` | 404 | excepție |  | — |  |
| `/en/politica-de-confidentialitate/` | 200 | excepție | Page#22 (politica-de-confidentialitate) | — | ro(publicat) |
| `/en/politica-de-cookie/` | 200 | excepție | Page#11 (politica-de-cookie) | — | ro(publicat) |
| `/en/privacy-policy/` | 200 | excepție | Page#10 (privacy-policy) | — | ro(publicat) |
| `/en/proces/` | 200 | importat | Page#2 (proces) | `/en/proces/` | ro(publicat) en(publicat) |
| `/en/scara-gornesti/` | 200 | excepție | CatalogItem#5 (scara-gornesti) | — | ro(publicat) |
| `/en/scara-si-riflaje-cluj/` | 200 | excepție | CatalogItem#9 (scara-si-riflaje-cluj) | — | ro(publicat) |
| `/en/scari-interioare-de-lemn-model-rastolita/` | 200 | importat | CatalogItem#27 (scari-interioare-de-lemn-model-rastolita) | `/en/scari-interioare-lemn/scari-interioare-de-lemn-model-rastolita/` | ro(publicat) en(publicat) |
| `/en/scari-interioare-de-lemn-model-reghin-barnutiu/` | 200 | importat | CatalogItem#29 (scari-interioare-de-lemn-model-reghin-barnutiu) | `/en/scari-interioare-lemn/scari-interioare-de-lemn-model-reghin-barnutiu/` | ro(publicat) en(publicat) |
| `/en/scari-interioare-de-lemn-model-reghin/` | 200 | importat | CatalogItem#23 (scari-interioare-de-lemn-model-reghin) | `/en/scari-interioare-lemn/scari-interioare-de-lemn-model-reghin/` | ro(publicat) en(publicat) |
| `/en/scari-interioare-lemn/` | 200 | importat | Category#3 (scari) | `/en/scari-interioare-lemn/` | ro(publicat) en(publicat) |
| `/en/service-plus/` | 200 | excepție | Page#9 (service-plus) | — | ro(publicat) |
| `/en/servicii/` | 200 | importat | Page#5 (servicii) | `/en/servicii/` | ro(publicat) en(publicat) |
| `/en/shop/` |  | excepție |  | — |  |
| `/en/terasa-budiu/` | 200 | importat | CatalogItem#4 (terasa-budiu) | `/en/terase-foisoare/terasa-budiu/` | ro(publicat) en(publicat) |
| `/en/terasa-zefirului/` | 200 | importat | CatalogItem#7 (terasa-zefirului) | `/en/terase-foisoare/terasa-zefirului/` | ro(publicat) en(publicat) |
| `/en/terase-foisoare/` | 200 | importat | Category#4 (terase-foisoare) | `/en/terase-foisoare/` | ro(publicat) en(publicat) |
| `/en/termeni-si-conditii/` | 200 | excepție | Page#12 (termeni-si-conditii) | — | ro(draft) |
| `/en/tiny-house-23/` | 200 | excepție | CatalogItem#1 (tiny-house-23) | — | ro(publicat) |
| `/en/tiny-house-caransebes/` | 200 | excepție | CatalogItem#8 (tiny-house-caransebes) | — | ro(publicat) |

<!-- IMPORT-REPORT:END -->
