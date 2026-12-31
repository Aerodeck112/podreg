# Actualizări și rollback

## 1. Pe scurt (pentru administrator)

1. Primești de la dezvoltator `podreg-X.Y.Z-update.zip` și valoarea SHA-256 a arhivei. Compară valoarea
   (Windows: `certutil -hashfile podreg-X.Y.Z-update.zip SHA256`).
2. Admin → Sistem → **Actualizări** → „Încarcă pachet ZIP” (cere parola din nou; contul trebuie să aibă 2FA activ).
   - Pachet până la 12 MB: îl încarci direct din pagină.
   - Pachet mai mare (când include biblioteci): îl urci cu cPanel → File Manager în `podreg-app/storage/app/updates/inbox/`
     și îl alegi din listă.
   - Poți bifa „Doar verifică pachetul” pentru a-l valida fără a aplica nimic.
3. Aplicația verifică pachetul, intră câteva minute în mentenanță, face backup, aplică, verifică și revine. La orice eșec se
   întoarce singură la versiunea anterioară și îți spune ce s-a întâmplat.
4. **Nu dezarhiva niciodată manual un pachet de actualizare** și nu închide pagina în timpul actualizării.

Dacă ceva rămâne blocat: `docs/RECUPERARE.md`.

## 2. Ce verifică aplicația înainte de a modifica orice

| Verificare | Respins cu |
|---|---|
| arhivă ZIP validă, sub limitele de mărime (120 MB arhivă / 400 MB dezarhivat) | `zip_invalid`, `too_large`, `unpacked_too_large`, `too_many_files` |
| `manifest.json` + `manifest.json.sig` prezente; semnătură **Ed25519** validă cu cheia publică de pe server | `manifest_missing`, `signature_missing`, `signature_invalid`, `trust_key_missing` |
| produsul este `podreg`, tipul este `update`, versiunea e mai nouă, versiunea curentă e în `compatible_from`, PHP suficient | `product_mismatch`, `version_incompatible`, `php_incompatible` |
| lista din arhivă = lista din manifest (niciun fișier în plus, în minus sau duplicat) | `unexpected_file`, `missing_file`, `duplicate_entry` |
| fiecare cale e sigură: fără `..`, căi absolute, backslash, caractere de control, symlinkuri | `path_unsafe`, `symlink` |
| nicio cale protejată: `.env*`, `storage/`, `bootstrap/cache/`, `resources/keys/`, `public/storage/`, `podreg-path.php` | `protected_path` (sau `unexpected_file`, dacă nu e nici în manifest) |
| doar tipuri de fișiere permise (fără executabile, scripturi shell, arhive) | `type_not_allowed` |
| SHA-256 și mărimea fiecărui fișier = manifest | `hash_mismatch`, `size_mismatch` |
| dacă pachetul nu conține `vendor/`, `composer.lock` al lui = cel instalat | `vendor_lock_mismatch` |

Un pachet respins nu lasă nimic în urmă (directorul de staging este șters) și este consemnat în jurnalul de audit, cu motivul.

## 3. Pașii unei actualizări

1. **Lock** (`storage/app/updates/update.lock`): nu pot rula două actualizări simultan.
2. **Verificare** completă (secțiunea 2) și dezarhivare în `storage/app/updates/staging/` (în afara aplicației active).
3. **Preflight**: spațiu pe disc, drepturi de scriere pe fiecare fișier ce va fi înlocuit.
4. **Mentenanță** activă (vizitatorii văd pagina de mentenanță; cererile nu se pierd pe jumătate).
5. **Backup verificat** în `storage/app/updates/last-good/`: `code.zip` (fișierele ce urmează a fi înlocuite), `db.jsonl.gz`
   (toată baza, cu sumă de control pe tabel, recitit integral după scriere), `added-files.txt`, `info.json`, `CITESTE-MA.txt`.
   Dacă backupul nu poate fi făcut sau verificat, actualizarea se oprește aici, fără modificări.
6. **Comutare**: fiecare fișier este copiat lângă destinație și redenumit (înlocuire atomică pe fișier).
7. **Finalizare** cu codul nou, într-un proces separat: golirea cache-urilor, `migrate --force`, verificări de sănătate
   (versiune, bază de date, migrări, drepturi, cheia de încredere). Pe găzduiri unde PHP nu poate porni procese (`proc_open`
   dezactivat) se folosește automat o cerere HTTP internă cu token de unică folosință, iar în lipsa ei rularea în același proces.
8. **Ieșire din mentenanță** și consemnare în `update_runs` + jurnalul de audit. Pagina Actualizări arată fiecare pas.

## 4. Rollback

La orice eșec după pasul 5:

1. fișierele versiunii anterioare se restaurează din `last-good/code.zip`; fișierele noi aduse de pachet se șterg;
2. baza de date:
   - dacă eșecul a apărut **înainte** de migrări → nu este atinsă;
   - dacă a apărut **în timpul sau după** migrări → se restaurează din `db.jsonl.gz`, **cu o singură excepție**: dacă între
     backup și eșec au apărut încasări, comenzi, contracte sau cereri noi (tabelele `payments`, `payment_proofs`, `orders`,
     `order_installments`, `contracts`, `study_fee_credits`, `leads`), baza **se păstrează** așa cum este și se afișează un
     avertisment — nu se șterg date comerciale pentru a anula o schimbare de schemă. Migrările PODREG trebuie de aceea să fie
     aditive (coloane/tabele noi), astfel încât codul vechi să funcționeze cu schema nouă;
3. verificările de sănătate rulează pe versiunea restaurată; mentenanța se oprește;
4. rularea apare ca `rolled_back`. Dacă însăși restaurarea eșuează: `rollback_failed`, mentenanța rămâne activă și se
   urmează `docs/RECUPERARE.md` (copia bună este în `last-good/`).

Rollbackul manual al unei actualizări **reușite** (după ce site-ul a funcționat pe versiunea nouă) nu are buton: se instalează
un pachet nou care corectează problema sau se urmează `docs/RECUPERARE.md` secțiunea B.

## 5. Construirea pachetelor (dezvoltator, niciodată pe server)

```
php scripts/generate-signing-key.php            # o singură dată; cheia privată rămâne în build-keys/ (în afara Git)
npm ci
SOURCE_DATE_EPOCH=$(git log -1 --format=%ct) php scripts/build-package.php \
    --version=0.2.0 --compatible-from=0.1.0 --base-manifest=dist/podreg-0.1.0-full.manifest.json
```

Rezultă în `dist/`: `podreg-X.Y.Z-full.zip`, `podreg-X.Y.Z-update.zip`, manifestele lor și `SHA256SUMS`.

- **Complet**: aplicația + `vendor/` de producție instalat din `composer.lock` (`--no-dev`) + asseturi Vite și Filament compilate
  + `lang/` + ghidurile din `docs/`. După construire, pachetul este dezarhivat într-un director de probă și se verifică
  efectiv că aplicația pornește și că migrările rulează pe o bază goală numai din conținutul lui.
- **Actualizare**: aceleași fișiere, fără scheletul `storage/` și fără cheia de încredere; `vendor/` este inclus numai dacă
  `composer.lock` diferă de cel din `--base-manifest` (sau cu `--with-vendor`).
- **Nu intră** în pachete: `.env`, date, `_kit/` și arhivele istorice, teste, `node_modules`, surse front-end necompilate,
  capturi de ecran, chei private, dump-uri, jurnale, pachetele de dezvoltare din Composer.
- **Reproductibil**: listă sortată, timp fix (`SOURCE_DATE_EPOCH`), permisiuni și compresie fixe. Două rulări pe aceleași
  surse dau arhive identice bit cu bit (verificat la fiecare rulare a `scripts/test-update.sh`).
- Cheia publică din `resources/keys/update-signing.pub` trebuie să corespundă cheii private; scriptul refuză altfel.
  Amprenta SHA-256 a cheii publice curente: `3d7aa490525229c6431cf3d267cf3464e52a9230ef5c67b23eab3056b7996ad7`.

## 6. Demonstrația rulată efectiv

Script: `scripts/test-update.sh [sqlite|mysql]` (plus `scripts/test-htaccess.sh` pentru Apache). Totul a rulat pe mașina de
dezvoltare, pe pachete construite real din repository, cu instalarea făcută prin HTTP prin `public/install.php`.

**Mediu:** Linux, PHP 8.3.6 (CLI și server încorporat pe 127.0.0.1:8015), SQLite 3; MariaDB 10.11.14 locală; Apache 2.4.58 cu
`mod_php`, `mod_rewrite`, `AllowOverride All`. Data ultimei rulări: 31 decembrie 2026.

| Rulare | Rezultat |
|---|---|
| `scripts/test-update.sh sqlite` | **73 verificări trecute, 0 eșuate** |
| `scripts/test-update.sh mysql` (MariaDB 10.11) | **73 verificări trecute, 0 eșuate** |
| `scripts/test-htaccess.sh` (Apache, 3 așezări) | **84 verificări trecute, 0 eșuate** |
| `php artisan test --filter=Ops` | vezi `docs/STATUS.md` / raportul modulului |

Ce au acoperit (identic pe SQLite și MariaDB):

1. **Builduri.** A = 0.1.0 complet, construit de două ori de la zero (inclusiv `composer install --no-dev` și `vite build`) →
   același SHA-256. B = 0.2.0 complet + actualizare, cu o migrare nouă (`ops_demo_markers`) și un fișier public nou.
   O a treia variantă de actualizare are migrarea stricată intenționat. Pachet complet: ~17.000 de fișiere, ~32 MB;
   actualizare fără `vendor/`: ~650 de fișiere, ~6,7 MB. Verificat: fără `.env`, `_kit/`, teste, `node_modules`, chei private,
   pachete de dezvoltare; cu `vendor/autoload.php`, asseturi Vite/Filament, `lang/`, ghiduri, manifest semnat.
2. **Instalare curată din pachetul complet**, prin wizard: 503 înainte de instalare; fără secret → 403 fără formular;
   secret greșit → 403; fără token CSRF → 419; configurare → `.env` cu `APP_KEY` generat, `APP_DEBUG=false`, permisiuni 600;
   migrări; parolă slabă refuzată (422); administrator creat cu parola aleasă (un singur utilizator, superadmin, fără parolă
   implicită); linia de cron afișată; „cron-ul nu a rulat încă” → după un `schedule:run` „cron-ul a rulat”; finalizare →
   `installed.lock` scris și secret șters; `install.php` → 404 chiar dacă secretul este recreat; panoul și prima pagină → 200;
   `.env`, `vendor/`, jurnale, lock, manifest, baza SQLite → neservite.
3. **Pachete respinse** (versiunea, fișierele și `.env` rămân neschimbate, staging gol):

   | Pachet | Motiv |
   |---|---|
   | un octet modificat în arhivă (la mijlocul fișierului ZIP) | `size_mismatch` |
   | un octet modificat într-un fișier | `hash_mismatch` |
   | fără `manifest.json.sig` | `signature_missing` |
   | fișier neprevăzut `public/shell.php` | `unexpected_file` |
   | intrare `../../evil.php` | `path_unsafe` |
   | intrare `.env` | `unexpected_file` |
   | pachet complet dat ca actualizare | `version_incompatible` („pachet de instalare completă, nu de actualizare”) |
   | aceeași actualizare a doua oară | `version_incompatible` |

4. **Eșecuri → rollback automat** (cod de ieșire 3, stare `rolled_back`, site-ul răspunde 200 imediat după):
   - defect simulat la comutare, cu jumătate din fișiere copiate → fișierele 0.1.0 restaurate, baza neatinsă;
   - defect simulat la migrare → fișiere și bază restaurate;
   - **migrare reală stricată** (creează tabelul, apoi aruncă excepție) → fișiere restaurate, baza restaurată din backup,
     tabelul parțial a dispărut, utilizatorul există, verificările de sănătate trec;
   - același eșec cu o cerere nouă apărută după backup → fișiere restaurate, **baza păstrată**, cererea nouă există.
5. **Actualizare validă 0.1.0 → 0.2.0**: verificare fără aplicare; aplicare; `VERSION` = 0.2.0; migrarea nouă a rulat;
   fișierul public nou e servit; panoul → 200; `install.php` rămâne 404; `.env`/`APP_KEY`, `installed.lock` și un document din
   `storage/app/private` neschimbate; `last-good/` complet; jurnalul `update_runs` are toate rulările.
6. **Recuperare manuală** doar cu `last-good/` (dezarhivare + ștergerea fișierelor adăugate, ca din File Manager) → 0.1.0 pornește.
   **Backup și restaurare**: `ops:backup`; `ops:restore --verify` (SQLite: restaurare într-o bază temporară; MariaDB: într-o a
   doua bază goală, comparând numărul de rânduri pe fiecare tabel, apoi golită); `ops:restore --force` peste baza curentă →
   65 de tabele, site-ul răspunde.
7. **Apache** (`scripts/test-htaccess.sh`): cu rădăcina web = `public/`, cu varianta `public_html` + `podreg-path.php` și cu
   tot directorul aplicației pus greșit sub rădăcina web: paginile răspund, iar `.env`, `.env.example`, `composer.*`,
   `artisan`, `vendor/`, `storage/` (jurnale, lock, SQLite, backupuri), `config/`, `app/`, `bootstrap/`, `database/`,
   `resources/`, listările de directoare, PHP din directoarele de încărcări și încercările de traversare primesc 400/403/404.

## 7. Ce NU a fost testat

- **Contul cPanel real** al PODREG: File Manager, *Cron Jobs*, limitele de timp și memorie, LiteSpeed în loc de Apache,
  CloudLinux/`open_basedir`, funcții PHP dezactivate (`proc_open`, `exec`). Căile de rezervă pentru finalizare (HTTP intern,
  același proces) sunt acoperite doar de teste automate cu mediu simulat, nu de o găzduire reală cu aceste restricții.
- **MySQL** propriu-zis (Oracle) și alte versiuni de MariaDB decât 10.11; baze de date mari (durata backupului/restaurării
  în limitele de execuție ale găzduirii nu a fost măsurată).
- Încărcarea pachetului **prin browser** în pagina Actualizări (formularul de upload). Verificarea și respingerea din pagină
  sunt testate automat cu pachete din `inbox/`; aplicarea completă a fost rulată prin aceeași logică din linia de comandă
  (`ops:update-apply`), nu prin clic.
- Instalarea prin wizard direct în varianta `public_html` (varianta a fost verificată pe o instalare deja făcută).
- Întreruperea alimentării/procesului exact în mijlocul comutării (în afara defectului simulat).
- HTTPS real: pe mediul de test installerul a rulat pe 127.0.0.1 (singura excepție admisă de la regula „numai HTTPS”).
