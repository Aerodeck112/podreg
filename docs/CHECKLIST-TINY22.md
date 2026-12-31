# Checklist de publicare — Casa de 22 m² (produs finit, SKU `tiny-house-22`)

Stare la 2026-12-31: **publicată în română** la `/tiny-house-22/` (indexabilă), cu datele reale din oferta proprietarului
(„TINY HOUSE PODREG – 22 m² | OFERTĂ DE LANSARE 2027”). Pagina arată prețul și primește **cereri** („Cere planurile și
detaliile”, prin `LeadIntake`); **comanda cu transfer bancar este închisă** până când există contul bancar în RON
(IBAN + beneficiar, aprobat) și termenii de vânzare aprobați (secțiunea „Ce lipsește”). Regula de plată este completată:
**avans 5.000 RON, fără termen de rezervare** (decizia proprietarului, 2026-12-31). Nimic din ce nu apare în ofertă nu a fost presupus: rămâne gol și nu apare pe site.

Datele au fost încărcate cu `php artisan db:seed --class=Tiny22LaunchSeeder` (sigur în producție, idempotent: la a doua
rulare nu suprascrie ce s-a schimbat din admin). Sursa fiecărei valori: „ofertă proprietar 2026-12-31”.

Unde se lucrează: **Admin → Magazin → „Tiny 22 — checklist”** și **Magazin → Produse de vânzare → Tiny House PODREG – 22 m²**.
Un punct *validat* a fost confirmat prin ofertă. Un punct *nefurnizat* nu blochează pagina, dar secțiunea lui lipsește de
pe site până la completare. Punctele *verificate automat* (avans, termeni, beneficiar, IBAN) nu se validează de mână:
sistemul verifică la fiecare comandă condiția reală din secțiunea C.

## Ce este publicat acum (din ofertă, literal)

| Element | Valoare | Unde se editează |
|---|---|---|
| Nume | Tiny House PODREG – 22 m² · eticheta „Ofertă de lansare 2027” | Produse de vânzare → Fișa de prezentare |
| Preț | **14.000 EUR + TVA** (fără TVA; cota din setarea `pricing.default_vat_rate_bp`, acum 21% ⇒ 16.940 EUR cu TVA) | fila „Prețuri” |
| Condiție | preț de lansare pentru **primele 10 contracte** | „Preț de lansare limitat” |
| Suprafață / dimensiuni | 22 m² suprafață construită · 7,60 m × 2,90 m (din plan) | Fișa de prezentare |
| Ce include | suprafață construită 22 m²; structură Timber Frame izolată pentru utilizare pe tot parcursul anului; finisaje interioare; construit integral în fabrica PODREG; livrat gata asamblat, pentru amplasare cu macara pe șasiu mobil, piloni sau fundație | Fișa de prezentare |
| Ce nu include | obiectele sanitare (WC și chiuvetă) — spațiul băii este pregătit pentru instalare; transportul și descărcarea | Fișa de prezentare |
| Disponibilitate | stoc inițial **2**; cu stoc 0: „La comandă — termen de execuție **25 de zile**” (nu consumă stoc) | „Stoc și capacitate” |
| Livrare | „Transportul și descărcarea se calculează separat, în funcție de locație” — fără tarif automat | „Livrare” |
| Imagini | copertă, 4 imagini în galerie, plan; nota „Imagini de prezentare…” sub galerie | Media / Fișa de prezentare |
| Avans | **5.000 RON** prin transfer bancar, în contul în RON; **fără conversie valutară** — prețul rămâne în EUR, restul „se achită conform contractului, după scăderea avansului” | „Plată” |
| Rezervare | **fără termen**: nu expiră automat; se eliberează numai prin anularea comenzii din admin | „Plată” |
| Campanie | card pe prima pagină + pop-up „Tiny House PODREG – 22 m² \| Ofertă de lansare 2027”, fără numărătoare | Magazin → Campanie |

### Cum funcționează regulile noi

- **Preț de lansare pentru primele 10 contracte.** Se numără contractele *confirmate de om*: comenzi cu încasarea
  confirmată de rolul financiar + contractele semnate în afara site-ului, pe care le treci în câmpul „Contracte semnate
  în afara site-ului”. O comandă plasată și neplătită ține un loc până la plată sau până la anularea ei manuală (rezervarea nu are termen). După al 10-lea contract
  confirmat pagina trece singură pe **„Necesită ofertă”** (fără preț, doar cerere) și campania se oprește. Pentru a
  continua vânzarea: aprobă un preț nou în fila „Prețuri” și golește câmpul „Număr de contracte la preț de lansare”.
- **Câte au rămas** nu se afișează public decât dacă bifezi „Afișează public câte au rămas” (implicit ascuns).
- **Stoc / la comandă.** Cât există stoc, pagina arată „În stoc” și comanda rezervă o bucată. La stoc 0 produsul rămâne
  comandabil „la comandă”, cu termenul de execuție din fișă; aceste comenzi nu ating stocul. Actualizează stocul de mână
  când intră o bucată nouă în stoc.
- **Avans fix în altă monedă decât prețul (5.000 RON la un preț în EUR).** Nu există curs și nu se convertește nimic.
  Comanda înregistrează „de virat acum: 5.000,00 lei”, pe contul bancar în RON; totalul rămâne afișat în EUR (fără
  TVA / TVA / cu TVA); restul de plată nu are nicio cifră pe site — „se achită conform contractului, după scăderea
  avansului”. Registrul de plăți al comenzii este în RON și ține numai avansul. Confirmarea încasării avansului (rol
  Financiar, din extras) face comanda fermă („Avans încasat”) și numără contractul de lansare. Restul încasat prin
  contract NU se înregistrează pe această comandă.
- **Fără termen de rezervare.** Comanda neplătită nu expiră: ține unitatea din stoc și locul la prețul de lansare până la
  plată sau până o anulezi. Clientul vede: „Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar
  după ce te contactăm.” Ca stocul să nu rămână blocat pe nevăzute, comenzile neplătite mai vechi de 7 zile apar
  evidențiate în **Magazin → Comenzi** (filtrul „Neplătite de peste 7 zile”), pe panoul Magazin și în pagina comenzii;
  de acolo se folosește „Anulează comanda”, care eliberează stocul și locul de lansare.
- **Transport calculat separat.** Totalul comenzii este al casei (cu TVA). Clientul indică localitatea și soluția de
  amplasare (șasiu mobil / piloni / fundație / „nu știu încă”), fără niciun cost; transportul se cotează și se confirmă
  separat.

## Ce lipsește și ce efect are

| Lipsă | Efect acum | Cine / unde |
|---|---|---|
| **IBAN + beneficiar** (cont în **RON**, moneda avansului) | Nu se acceptă transfer: pagina are doar „Cere planurile și detaliile” și telefon | rol Financiar → Magazin → Conturi bancare (introducere + aprobare) |
| **Termeni de vânzare aprobați** (anulare, retur/restituire, garanție, predare) — există doar o ciornă nevalidată juridic | Nu se acceptă transfer | Magazin → Termeni și condiții, după validare juridică |
| **Tarife de transport / descărcare** | Niciun cost de transport pe site; fiecare cerere se cotează de mână | — (sau Magazin → Zone de livrare + „Livrare: cost pe zone”) |
| **Garanție** | Pagina nu menționează garanția | Fișa de prezentare, după document |
| **Prețul de după lansare** | După 10 contracte: „Necesită ofertă”, fără preț | fila „Prețuri” |
| **Fișa tehnică detaliată** (grosimi, izolație, tâmplărie, instalații, încălzire, consumuri, racorduri) | Secțiunile lipsesc de pe pagină; întrebările se rezolvă prin cerere | Fișa de prezentare |
| **Înălțimea și masa la transport** | Pagina nu afișează „Dimensiuni de transport” | Fișa de prezentare |
| **Fotografii confirmate ale produsului livrat** | Imaginile primite par vizualizări: sunt numite „imagini de prezentare”, cu nota că terasa, scările, soba, mobilierul și obiectele sanitare nu fac parte din preț | Media |
| **Traduceri EN/FR/BG** ale fișei și ale termenilor | Pagina există doar în română | Produse de vânzare → limbi |
| **Șablon de proformă** aprobat de contabilitate | Clientul primește „Instrucțiuni de plată”, nu proformă | — |

**Când se deschide comanda cu transfer:** singură, în clipa în care există simultan cont bancar activ și aprobat **în RON**
și termeni aprobați în română (regula de avans și rezervarea sunt deja completate). Un cont doar în EUR nu deschide
comanda: avansul se virează în lei. Nu mai trebuie apăsat nimic. Dacă una dintre ele
dispare, pagina revine singură la cerere.

## Reguli care nu se negociază

1. **Produs separat.** SKU-ul `tiny-house-22` este separat complet de:
   - **Tiny House 23** (`tiny-house-23`, model din catalog) și
   - **Tiny House Caransebeș** (`/tiny-house-caransebes/` pe site-ul actual: kit de automontaj, 22,04 m², 10.970 € + TVA).

   Nu preia de la ele suprafață, preț, imagini, dotări sau texte. Teste: `tests/Feature/Shop/SkuSeparationTest.php`.
2. **Fără IBAN aprobat sau fără preț confirmat nu se acceptă transfer.** Pagina funcționează atunci doar ca informare
   (prezentare, preț dacă este aprobat și public, cerere) — fără coș, fără comandă, fără date de plată.
3. Exemplul „avans 5.000 lei / total 100.000 lei” este **dată de test** (teste automate și seederul local
   `Tiny22LocalDemoSeeder`, care refuză mediul de producție). Nu este prețul produsului.
4. Pagina nu promite locuire imediată, livrare oriunde, lipsa autorizațiilor sau includerea racordărilor și nu folosește
   urgență artificială.


## A. Date de prezentare (necesare și pentru campania informativă)

| # | Punct | Ce trebuie adus | Stare |
|---|---|---|---|
| 1 | **Numele produsului** (`name`) | Denumirea comercială aprobată a casei de 22 m². | ☑ validat — „Tiny House PODREG – 22 m²” |
| 2 | **Nume distinct față de celelalte case mici** (`distinct_name`) | Numele se deosebește clar de „Tiny House Caransebeș” (kit de automontaj, 22,04 m²) și de „Tiny House 23” — de decis de proprietar. | ☑ validat — produs finit, livrat asamblat; separat de kitul Caransebeș și de Tiny House 23 |
| 3 | **Natura celor 22 m²** (`area_nature`) | Suprafață utilă sau construită — conform planului semnat. | ☑ validat — suprafață construită |
| 4 | **Planul** (`plan`) | Plan real, cu cote, al produsului livrat. | ☑ validat — plan 3D cu cote 7,60 × 2,90 m, compartimentare orientativă (nu plan tehnic semnat) |
| 5 | **Dimensiunile de transport** (`transport_dimensions`) | Lungime, lățime, înălțime și masă la transport. | ◐ nefurnizat — există doar 7,60 × 2,90 m; lipsesc înălțimea și masa ⇒ nu apare pe pagină |
| 6 | **Imagini reale** (`images`) | Fotografii ale produsului real (fără randări prezentate ca fotografii), cu drepturi de folosire. | ☑ validat cu rezervă — 6 imagini de la proprietar, prezentate ca „imagini de prezentare” |
| 7 | **Dotări** (`equipment`) | Lista exactă a ceea ce vine cu casa. | ☑ validat — lista din ofertă; obiectele sanitare nu sunt incluse |
| 8 | **Izolație** (`insulation`) | Alcătuirea pereților, pardoselii și acoperișului. | ◐ nefurnizat — doar „izolată pentru utilizare pe tot parcursul anului”; lipsește alcătuirea |
| 9 | **Încălzire** (`heating`) | Soluția de încălzire livrată sau pregătită. | ☐ nefurnizat — soba din imagini nu este declarată inclusă |
| 10 | **Mobilier** (`furniture`) | Ce mobilier este inclus și ce nu. | ☐ nefurnizat — mobilierul din imagini nu este declarat inclus |
| 11 | **Consumuri validate** (`consumption`) | Consumuri măsurate sau calculate, cu sursă. | ☐ nefurnizat |
| 12 | **Cerințe de racordare validate** (`connections`) | Apă, curent, evacuare: ce pregătește clientul. | ◐ nefurnizat — doar „spațiul destinat băii este pregătit pentru instalare” |

## B. Date comerciale (necesare pentru comanda cu transfer)

| # | Punct | Ce trebuie adus | Stare |
|---|---|---|---|
| 13 | **Garanție** (`warranty`) | Durată și condiții, conform documentelor. | ☐ nefurnizat ⇒ pagina nu menționează garanția |
| 14 | **Zone de livrare** (`zones`) | Țări/zone deservite, definite în „Zone de livrare”. | ☑ validat — fără zone: transport calculat separat, în funcție de locație |
| 15 | **Costuri de transport, macara și montaj** (`costs`) | Costuri pe zonă sau „necesită cotare”. | ☑ validat — „necesită cotare” pentru fiecare locație; fără tarif automat |
| 16 | **Capacitate** (`capacity`) | Câte unități pot fi livrate și în ce ritm. | ☑ validat — 2 bucăți pe stoc; la comandă în 25 de zile |
| 17 | **Disponibilitate** (`availability`) | Stocul curent și termenul primei etape. | ☑ validat — stoc 2 / la comandă, termen de execuție 25 de zile |
| 18 | **Preț** (`price`) | Preț aprobat, cu valabilitate. | ☑ validat — 14.000 EUR + TVA, primele 10 contracte; prețul de după lansare lipsește |
| 19 | **Tratament fiscal** (`tax`) | TVA inclus/exclus și cota aplicabilă, confirmate de contabilitate. | ☑ validat — fără TVA („+ TVA”), cota din setări |
| 20 | **Avans** (`deposit`) | Regula de avans (fix/procentual/integral) și termenul de rezervare. | ⚙ completat — avans fix 5.000 RON, fără termen de rezervare (decizie proprietar 2026-12-31); verificat automat |
| 21 | **Condiții** (`terms`) | Termeni și condiții de vânzare, versiune aprobată. | ⚙ verificat automat — doar ciornă; blochează transferul până la aprobare |
| 22 | **Beneficiar** (`beneficiary`) | Denumirea exactă a beneficiarului plății. | ⚙ verificat automat — se introduce odată cu contul bancar în RON |
| 23 | **IBAN** (`iban`) | Cont bancar activ, aprobat, în moneda de plată. | ⚙ verificat automat — NEFURNIZAT; fără cont aprobat în RON nu se acceptă transfer |

## C. Condiții de sistem verificate automat la activare

Pe lângă punctele validate de mai sus, „Activează vânzarea” este refuzată dacă lipsește oricare dintre:

| Condiție | Unde se configurează |
|---|---|
| Preț aprobat, valabil, fără valoare ambiguă | Magazin → Produse de vânzare → Tiny 22 → fila „Prețuri” (aprobare: `pricing.approve`) |
| TVA explicit (inclus sau exclus cu cotă) | același preț |
| Regulă de avans (fix / procent / doar integral), avans mai mic decât totalul | Produse de vânzare → „Plată” |
| Termen de rezervare (ore) sau „Fără termen de rezervare” bifat explicit | Produse de vânzare → „Plată” |
| Stoc confirmat ≥ 1 **sau** „la comandă” activ, cu termen de execuție | Produse de vânzare → „Stoc și capacitate” |
| Preț de lansare încă disponibil (dacă există limită de contracte) | Produse de vânzare → „Preț de lansare limitat” |
| Cont bancar activ și aprobat **în moneda de plată** | Magazin → Conturi bancare (rol financiar, parolă reconfirmată) |
| Termeni și condiții aprobați, în limba paginii | Magazin → Termeni și condiții |
| Regulă de curs aprobată și valabilă — **numai** dacă prețul și plata sunt în monede diferite | Magazin → Reguli de curs |

Dacă o condiție dispare după activare (cont dezactivat, preț expirat, stoc 0 fără „la comandă”, contracte de lansare
epuizate, punct invalidat), pagina revine singură la modul informativ; comenzile deja plasate nu se schimbă.

## D. Decizii rămase la proprietar

- [x] Numele comercial, natura celor 22 m², prețul de lansare și condiția „primele 10 contracte”, stocul și termenul de execuție.
- [x] Avansul: 5.000 RON, fără termen de rezervare.
- [ ] Beneficiarul, banca și IBAN-ul contului în RON (rol Financiar).
- [ ] Termenii de vânzare (inclusiv când și cum se achită restul după avans, și ce se întâmplă cu avansul la renunțare): anulare, restituire, livrare, garanție, răspunderi — validați juridic, apoi aprobați.
- [ ] Prețul de după cele 10 contracte.
- [ ] Garanția și fișa tehnică detaliată (izolație, tâmplărie, instalații, încălzire, racorduri, consumuri).
- [ ] Dacă se afișează public câte contracte la preț de lansare au rămas (acum: nu).
- [ ] Fotografii ale produsului construit, când există (acum: imagini de prezentare).
- [ ] Șablonul de proformă aprobat de contabilitate.
- [ ] Traducerile EN/FR/BG ale fișei și ale termenilor.

## E. Pașii pentru deschiderea comenzii cu transfer

1. Financiar: Magazin → Conturi bancare → cont în RON, introdus și aprobat.
2. Magazin → Termeni și condiții: textul validat juridic, aprobat.
3. (Făcut) Produse de vânzare → „Plată”: avans fix 5.000 RON, „Fără termen de rezervare”.
4. Verifică pagina (butonul „Comandă cu transfer bancar” apare singur). Fă o comandă de probă cu cineva din echipă,
   confirm-o din extras și apoi anuleaz-o — o comandă de probă confirmată ar ocupa unul dintre cele 10 contracte.
5. Treci în „Contracte semnate în afara site-ului” orice contract la preț de lansare încheiat prin telefon sau ofertă.
