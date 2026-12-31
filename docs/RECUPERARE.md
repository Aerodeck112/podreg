# Recuperare în caz de problemă (doar cu cPanel → File Manager)

Fiecare actualizare salvează, **înainte** de a schimba ceva, versiunea care funcționa în:

```
podreg-app/storage/app/updates/last-good/
    code.zip          fișierele aplicației care urmau să fie înlocuite (versiunea bună)
    db.jsonl.gz       copia bazei de date, verificată
    added-files.txt   fișierele NOI aduse de actualizare (nu existau înainte)
    info.json         de la ce versiune la ce versiune, când
    CITESTE-MA.txt    acești pași, pe scurt
```

Dacă o actualizare eșuează, aplicația revine **singură** la versiunea anterioară și scrie în Admin → Sistem → Actualizări ce s-a
întâmplat. Pașii de mai jos sunt pentru cazul în care nici panoul nu mai pornește.

## A. Site-ul afișează „mentenanță” și nu își revine

1. File Manager → `podreg-app/storage/framework/` → șterge fișierul `down` (dacă există).
2. `podreg-app/storage/app/updates/` → șterge `update.lock` (dacă există și este mai vechi de 15 minute).
3. Reîncarcă site-ul. Dacă funcționează, intră în Admin → Sistem → Actualizări și citește jurnalul ultimei rulări.

## B. Eroare 500 după o actualizare — revenire manuală la versiunea anterioară

1. File Manager → `podreg-app/storage/app/updates/last-good/` → deschide `info.json` și verifică data și versiunea („from”).
2. Selectează `code.zip` → *Copy* → destinația: `podreg-app/` (rădăcina aplicației).
3. În `podreg-app/` selectează `code.zip` → *Extract* → confirmă suprascrierea fișierelor. Șterge apoi copia `podreg-app/code.zip`.
   - **Varianta B de instalare (public_html):** fișierele din `public/` ale arhivei trebuie copiate în `public_html/`
     (după extragere, mută conținutul lui `podreg-app/public/` peste `public_html/`).
4. Deschide `last-good/added-files.txt`. Fișierele listate acolo au fost aduse de actualizarea eșuată: șterge-le din `podreg-app/`
   (cel mai important: cele din `database/migrations/`). Dacă lista e goală, sari peste.
5. Șterge fișierele `*.php` din `podreg-app/bootstrap/cache/` (se refac singure).
6. Șterge `podreg-app/storage/framework/down` dacă există.
7. Reîncarcă site-ul și intră în panou.

Această procedură a fost rulată pe instalarea de test (unzip + ștergerea fișierelor adăugate): aplicația a pornit pe versiunea
anterioară, cu baza rămasă pe schema nouă. Migrările PODREG doar adaugă structuri, deci codul vechi funcționează cu baza nouă.

## C. Restaurarea bazei de date

**Atenție:** restaurarea înlocuiește tot conținutul bazei cu cel din backup. Cererile, comenzile și încasările apărute după
backup se pierd. De aceea aplicația refuză restaurarea automată dacă vede activitate comercială mai nouă decât backupul.

- **Cu panoul funcțional:** Admin → Sistem → Backup → „Testează restaurarea” verifică backupul fără să modifice nimic.
  Restaurarea efectivă NU se face cu un buton din panou (este o operațiune care șterge date), ci prin comanda de mai jos.
- **Cu Terminal în cPanel sau printr-un Cron Job rulat o singură dată:**
  ```
  php /home/UTILIZATOR/podreg-app/artisan ops:restore --verify          # test, nu modifică baza
  php /home/UTILIZATOR/podreg-app/artisan ops:restore ID_BACKUP --force  # restaurare efectivă
  ```
  Dacă există activitate nouă, comanda se oprește cu „REFUZ” și spune în ce tabele. Exportă întâi acele date, apoi adaugă
  `--ignore-recent-activity`.
- **Fără panou și fără comenzi:** formatul `db.jsonl.gz` este propriu aplicației (nu se importă în phpMyAdmin). În acest caz
  restaurează întâi fișierele (pasul B) ca aplicația să pornească, apoi rulează comanda de restaurare printr-un Cron Job
  temporar (pe care îl ștergi imediat după). Dacă nici așa nu pornește, folosește backupul complet al contului făcut de cPanel (*Backup Wizard*) și contactează dezvoltatorul.

## D. Am pierdut accesul la contul de administrator

- Parolă uitată: un alt superadmin îți setează o parolă nouă din Admin → Sistem → Utilizatori. (Resetarea prin e-mail nu este
  activată în această versiune.)
- Telefon pierdut (2FA): folosește un **cod de recuperare** salvat la activare. Un alt superadmin poate reseta 2FA din
  Admin → Sistem → Utilizatori („Resetează 2FA”).
- Niciun superadmin disponibil: cu Terminal cPanel, `php artisan tinker` nu este o soluție pentru un nespecialist — contactează
  dezvoltatorul. Nu reinstala aplicația pentru a recrea contul.

## E. Reinstalare completă (ultimă soluție)

1. Descarcă pe calculator, din File Manager: `podreg-app/.env`, tot `podreg-app/storage/app/` (documente, backupuri).
2. Dezarhivează din nou pachetul complet al **aceleiași versiuni** peste `podreg-app/` (nu șterge `storage/` și `.env`).
3. `storage/installed.lock` rămâne pe loc: installerul nu se redeschide și datele nu sunt atinse.

## Ce să NU faci

- Nu șterge `storage/` și nu rula din nou installerul peste o bază cu date.
- Nu schimba `APP_KEY` din `.env`: datele criptate și sesiunile devin ilizibile.
- Nu dezarhiva manual un pachet de **actualizare** peste aplicație: actualizările se aplică numai din panou (verifică semnătura).
- Nu trimite `.env`, backupuri sau `install.secret` pe e-mail sau chat.
