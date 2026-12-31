# Instalarea PODREG pe cPanel (fără SSH)

Ai nevoie doar de cPanel: **File Manager**, **MySQL® Databases**, **Cron Jobs**, **Select PHP Version / MultiPHP**.
Durată: circa 30–45 de minute, în funcție de viteza de încărcare. Pachetul folosit: `podreg-X.Y.Z-full.zip` (conține toate dependențele; nu se rulează Composer sau Node pe server).

> Starea verificărilor: pașii de mai jos au fost rulați integral pe un server de test (PHP 8.3, Apache 2.4 cu `.htaccess`,
> SQLite și MariaDB 10.11) — vezi `docs/UPDATE-ROLLBACK.md`. **Nu au fost încă rulați pe contul cPanel real al PODREG.**
> Prima instalare reală se face pe un subdomeniu de probă, nu peste site-ul actual.

## 0. Înainte de a începe

1. **Verifică arhiva.** Compară SHA-256 al fișierului `.zip` cu valoarea din `SHA256SUMS` primită împreună cu pachetul
   (în Windows: `certutil -hashfile podreg-X.Y.Z-full.zip SHA256`). Dacă diferă, nu continua.
2. **PHP 8.3 sau mai nou** (cPanel → *Select PHP Version*), cu extensiile: `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `zip`,
   `fileinfo`, `gd`, `intl`, `curl`, `dom`, `xml`, `ctype`, `tokenizer`, `bcmath`. Installerul le verifică și spune exact ce lipsește.
3. **HTTPS activ** pe domeniu (cPanel → *SSL/TLS Status* → AutoSSL). Installerul refuză să lucreze prin HTTP.
4. **Bază de date goală**: cPanel → *MySQL® Databases* → creează baza, creează utilizatorul (parolă generată), adaugă
   utilizatorul la bază cu **ALL PRIVILEGES**. Notează numele bazei, utilizatorul și parola.

> **Ai instalat deja versiunea 0.1.0 pe un subdomeniu de probă?** Conținutul se încarcă o singură dată, la instalare, deci textele
> curățate din 0.1.1 nu apar prin actualizare. Instalează 0.1.2 de la zero, într-un director nou și cu o bază de date nouă, goală.

## 1. Urcă și dezarhivează

Alege una dintre cele două variante. **Varianta A este cea recomandată.**

### Varianta A — rădăcina web indică spre `public/` (recomandat)

1. File Manager → în directorul de acasă (`/home/UTILIZATOR/`), **nu** în `public_html`, creează `podreg-app`.
2. Urcă `podreg-X.Y.Z-full.zip` în `podreg-app` și alege *Extract*. Șterge apoi arhiva de pe server.
3. cPanel → *Domains* → la domeniul dorit setează **Document Root** = `podreg-app/public`.

Așa, doar `public/` este vizibil din internet; codul, `.env`, baza SQLite (dacă e cazul), jurnalele și backupurile sunt în afara rădăcinii web.

### Varianta B — domeniul principal este legat de `public_html` și nu poate fi schimbat

1. Dezarhivează pachetul în `/home/UTILIZATOR/podreg-app` (ca mai sus).
2. Mută **conținutul** lui `podreg-app/public/` (inclusiv fișierul ascuns `.htaccess` — activează *Settings → Show Hidden Files*)
   în `public_html/`.
3. În `public_html/` copiază `podreg-path.php.example` ca `podreg-path.php` și scrie în el calea aplicației:
   ```php
   <?php
   return '/home/UTILIZATOR/podreg-app';
   ```
4. Nu este nevoie de niciun symlink. Installerul notează singur calea publică în `.env` (`PODREG_PUBLIC_PATH`), iar fișierele
   publice încărcate din panou (`storage/app/public`) sunt servite de aplicație la `/storage/...`.

> Dacă, din greșeală, tot directorul aplicației ajunge sub rădăcina web, fișierul `.htaccess` din pachet refuză (403) orice
> în afara lui `public/`. Este o plasă de siguranță, nu o configurație acceptată: mută aplicația în afara rădăcinii web.

### Fotografiile site-ului (ambele variante)

Fotografiile preluate de pe site vin separat, în mai multe arhive `podreg-fotografii-NN.zip`, fiindcă sunt mari.

1. Urcă toate arhivele în `podreg-app` (directorul care conține fișierul `artisan`, **nu** în `public_html`).
2. *Extract* pe fiecare, tot în `podreg-app`. Se completează singure directorul `storage/app/public/media/import`; ordinea nu contează.
3. Șterge arhivele de pe server.

Le poți urca și după instalare; până atunci paginile funcționează, dar fără fotografii.

## 2. Creează secretul de instalare

Installerul nu pornește până când nu creezi tu, privat, un secret:

1. File Manager → `podreg-app/storage/` → *+ File* → nume: `install.secret`.
2. *Edit* → scrie o frază proprie de **cel puțin 24 de caractere** (de exemplu generată de managerul tău de parole) → *Save*.

Secretul nu se trimite pe e-mail și nu se pune în niciun document. După instalare este șters automat.

## 3. Rulează asistentul

Deschide `https://domeniul-tău/install.php` și introdu secretul. Pașii:

| Pas | Ce face | Ce completezi |
|---|---|---|
| 1. Verificări | PHP, extensii, drepturi de scriere, HTTPS | nimic; corectezi ce apare cu roșu și reîncarci |
| 2. Configurare | scrie `.env` (permisiuni 600), generează cheia aplicației | adresa site-ului, datele bazei, e-mail (poți lăsa „doar în jurnal” și configurezi SMTP ulterior) |
| 3. Bază de date | creează tabelele și încarcă tot conținutul: modelele și prețurile, paginile, termenii și politicile, Tiny House 22 m² | nimic; poate dura până la un minut, nu închide pagina |
| 4. Administrator | creează contul tău | nume, e-mail, **parola aleasă de tine** (minimum 12 caractere, nu una uzuală). Nu există parolă implicită. |
| 5. Cron și final | arată linia de cron și dacă a rulat; test SMTP opțional | apeși „Încheie instalarea” |

Reguli de siguranță ale asistentului:

- **Nu șterge și nu resetează o bază de date care are deja tabele.** Dacă baza conține o instalare PODREG, o recunoaște și
  continuă (rulează doar migrările lipsă); dacă are tabelele altei aplicații, se oprește și cere o bază goală.
- Poate fi **reluat**: dacă se întrerupe (conexiune, timp de execuție), deschizi din nou `install.php` și continui de la pasul rămas.
- După 5 secrete greșite se blochează 15 minute (durata se dublează la fiecare nouă serie).
- La final scrie `storage/installed.lock` și șterge secretul. Din acel moment `install.php` răspunde 404 definitiv —
  inclusiv după actualizări (pachetele nu pot atinge `storage/`). Reinstalarea cere ștergerea manuală a `installed.lock`.

## 4. Cron (obligatoriu)

cPanel → *Cron Jobs* → *Once Per Minute* (`* * * * *`) → comanda afișată de asistent, de forma:

```
/usr/local/bin/php /home/UTILIZATOR/podreg-app/artisan schedule:run >/dev/null 2>&1
```

(Calea PHP poate diferi: `/opt/cpanel/ea-php83/root/usr/bin/php` sau `/opt/alt/php83/usr/bin/php`. Asistentul afișează varianta găsită pe server.)

Cron-ul trimite e-mailurile din coadă, face backupul zilnic și lucrările programate. Verificare: Admin → Sistem → **Stare sistem**
→ „Cron: ultima rulare acum X minute”. Dacă trec 10 minute fără rulare, apare avertisment.

**Dacă găzduirea nu oferă Cron Jobs:** în `.env` pune `OPS_WEB_CRON_ENABLED=true` și `OPS_WEB_CRON_TOKEN=` un șir aleator de
minimum 32 de caractere, apoi configurează un serviciu extern de monitorizare să apeleze o dată pe minut
`https://domeniu/ops/web-cron/TOKEN`. Este o soluție de rezervă: tokenul trebuie tratat ca o parolă.

## 5. După instalare

1. Intră în `https://domeniu/admin` cu e-mailul și parola alese. Rolurile superadmin, admin și financiar sunt obligate să
   activeze **autentificarea în doi pași** la prima intrare (aplicație de tip Authenticator). Salvează codurile de recuperare.
2. Admin → Sistem → **Stare sistem**: toate liniile trebuie să fie verzi.
3. Admin → Sistem → **Backup** → creează un backup și apoi „Testează restaurarea”.
4. Configurează e-mailul real (SMTP) în `.env` numai după ce ai verificat adresa expeditorului; până atunci `MAIL_MAILER=log`
   garantează că nu pleacă niciun mesaj.
5. Verifică din browser că acestea **nu** se deschid (trebuie 403/404): `https://domeniu/.env`,
   `https://domeniu/storage/logs/laravel.log`, `https://domeniu/vendor/autoload.php`.

## 6. Ce completezi din panou

1. **Contul bancar în lei** (IBAN și beneficiar) și aprobarea **termenilor de vânzare**, din grupul Magazin. Până atunci pagina
   Tiny House 22 m² arată prețul și primește cereri, dar nu acceptă comandă cu transfer.
2. **Setări CRM**: responsabilul implicit și adresa la care vin cererile. Până la configurarea SMTP, cererile se văd în panou, dar nu vin pe e-mail.
3. **Date firmă**: e-mailul oficial, statutul de plătitor de TVA, conturile sociale.

## 7. Trecerea de la site-ul actual

Instalează întâi pe un subdomeniu de probă și verifică totul acolo. Înainte de a înlocui site-ul actual, fă din cPanel un backup
complet al contului (fișiere și baze de date) și păstrează-l în afara serverului. Nu șterge WordPress-ul vechi: mută-l din
`public_html`, ca să poți reveni. Adresa site-ului este în `.env` (`APP_URL`) și se schimbă la mutarea pe domeniul principal.

## Probleme frecvente

| Simptom | Cauză și rezolvare |
|---|---|
| `install.php` răspunde 404 | Instalarea e deja încheiată (`storage/installed.lock`) sau pachetul nu e complet dezarhivat (lipsește `vendor/`). |
| „Installerul nu este inițializat” | Lipsește `storage/install.secret` sau are sub 24 de caractere. |
| „Conexiune nesigură” | Deschide adresa cu `https://`; activează AutoSSL. |
| Eroare 500 imediat după dezarhivare | Versiune PHP prea veche pe domeniu sau `.htaccess` nu a fost copiat (fișier ascuns). |
| Site-ul afișează „în curs de instalare” (503) | Instalarea nu a fost încheiată: redeschide `install.php` și termină pașii. |
| Modelele apar fără fotografii | Arhivele `podreg-fotografii-NN.zip` nu au fost dezarhivate în `podreg-app`; verifică dacă există `storage/app/public/media/import`. |
| Imaginile încărcate nu apar (varianta B) | Verifică `podreg-path.php` și că în `.env` există `PODREG_PUBLIC_PATH`. |
| Pași de urgență | `docs/RECUPERARE.md` |
