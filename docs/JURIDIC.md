# Juridic — pagini legale, datele firmei, proformă

Stare: **texte scrise de AI, nevalidate de un jurist** · Actualizat: 2026-12-31 · Decizia #29 din `docs/DECISIONS.md`

Textele de mai jos sunt o bază de lucru onestă, construită pe ce face efectiv aplicația. Nu sunt consultanță juridică. Înainte ca site-ul să primească comenzi cu plată, un jurist trebuie să le citească (o oră ajunge — vezi §5), iar contabilul trebuie să vadă proforma (§7).

## 1. Ce există

| Pagină | Adresă | Sursă |
|---|---|---|
| Termeni și condiții | `/termeni-si-conditii/` | `database/fixtures/legal/termeni-si-conditii.md` |
| Politica de confidențialitate | `/politica-de-confidentialitate/` | `database/fixtures/legal/politica-de-confidentialitate.md` |
| Politica de cookie-uri | `/politica-de-cookie/` | `database/fixtures/legal/politica-de-cookie.md` |

Toate trei sunt publicate doar în română (`published_locales = ['ro']`), cu șablonul `legal`, un singur H1 și linkuri în subsol (meniul `legal`). Nu sunt traduse: o traducere a unui text legal nevalidat ar înmulți riscul.

Datele firmei, perioadele de păstrare și numele cookie-urilor nu sunt scrise în text. Vin din setări și configurare, prin marcaje `[[company.cui]]`, `[[retention.chat_days]]`, `[[session.cookie]]`. Dacă schimbi o setare, rulezi din nou seederul.

## 2. Cum funcționează `LegalPagesSeeder`

`php artisan db:seed --class=LegalPagesSeeder` (este chemat și de `DatabaseSeeder`).

- Idempotent: a doua rulare nu schimbă nimic.
- **Nu suprascrie o pagină editată de un om** în administrare (există o revizie cu utilizator, mai nouă decât ultima aplicare). Afișează un avertisment și trece mai departe.
- Suprascrie o pagină venită din import. **După fiecare `podreg:import:load-snapshot` trebuie rulat din nou**, altfel politicile revin la textul vechi de pe WordPress.
- Ține evidența în setările `legal.seeded.<cod>` (`hash`, `version`, `at`).
- Setează `legal.privacy_url` (dacă e gol) și `legal.privacy_version` (versiunea reținută la fiecare cerere, ca dovadă a textului acceptat).
- Creează o **ciornă** de termeni pentru magazin (`shop_terms`, ro, v1). Comanda online cere o versiune aprobată: cineva cu drept de aprobare trebuie s-o aprobe din Admin → Magazin → Termeni, după validarea juristului. Până atunci, comanda cu transfer rămâne blocată — intenționat.
- Versiunea textelor: constanta `VERSION` (`2026-12-31`). Se schimbă la fiecare modificare de fond.

Pentru a modifica un text: editezi fișierul `.md`, schimbi `VERSION`, rulezi seederul. Sau editezi pagina în administrare, caz în care seederul n-o mai atinge.

## 3. Datele firmei

Completate de `CompanySeeder` (scrie doar cheile goale; nu suprascrie ce ai pus în administrare):

| Setare | Valoare |
|---|---|
| `company.legal_name` | PODREG SRL |
| `company.cui` | 6501442 |
| `company.reg_com` | J1994001132262 |
| `company.euid` | ROONRC.J1994001132262 |
| `company.founded_on` / `founding_year` | 1994-11-30 / 1994 |
| `company.address` | Sat Răstolița nr. 345/B, cod poștal 547480, județul Mureș, România |
| `company.phone` | +40 752 675 675 |
| `company.website` | https://www.podreg.ro |

**De completat** (rămân goale; nimic nu a fost inventat):

| Ce lipsește | Setare | Efect cât lipsește |
|---|---|---|
| E-mail oficial | `company.email` | paginile legale indică doar telefonul și formularul de contact; cererile privind datele personale nu au adresă scrisă |
| Cod de TVA / statutul de plătitor | `company.vat_code` | CUI apare fără „RO”; proforma nu afișează cod de TVA |
| IBAN și bancă | Admin → Magazin → Conturi bancare (aprobat) | nu se acceptă transfer |
| Capital social | `company.share_capital` | lipsește din proformă |
| Reprezentant legal | `company.legal_representative` | de trecut în contracte |
| Conturi sociale | `company.social_urls` | subsolul nu afișează niciun link social |
| Program | `company.schedule` | — |
| Link hartă | `company.map_url` | — |

Site-ul vechi afișa `office@podreg.ro`, telefonul fix `+40 265 532 335` și „RO6501442”. Nu le-am folosit: de confirmat de proprietar.

## 4. Cât de sigure sunt trimiterile legale

Scrise din memorie, fără acces la un text consolidat. „Medie” înseamnă: actul și regula sunt corecte, numărul articolului trebuie verificat.

| Trimitere | Folosită pentru | Încredere |
|---|---|---|
| OUG 34/2014, art. 9 | retragere în 14 zile la contractele la distanță | mare |
| OUG 34/2014, art. 16 lit. c) | excepția pentru produse făcute după specificațiile clientului | mare pe regulă, medie pe literă |
| OUG 34/2014, art. 10 | prelungirea cu 12 luni dacă lipsește informarea | medie |
| OUG 34/2014, art. 13–14 | rambursare în 14 zile, costul returului | medie |
| OUG 34/2014, art. 18 și 20 | livrare în 30 de zile, trecerea riscului | medie |
| OUG 34/2014, art. 3 | excluderea construirii de clădiri noi | medie — **punctul cel mai discutabil** (§5) |
| OUG 140/2021 | garanția legală de conformitate: 2 ani, prezumție 1 an, remediere în 15 zile | mare pe act (a înlocuit Legea 449/2003), medie pe termene |
| Legea 193/2000 | clauze abuzive | mare |
| OG 21/1992 | protecția consumatorilor, informarea despre preț | mare |
| Legea 365/2002 | datele de identificare ale vânzătorului online | mare |
| OG 38/2015 | soluționarea alternativă a litigiilor (SAL) | mare |
| Regulamentul (UE) 2024/3228 | închiderea platformei SOL/ODR la 20 iulie 2025; de aceea nu există link | medie-mare |
| Ordinul ANPC 449/2022 | pictogramele ANPC/SAL/SOL în subsol | **mică** — de verificat dacă și în ce formă mai este obligatoriu |
| GDPR, Legea 190/2018 | prelucrarea datelor, drepturi, ANSPDCP | mare |
| Legea 506/2004 | cookie-uri și consimțământ | mare |
| Legea 82/1991 | păstrarea documentelor contabile | **mică** pe termen (5 sau 10 ani) — de confirmat cu contabilul |
| Cod civil, art. 1351 | forța majoră | mare |
| Cod civil, art. 1544–1546 | arvună (diferită de avans) | medie |
| Cod civil, art. 2517 | prescripția de 3 ani | mare |
| Legea 8/1996 | drepturi de autor asupra planurilor și fotografiilor | mare |
| Regulamentul (UE) 2024/1689, art. 50 | informarea că asistentul este AI | medie pe data aplicării |
| C. proc. civ. art. 113, 126; Roma I art. 6 | instanța și legea aplicabilă consumatorului | medie |
| Directiva (UE) 2023/2673 | „funcția de retragere” (buton) la contractele online, din 19 iunie 2026 | **mică** — de verificat transpunerea în România |
| Legea 10/1995 | calitatea în construcții | nefolosită în text; întrebare pentru jurist |

## 5. Clauzele cu riscul cel mai mare

1. **Dreptul de retragere.** Textul spune că o casă făcută la comandă intră la excepție, iar un produs finit din stoc (Tiny House 22 m²) nu. Tiny House cu „soluție de amplasare aleasă” poate fi socotit personalizat sau nu. Mai mult: dacă un consumator returnează o casă livrată, cine plătește transportul înapoi și cât costă? Legea cere ca acest cost să fie comunicat **înainte** de contract, cel puțin estimativ; site-ul nu îl afișează.
2. **Avansul la anulare.** Textul spune că reținem din avans costurile deja făcute. Formulată greșit, clauza poate fi abuzivă (Legea 193/2000). Avansul nu este arvună.
3. **Taxa de studiu nerambursabilă** după începerea studiului: valabilă doar dacă clientul a cerut expres începerea în perioada de retragere.
4. **Garanția legală față de secțiunea „lemnul este un material natural”.** Crăpăturile și variațiile de culoare sunt descrise ca defecte doar dacă afectează structura. Un jurist trebuie să verifice că nu limitează garanția legală.
5. **Limitarea răspunderii** față de clienții profesionali și absența ei față de consumatori — de verificat formularea.
6. **Prețuri „+ TVA” afișate consumatorilor.** OG 21/1992 cere prețul total, cu toate taxele. Coșul arată totalul cu TVA; paginile de model și campania nu.
7. **Comanda prin transfer bancar**: momentul încheierii contractului („la confirmarea încasării”) și rezervarea pe durată limitată.

### Întrebări pentru o oră cu un jurist

1. Tiny House 22 m², vândut online din stoc: se aplică dreptul de retragere? Dacă da, cum formulăm costul returului și cum îl afișăm înainte de comandă?
2. Casele la comandă: excepția „după specificațiile consumatorului” acoperă și un model de catalog cu opțiuni alese? Se aplică excluderea pentru clădiri noi?
3. Clauza de reținere din avans la anulare: este acceptabilă așa cum e scrisă? Ce formulare recomandați?
4. Taxa de studiu: ce acord trebuie să dea clientul ca să nu fie rambursabilă?
5. Kit EXW cu montaj făcut de client: cum delimităm garanția pentru produs de răspunderea pentru montaj? Ce obligații avem din Legea 10/1995?
6. Trebuie afișat prețul cu TVA pe paginile publice dacă vindem și persoanelor fizice?
7. Este obligatoriu butonul de retragere (Directiva 2023/2673) și pictogramele ANPC/SAL?
8. Politica de confidențialitate: temeiurile și termenele de păstrare din tabel sunt apărabile? Avem nevoie de acord de prelucrare cu furnizorul de AI și cu cel de găzduire?
9. Contractul scris: ce prevalează între ofertă, termenii de pe site și contract?
10. Vânzări în Bulgaria sau Franța: ce se schimbă?

## 6. Ce nu se potrivește încă între texte și aplicație (pentru lead)

Constatări; nu le-am modificat, fiindcă țin de alte module.

1. **Bannerul de cookie-uri nu are link către politică** — `resources/views/components/layouts/public.blade.php`.
2. **Varianta A/B a campaniei** (`podreg_t22_variant`, localStorage) se setează fără acord, iar evenimentele campaniei pleacă spre server indiferent de consimțământ — `public/shop-assets/campaign.js`. Politica o declară deschis; corect ar fi după acord sau fără identificator persistent.
3. **Ștergerea automată este oprită implicit** (`OPS_RETENTION_ENABLED=false`, `privacy.retention.enabled`). Politica promite termene de păstrare: adevărate doar după pornire.
4. **Nu există dezabonare**; politica spune „scrie-ne sau sună-ne”. Suficient cât timp nu se trimite marketing.
5. **`podreg_utm`** este citit de `CartService`, dar nu îl setează nimeni; nu apare în politică.
6. **Pagina de comandă** afișează textul termenilor (`TermsVersion`), fără link către `/termeni-si-conditii/`.
7. Subsolul nu afișează linkuri sociale; `company.social_urls` ajunge doar în JSON-LD (`sameAs`) și este gol.

## 7. Proforma

- Șablon: `resources/views/pdf/proforma.blade.php`. Titlu „Factură proforma”, cu mențiunea vizibilă **„Acest document nu este document fiscal și nu ține loc de factură.”**
- **Nu este legat de nicio rută.** Comutatorul `proforma_enabled` de pe produs rămâne oprit și blocat în administrare. Aplicația nu emite facturi fiscale.
- Primește: `$order` (cu `price_snapshot` și `bank_snapshot`), `$number`, `$issuedAt`, `$dueAt`. Vânzătorul vine din `CompanyProfile`; codul de TVA, EUID și capitalul social apar doar dacă sunt completate. Caseta de plată apare doar dacă există IBAN în instantaneul comenzii.
- Un test (`tests/Feature/Legal/LegalPagesTest.php`) verifică mențiunea, lipsa cuvântului „factură fiscală” ca titlu și că PDF-ul se generează.

**Ce trebuie să verifice contabilul:**

1. Dacă firma vrea proformă deloc sau ajung instrucțiunile de plată existente.
2. Seria și numerotarea (propus: serie `PF`, numerotare proprie, separată de facturi).
3. Cota de TVA aplicată și dacă se afișează; codul de TVA al vânzătorului (`company.vat_code`).
4. Moneda: prețurile sunt în EUR. Se cere și echivalentul în lei? La ce curs (BNR din ziua emiterii)?
5. Mențiunile obligatorii pe care le dorește (capital social, bancă, termen de plată).
6. Formularea „nu este document fiscal”.
7. Când și cine emite factura fiscală de avans după încasare (în afara aplicației).

**Ce trebuie adăugat în modulul Shop pentru activare** (nu am editat Shop):

1. O rută și o metodă în controllerul comenzii, protejate ca instrucțiunile de plată, care randează `ShopPdf::render('pdf.proforma', [...], 'Factură proforma')`.
2. Numărul: `Reference::next('proforma', 'PF')`, o singură dată pe comandă; numărul și data se salvează pe comandă (migrare nouă: `proforma_number`, `proforma_issued_at`).
3. Condiția: toate produsele din comandă au `proforma_enabled`, există cont bancar aprobat și comanda nu este anulată.
4. Deblocarea comutatorului din `SkuResource` pentru rolul Financiar, cu jurnal de audit.
5. Un test care verifică refuzul când comutatorul este oprit.

## 8. Teste

`php artisan test --filter=LegalPagesTest` — 11 teste: seederul firmei (idempotent, fără „RO”, lista de completat), subsol fără linkuri sociale, cele trei pagini (200, un H1, datele firmei, niciun tarif pe m², nicio sumă inventată), date citite din setări, politicile corespund codului (cookie-uri, termene), linkuri, idempotență, protecția editărilor făcute de un om, preluarea paginii importate și refacerea după reîncărcarea instantaneului, ciorna de termeni a magazinului, proforma informativă și oprită.
