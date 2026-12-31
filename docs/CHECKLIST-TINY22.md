# Checklist de publicare — Casa de 22 m² (produs finit, SKU `tiny-house-22`)

Stare la predare: **ciornă, nepublică**. Niciun punct de mai jos nu este completat. Nimic din această listă nu a fost
presupus sau copiat din alte produse; ce nu este confirmat prin documente rămâne gol și nu apare pe site.

Unde se lucrează: **Admin → Magazin → „Tiny 22 — checklist”**. Fiecare punct se *completează* (o notă: valoarea
confirmată + documentul-sursă), apoi se *validează* de un utilizator cu drept de administrare a magazinului.
Modificarea notei retrage validarea. Pagina arată și condițiile de sistem care blochează comanda.

## Reguli care nu se negociază

1. **Produs separat.** SKU-ul `tiny-house-22` este separat complet de:
   - **Tiny House 23** (`tiny-house-23`, model din catalog) și
   - **Tiny House Caransebeș** (`/tiny-house-caransebes/` pe site-ul actual: kit de automontaj, 22,04 m², 10.970 € + TVA).

   Nu preia de la ele suprafață, preț, imagini, dotări sau texte. Teste: `tests/Feature/Shop/SkuSeparationTest.php`.
2. **Fără IBAN aprobat sau fără preț confirmat nu se acceptă transfer.** Pagina funcționează atunci doar ca informare
   (prezentare, verificare de livrare, cerere de informare) — fără coș, fără comandă, fără date de plată.
3. Exemplul „avans 5.000 lei / total 100.000 lei” este **dată de test** (teste automate și seederul local
   `Tiny22LocalDemoSeeder`, care refuză mediul de producție). Nu este prețul produsului.
4. Pagina nu promite locuire imediată, livrare oriunde, lipsa autorizațiilor sau includerea racordărilor și nu folosește
   urgență artificială.


## A. Date de prezentare (necesare și pentru campania informativă)

| # | Punct | Ce trebuie adus | Stare |
|---|---|---|---|
| 1 | **Numele produsului** (`name`) | Denumirea comercială aprobată a casei de 22 m². | ☐ lipsește |
| 2 | **Nume distinct față de celelalte case mici** (`distinct_name`) | Numele se deosebește clar de „Tiny House Caransebeș” (kit de automontaj, 22,04 m²) și de „Tiny House 23” — de decis de proprietar. | ☐ lipsește |
| 3 | **Natura celor 22 m²** (`area_nature`) | Suprafață utilă sau construită — conform planului semnat. | ☐ lipsește |
| 4 | **Planul** (`plan`) | Plan real, cu cote, al produsului livrat. | ☐ lipsește |
| 5 | **Dimensiunile de transport** (`transport_dimensions`) | Lungime, lățime, înălțime și masă la transport. | ☐ lipsește |
| 6 | **Imagini reale** (`images`) | Fotografii ale produsului real (fără randări prezentate ca fotografii), cu drepturi de folosire. | ☐ lipsește |
| 7 | **Dotări** (`equipment`) | Lista exactă a ceea ce vine cu casa. | ☐ lipsește |
| 8 | **Izolație** (`insulation`) | Alcătuirea pereților, pardoselii și acoperișului. | ☐ lipsește |
| 9 | **Încălzire** (`heating`) | Soluția de încălzire livrată sau pregătită. | ☐ lipsește |
| 10 | **Mobilier** (`furniture`) | Ce mobilier este inclus și ce nu. | ☐ lipsește |
| 11 | **Consumuri validate** (`consumption`) | Consumuri măsurate sau calculate, cu sursă. | ☐ lipsește |
| 12 | **Cerințe de racordare validate** (`connections`) | Apă, curent, evacuare: ce pregătește clientul. | ☐ lipsește |

## B. Date comerciale (necesare pentru comanda cu transfer)

| # | Punct | Ce trebuie adus | Stare |
|---|---|---|---|
| 13 | **Garanție** (`warranty`) | Durată și condiții, conform documentelor. | ☐ lipsește |
| 14 | **Zone de livrare** (`zones`) | Țări/zone deservite, definite în „Zone de livrare”. | ☐ lipsește |
| 15 | **Costuri de transport, macara și montaj** (`costs`) | Costuri pe zonă sau „necesită cotare”. | ☐ lipsește |
| 16 | **Capacitate** (`capacity`) | Câte unități pot fi livrate și în ce ritm. | ☐ lipsește |
| 17 | **Disponibilitate** (`availability`) | Stocul curent și termenul primei etape. | ☐ lipsește |
| 18 | **Preț** (`price`) | Preț aprobat, cu valabilitate. | ☐ lipsește |
| 19 | **Tratament fiscal** (`tax`) | TVA inclus/exclus și cota aplicabilă, confirmate de contabilitate. | ☐ lipsește |
| 20 | **Avans** (`deposit`) | Regula de avans (fix/procentual/integral) și termenul de rezervare. | ☐ lipsește |
| 21 | **Condiții** (`terms`) | Termeni și condiții de vânzare, versiune aprobată. | ☐ lipsește |
| 22 | **Beneficiar** (`beneficiary`) | Denumirea exactă a beneficiarului plății. | ☐ lipsește |
| 23 | **IBAN** (`iban`) | Cont bancar activ, aprobat, în moneda de plată. | ☐ lipsește |

## C. Condiții de sistem verificate automat la activare

Pe lângă punctele validate de mai sus, „Activează vânzarea” este refuzată dacă lipsește oricare dintre:

| Condiție | Unde se configurează |
|---|---|
| Preț aprobat, valabil, fără valoare ambiguă | Magazin → Produse de vânzare → Tiny 22 → fila „Prețuri” (aprobare: `pricing.approve`) |
| TVA explicit (inclus sau exclus cu cotă) | același preț |
| Regulă de avans (fix / procent / doar integral), avans mai mic decât totalul | Produse de vânzare → „Plată” |
| Termen de rezervare (ore) | Produse de vânzare → „Plată” |
| Stoc confirmat ≥ 1 | Produse de vânzare → „Stoc și capacitate” |
| Cont bancar activ și aprobat **în moneda de plată** | Magazin → Conturi bancare (rol financiar, parolă reconfirmată) |
| Termeni și condiții aprobați, în limba paginii | Magazin → Termeni și condiții |
| Regulă de curs aprobată și valabilă — **numai** dacă prețul și plata sunt în monede diferite | Magazin → Reguli de curs |

Dacă o condiție dispare după activare (cont dezactivat, preț expirat, stoc 0, punct invalidat), pagina revine singură
la modul informativ; comenzile deja plasate nu se schimbă.

## D. Decizii pe care le poate lua doar proprietarul

- [ ] **Numele comercial**, distinct de „Tiny House Caransebeș” și „Tiny House 23” (acum: titlu de lucru „Tiny House 22 m²”).
- [ ] Ce înseamnă „22 m²”: suprafață utilă sau construită (conform planului semnat).
- [ ] Prețul, moneda, regimul de TVA (confirmat de contabilitate) și valabilitatea prețului.
- [ ] Avansul (sumă fixă sau procent), termenul de rezervare și dacă se permite plata integrală.
- [ ] Beneficiarul, banca și IBAN-ul pentru transfer (per monedă).
- [ ] Termenii de vânzare: anulare, restituire, livrare, garanție, răspunderi — text juridic redactat și aprobat.
- [ ] Zonele de livrare și costurile de transport / macara / amplasare (sau „necesită cotare” pe zonă).
- [ ] Stocul inițial și capacitatea lunară.
- [ ] Fotografii reale ale produsului, cu drept de folosire (fără randări prezentate ca fotografii).
- [ ] Șablonul de proformă aprobat de contabilitate (până atunci proforma PDF rămâne oprită; clientul primește
      doar „Instrucțiuni de plată”, care nu sunt document fiscal).
- [ ] Textul și, opțional, beneficiul verificat din campanie (card / pop-up) și intervalul campaniei.
- [ ] Traducerile EN/FR/BG ale fișei și ale termenilor (până atunci pagina există doar în română).

## E. Ordinea recomandată

1. Completează și validează secțiunea A → se poate porni **campania informativă** (fără încasare).
2. Introdu prețul, regula de avans, stocul, zonele, termenii și contul bancar; validează secțiunea B.
3. Verifică pagina cu „Previzualizare” (link semnat, numai pentru utilizatori autentificați, neindexat).
4. „Activează vânzarea”. Fă o comandă de probă cu o persoană din echipă și confirm-o din extras.
5. Pornește campania (Magazin → Campanie) pentru intervalul dorit.
