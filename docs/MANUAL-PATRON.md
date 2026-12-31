# Manualul proprietarului — PODREG

Ghid scurt, fără termeni tehnici. Se lucrează din `adresa-site-ului/admin`, de pe calculator sau de pe telefon.

## Conținutul site-ului (meniul „Conținut”)

Regula de bază: **nimic nu apare pe site până nu apeși „Publică”** și **nimic nu se pierde** — fiecare salvare rămâne în „Istoric”.

### 1. Adaugi un model nou (aprox. 5 minute)

1. **Conținut → Modele → „Adaugă model”.**
2. **Tip și categorie** — alegi șablonul (proiect realizat, kit, produs finit), categoria și scrii titlul. Adresa paginii se face singură din titlu.
3. **Fotografii și video** — tragi fotografiile în căsuțe (imagine principală, exterior, interior, planuri). Poți trage mai multe odată.
   Un video are nevoie de o imagine de copertă. Scrii o propoziție despre ce se vede în fotografii (text alternativ).
4. **Date tehnice** — completezi **doar ce știi sigur**. Ce nu știi lași gol; pe site nu apare nimic inventat. La fiecare cifră notezi de unde o ai (plan, măsurătoare).
5. **Descriere** — textul paginii și, dacă vrei, blocuri: galerie, tabel, întrebări frecvente, video, buton de ofertă.
6. **Cost și opțiuni** — scrii prețul fără separator de mii (ex. `56960`), regimul de TVA și sursa prețului. Prețul se salvează ca **ciornă**.
7. **Salvezi.** Modelul este ciornă. Sus, în caseta galbenă „Ce mai lipsește pentru publicare”, vezi exact ce mai e de făcut.
8. **„Previzualizare”** îți arată pagina pe telefon și pe calculator, înainte să fie publică.
9. **„Publică”** → bifezi limbile. O limbă fără titlu, adresă, rezumat sau descriere nu poate fi publicată (îți spune ce lipsește).

Ai un model asemănător? În lista de modele: cele trei puncte → **„Duplică model”**. Copia este ciornă, fără cod de produs, fără stoc și fără prețuri aprobate.

### 2. Schimbi un preț

1. Deschizi modelul → fila **„Prețuri”**.
2. La prețul curent apeși **„Versiune nouă”** (un preț aprobat nu se modifică direct), scrii suma nouă și sursa, salvezi.
3. Un administrator apasă **„Aprobă”**. Abia atunci prețul nou apare pe site, iar cel vechi se retrage singur și rămâne în istoric.

De știut:
- Editorul poate pregăti prețul, dar **numai administratorul îl poate aproba**.
- Dacă lângă sumă apare cu roșu o valoare între ghilimele (ex. „44,875 EUR” — neconfirmat), prețul a fost preluat de pe site-ul vechi și nu e clar
  dacă e 44.875 sau 44,88. Administratorul apasă **„Confirmă suma”**, verifică documentul și scrie suma corectă. Până atunci prețul nu poate fi aprobat și nu intră în calcule.
- În formular vezi mereu **„Pe site scrie exact: …”** — textul original de pe site-ul vechi. Acesta nu se modifică; tu confirmi doar suma.
- „Poate apărea public pe site” debifat = prețul se trimite doar în devizul pe e-mail.

### 3. Publici și traduci

- Fiecare câmp de text are file **RO / EN / FR / BG**. Bifa verde = completat; „lipsă” = netradus.
- Traducătorul are cont separat: poate completa doar EN/FR/BG, nu poate publica, șterge sau umbla la prețuri.
- Când traducerea e gata: **„Publică”** (sau „Limbi publicate”) → bifezi limba. Poți retrage oricând o singură limbă.
- **Programare:** în fila „SEO și programare” poți alege de când până când apare pagina.
- **„Retrage de pe site”** ascunde pagina, fără să ștergi nimic.

### 4. Revii la o versiune anterioară

1. Deschizi modelul sau pagina → fila **„Istoric”**.
2. **„Compară”** îți arată ce diferă față de ce e acum (roșu = scos, verde = adăugat).
3. **„Restaurează”** aduce înapoi exact acel conținut. Versiunea de dinainte rămâne și ea în istoric, deci te poți răzgândi.
4. Rândul **„Original”** este textul preluat de pe site-ul vechi — se poate recupera oricând.

Dacă se închide pagina din greșeală: modificările nesalvate se păstrează automat din 45 în 45 de secunde, tot în „Istoric” („Salvare automată”).

### 5. Textele preluate de pe site-ul vechi

- Textele au fost aduse **exact cum erau pe site** și rămân așa: deschiderea și salvarea unei pagini nu le schimbă.
- Unde textul vechi are tabele sau imagini cu legendă, îl vezi ca text cu marcaje (HTML), tocmai ca să nu fie stricat. Dacă vrei să-l rescrii simplu, șterge-l și scrie textul nou — de atunci îl editezi normal, cu butoane.
- **Conținut → Revizie editorială** — aici apar propunerile de text nou. Nimic nu se aplică până nu apeși „Aprobă”; „Respinge” lasă totul cum era.

### 6. Celelalte ecrane, pe scurt

| Ecran | La ce folosește |
|---|---|
| **Pagini** | Despre noi, Proces, Contact etc. Aceleași reguli: ciornă → previzualizare → publicare. |
| **Categorii** | Titlul, textul și imaginea fiecărei categorii. |
| **Meniuri** | Ce apare în meniul de sus și în subsol; se reordonează prin tragere. |
| **Bibliotecă media** | Toate fotografiile, filmele și PDF-urile publice. Aici pui textul alternativ, legenda, punctul de interes al fotografiei și vezi unde e folosită. **Contractele și dovezile de plată nu se încarcă aici**, ci în CRM. |
| **Întrebări frecvente** | Bifa „Aprobat pentru asistentul AI” = asistentul are voie să folosească răspunsul. |
| **Recenzii** | O recenzie se poate aproba doar cu link către sursa reală (Google, Facebook). Nu există steluțe inventate. |
| **Bannere** | Anunțuri și campanii, cu dată de început și de sfârșit. |
| **Redirecturi** | Când schimbi adresa unei pagini, vechea adresă trimite la cea nouă. Butonul „Testează o adresă” îți arată unde ajunge. |
| **Google și SEO** | Codurile Google (Analytics, Ads, Tag Manager), verificarea site-ului, raportul de căutări și lista paginilor cu titluri sau descrieri slabe. Vezi pașii de mai jos. Doar administratorul. |
| **Date firmă și subsol** | Denumire, CUI, adresă, telefon, program, butonul principal, textul din subsol. Câmpurile goale nu apar pe site. |

### Conectarea la Google

Totul se face din **Conținut → Google și SEO**, după ce site-ul este publicat pe adresa finală. Nu trimite nimănui parole sau chei prin mesaje.

1. **Verificarea.** În Google Search Console adaugă site-ul ca „prefix URL”, alege metoda „etichetă HTML” și lipește eticheta în panou. Salvează, apoi apasă „Verifică” la Google.
2. **Harta site-ului.** În Search Console, la „Sitemap-uri”, trimite adresa afișată în panou.
3. **Analytics.** Creează o proprietate Google Analytics 4 și lipește codul care începe cu `G-`. Se numără doar vizitatorii care acceptă cookies, deci cifrele sunt mai mici decât traficul real. Cererile reale se citesc din Vânzări.
4. **Google Ads**, dacă faci reclame: codul `AW-` și cele două etichete de conversie. Bara de cookies cere atunci acordul și pentru publicitate.
5. **Raportul de căutări.** Urmează pașii din secțiunea „Căutări Google”. Unele conturi Google Workspace nu permit crearea cheilor; atunci raportul se citește direct din Search Console.
6. **Profilul firmei.** Se administrează la Google. În panou pui doar linkul hărții, la „Date firmă și subsol”.

Pagina privată a comenzii nu trimite nimic la Google, pentru că adresa ei este secretă.

### Dacă ceva nu merge

- **Nu pot publica** → citește caseta galbenă de sus: spune exact ce lipsește.
- **Nu pot salva un bloc** → blocul activ are un câmp gol; completează-l sau dezactivează blocul („Afișat pe site” oprit — conținutul rămâne salvat).
- **Am stricat textul** → „Istoric” → „Restaurează”.
- **Nu văd butonul „Aprobă”** → contul tău nu are drept de aprobare a prețurilor; cere unui administrator.

## Vânzări (meniul „Vânzări”)

### Cum aprob trimiterea unui deviz

Când un vizitator alege pe pagina unui model **„Trimite-mi devizul”**, iar modelul are un preț aprobat, sistemul pregătește singur devizul
(cu exact cifrele pe care le-a văzut clientul pe site), dar **nu îl trimite**. Clientul primește pe loc doar confirmarea cererii, în care scrie
că devizul sosește după ce îl verifică echipa.

1. Deschizi **Vânzări → Astăzi**. Secțiunea **„Devize de aprobat”** arată devizele care așteaptă, cele mai vechi primele, cu timpul de așteptare.
2. Apeși **„Verifică și aprobă”**. În fișa devizului vezi liniile, totalul și PDF-ul exact care va fi atașat.
3. Alegi una dintre cele trei variante:
   - **„Aprob trimiterea”** — vezi e-mailul și PDF-ul, confirmi adresa clientului și apeși „Aprob și trimite”. Clientul primește **un singur e-mail**,
     cu PDF-ul atașat și un link privat. Devizul se blochează (nu mai poate fi modificat), iar cererea trece la „Ofertă trimisă”. Dacă apeși de două ori din greșeală, nu pleacă două e-mailuri.
   - **„Modifică înainte de trimitere”** — schimbi linii, prețuri sau texte, salvezi, apoi aprobi. Pleacă varianta modificată.
   - **„Nu trimite”** — scrii motivul (de exemplu „clientul a sunat și vrea alt model”). Clientul nu primește nimic, iar motivul rămâne în cronologia cererii.

Aceleași trei butoane apar și în fișa cererii. Le văd doar conturile care au dreptul de a trimite oferte (vânzări, administrator).

De știut:
- Dacă modelul nu are preț aprobat sau prețul nu poate fi calculat automat, **nu se pregătește niciun deviz**: cererea apare normal în listă, cu eticheta „Cere devizul pe e-mail”, și faci oferta cu „Creează deviz”.
- Dacă serverul de e-mail are o problemă, devizul aprobat nu se pierde: mesajul apare la **Vânzări → Netrimise**, de unde îl retrimiți.
- Pregătirea automată se poate opri din **Setări → Setări CRM** („Pregătește automat devizul…”). Oprită, toate devizele se fac manual.
- Devizul este orientativ și nu este contract; în PDF și în e-mail nu apar niciodată tariful pe m², costul intern sau marja.
