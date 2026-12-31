# Securitate și date personale — ce face aplicația și ce trebuie validat înainte de activare

Document pentru proprietar și administrator. Nu este consultanță juridică. Secțiunea 7 listează ce trebuie validat de
beneficiar și de specialiști **înainte** de a porni vânzarea online.

## 1. Conturi, roluri, autentificare

| Rol | Poate |
|---|---|
| superadmin | tot, inclusiv utilizatori, actualizări, backup (descărcare), jurnal de audit |
| admin | administrare curentă, utilizatori (fără a crea/modifica superadmini), actualizări, backup (fără descărcare) |
| finance | plăți, comenzi, date financiare |
| sales, editor, translator | conform modulelor lor (CRM / conținut / traduceri) |

- **Autentificare în doi pași (TOTP) obligatorie** pentru superadmin, admin și finance: fără ea, panoul redirecționează către
  pagina de activare. Coduri de recuperare de unică folosință; se pot regenera din profil.
- **Parole:** minimum 12 caractere, cu litere și cifre (installerul refuză în plus parolele uzuale); stocate doar ca hash (bcrypt). Nu există parolă
  implicită: primul administrator își alege parola în installer.
- **Reconfirmarea parolei** (valabilă 10 minute) pentru operațiunile sensibile: actualizări, backup și descărcarea lui, roluri și
  utilizatori. Mecanismul (`App\Domain\Ops\Security\Reauth`, trăsătura `RequiresReauthentication`) este reutilizabil și trebuie
  folosit și la: date bancare/IBAN, confirmarea manuală a plăților, exporturi de date personale.
- **Blocare progresivă la autentificare** (pe e-mail + IP): 5 eșecuri → 1 minut, 8 → 5 minute, 12 → 30 de minute, 16 → 2 ore.
- **Sesiuni:** cookie `HttpOnly`, `SameSite=Lax`, `Secure` pe HTTPS, criptate; identificatorul se regenerează la autentificare;
  deconectare automată din panou după 30 de minute de inactivitate. Conturile dezactivate nu se mai pot autentifica.
- Nimeni nu își poate schimba singur rolul sau dezactiva propriul cont; doar un superadmin poate crea sau modifica un superadmin.

## 2. Limitarea cererilor

Limitatoare numite, de folosit pe rute cu `throttle:<nume>`:

| Nume | Limită implicită | Pentru |
|---|---|---|
| `login` | 5/minut pe e-mail + IP și 30/minut pe IP (plus blocarea progresivă) | autentificare |
| `public-forms` | 6/minut și 30/oră pe IP | formulare publice (cereri, contact) |
| `api-quote` | 30/minut pe IP | calcul de preț / configurator |
| `private-token` | 20/minut pe IP și pe token | linkuri private cu token (oferte, comenzi) |

Valorile se pot modifica în `config/ops.php` (`security.rate_limits`).

## 3. Antete și fișiere

- Antete pe toate răspunsurile: `Content-Security-Policy` (fără surse externe implicite), `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` restrictiv,
  `Strict-Transport-Security` doar pe HTTPS în producție. Serviciile terțe (analiză, hărți) se adaugă explicit prin
  `OPS_CSP_*` din `.env`.
- Doar `public/` este expus. `.env`, `vendor/`, `storage/` (jurnale, backupuri, documente), `config/` nu sunt accesibile:
  verificat pe Apache real în ambele variante de instalare și cu aplicația așezată greșit sub rădăcina web (`scripts/test-htaccess.sh`).
- Documentele private (oferte, contracte, dovezi de plată) stau în `storage/app/private` și se livrează doar prin aplicație,
  cu verificarea drepturilor sau a tokenului. Fișierele publice încărcate (`storage/app/public`) se servesc la `/storage/...`
  numai pentru tipuri media cunoscute; niciun `.php` nu se execută din directoarele de încărcări.
- Jurnalele nu conțin parole, tokenuri sau conținutul câmpurilor secrete (redactate la scriere în audit).

## 4. Jurnal de audit

Admin → Sistem → **Jurnal de audit** (superadmin și admin; doar citire, nu se poate edita sau șterge din panou).
Se înregistrează: autentificări reușite/eșuate/blocate, deconectări, schimbări de parolă, activări/resetări 2FA, creări și
modificări de utilizatori și roluri, actualizări (inclusiv pachete respinse, cu motivul), backupuri create/descărcate/restaurate,
exporturi și ștergeri de date personale. Fiecare intrare are utilizatorul, IP-ul, momentul și diferența înainte/după
(fără valori secrete).

## 5. Actualizări și backup

- Aplicația acceptă numai pachete **semnate Ed25519** de dezvoltator; cheia publică de încredere este în
  `resources/keys/update-signing.pub` și **nu poate fi înlocuită printr-o actualizare**. Amprenta (SHA-256) a cheii publice
  curente: `3d7aa490525229c6431cf3d267cf3464e52a9230ef5c67b23eab3056b7996ad7` — apare și în Admin → Sistem → Stare sistem.
- Cheia privată de semnare nu se află în repository și nu ajunge pe server. Ea trebuie păstrată offline de dezvoltator
  (manager de parole / suport criptat), cu o copie de rezervă. Dacă se pierde sau este compromisă: se generează o pereche nouă și
  cheia publică se schimbă pe server **manual**, prin File Manager (nu prin actualizare).
- Un pachet nu poate scrie în `.env`, `storage/`, `bootstrap/cache/`, cheia de încredere sau în afara directorului aplicației.
- Backup zilnic automat (02:40), ultimele 7 păstrate, fiecare verificat (sume de control pe tabel). Backupurile stau în
  `storage/app/backups` (în afara rădăcinii web) și **conțin date personale**: descărcarea este permisă doar unui superadmin cu
  2FA și parolă reconfirmată și este consemnată în audit. Copiile descărcate se păstrează criptat.
- Backupul de pe același server nu protejează împotriva pierderii contului de găzduire: păstrează periodic o copie în afara
  serverului (descărcare manuală sau backupul cPanel).

## 6. Date personale (GDPR) — ce oferă aplicația

- **Export** (dreptul de acces/portabilitate): `php artisan privacy:export {contact}` → arhivă ZIP cu `date.json` (contact,
  cereri, note, activități, documente, comenzi) în `storage/app/private/privacy-exports/`. Consemnat în audit.
- **Ștergere** (dreptul la ștergere): `php artisan privacy:erase {contact}` (`--dry-run` arată ce s-ar întâmpla).
  Datele de identificare sunt **anonimizate**, nu șterse fizic, ca statisticile și numerotarea să rămână coerente:
  numele devine „[anonimizat]”, e-mailul, telefonul, localitatea, mesajele și notele se golesc, atașamentele ne-financiare se
  șterg de pe disc. **Nu se șterg** documentele cu obligație legală de păstrare: comenzi, plăți, dovezi de plată, contracte,
  oferte semnate — și, cât timp acestea există, datele de facturare ale contactului.
- **Retenție automată** (`privacy:retention`, programată zilnic): **dezactivată implicit**. Cât timp `OPS_RETENTION_ENABLED=false`,
  rularea doar raportează ce AR șterge. Termene propuse (modificabile în Setări, chei `privacy.retention.*`):

  | Date | Termen propus | Acțiune |
  |---|---|---|
  | cereri marcate spam | 30 de zile | ștergere |
  | cereri pierdute | 24 de luni de la ultima activitate | anonimizare |
  | alte cereri fără activitate (necâștigate) | 36 de luni | anonimizare |
  | dovezi de plată (fișiere) | 120 de luni | ștergerea fișierului |
  | jurnal de audit | 24 de luni | ștergere |
  | clienți cu comenzi / contracte | nu se anonimizează automat | — |

## 7. De validat înainte de activare (beneficiar + specialiști)

Aplicația oferă mecanismele; conținutul juridic și fiscal **nu este validat** și nu trebuie considerat ca atare.

1. **Texte juridice publice** — politica de confidențialitate, politica de cookie-uri, termeni și condiții, informarea de la
   formulare: de redactat/validat de un jurist; trebuie să corespundă cu ce face efectiv aplicația (secțiunile 4–6).
2. **Termenele de retenție** din tabelul de mai sus: de confirmat (temei legal, durate); abia apoi `OPS_RETENTION_ENABLED=true`.
   Termenele de păstrare a documentelor contabile se stabilesc cu contabilul.
3. **Contractual** — șabloanele de ofertă și contract, clauzele de avans, livrare EXW, garanție, retur/renunțare (regimul
   produselor realizate la comandă, dreptul de retragere la contractele la distanță): validare juridică.
4. **Fiscal** — TVA aplicat pe tip de client și țară (livrări intracomunitare, taxare inversă, OSS), facturare și e-Factura,
   tratamentul avansurilor: de confirmat cu contabilul. Aplicația nu emite facturi fiscale.
5. **Vânzare internațională** — condiții de livrare, legea aplicabilă, limba contractului, cerințe de conformitate pentru
   construcții din lemn în țara de destinație: de validat pe fiecare piață înainte de publicarea prețurilor acolo.
6. **Plăți** — transferul bancar se activează numai după confirmarea IBAN-ului și a prețului de către beneficiar; orice
   procesator de plăți cu cardul cere contract propriu și revizuirea CSP.
7. **Împuterniciți** — acord de prelucrare a datelor (DPA) cu furnizorul de găzduire și de e-mail; registrul prelucrărilor.
8. **Incidente** — cine este anunțat și în cât timp (notificarea autorității în 72 de ore, dacă e cazul): de stabilit o procedură.
9. **Securitate operațională** — test pe contul cPanel real (subdomeniu de probă), verificarea accesului la fișierele private
   (pasul 5 din `docs/INSTALARE-CPANEL.md`), parolă unică pentru cPanel cu 2FA, copie externă a backupurilor.

## 8. Ce nu a fost verificat

- Comportamentul pe contul cPanel real (LiteSpeed/CloudLinux, limite de execuție, `open_basedir`, funcții PHP dezactivate).
- Un test de penetrare independent.
- Livrabilitatea e-mailurilor (SPF/DKIM/DMARC) — ține de configurarea domeniului.
