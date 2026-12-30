# Copy revizuit — propuneri pe pagini și microcopy

Stare: propunere pentru validare · Actualizat: 2026-12-30

Sursa datelor: citire directă (GET) a celor 44 de URL-uri din `database/fixtures/legacy/URL-uri-Podreg.csv` pe 2026-12-30, plus paginile legale și sitemap-ul. Varianta structurată: `database/fixtures/content/copy-proposals.json`.
**Nimic din acest document nu înlocuiește originalul.** Originalul rămâne arhivat de import; fiecare propunere trece prin comparație înainte/după și aprobare umană (mandat §3.4, §8).

## De confirmat cu proprietarul

1. **Trei produse „tiny” care se pot confunda:** Tiny House Caransebeș (kit, 22,04 m² construiți, 10.970 € + TVA — deja pe prima pagină), Tiny House 23 / Cabana Poiana Sărată (kit, 23 m², 11.700 € fără TVA) și produsul nou de campanie, Tiny House 22 m² (casă gata de livrare). Care este relația dintre ele și ce nume poartă fiecare?
2. „Tiny House 23” și „Cabana Poiana Sărată” sunt același produs?
3. Toate prețurile scrise cu virgulă (44,875 · 41,293 · 47,017 · 14,245 · 10,058 · 13,158 · 3,199 € · 5,339 € · 11,737 / 7,468 / 7,789 / 6,719 lei): valoarea exactă, moneda, TVA, valabilitatea.
4. Natura suprafețelor: 114 m² la Poiana Mărului (amprenta este 10,00 × 8,40 m), 173,54 m² la Les Thuiles („pe două niveluri”), 92 m² la Poșaga, 63,25 m² la Măguri-Răcătău, 14 m² la căsuța de grădină. Suprafața utilă lipsește peste tot, cu excepția Comandău, Fuste și Tiny House Caransebeș.
5. „Peste 30 de ani” / „peste 32 de ani” / „din 1994” și „peste 400 de proiecte”: ce formulare rămâne și pe ce se sprijină.
6. Numele „Cabana Disney”: dreptul de a folosi marca în numele unui produs.
7. Numele modelelor cu grafii multiple: Apuseni-Zakopane / Măguri-Răcătău; Pont de Fosse / Pont de Fossé / Pont-du-Fossé; La Chaup / la Choup; Fancel / Fâncel; Saint Denis.
8. Localizarea lucrărilor din Franța (departament, an, beneficiar, acord de publicare) — necesare pentru studiile de caz FR.
9. „Garanție 15 ani” (lemn tratat, Solovăstru), „surse gestionate durabil”, „perete de 150 mm ≈ 50–70 cm de zidărie”, „tehnologia CNC”: documentele care le susțin.
10. Politica de 500–1.000 RON pentru studiul tehnico-financiar și deducerea din avans.
11. Programul de lucru, timpul de răspuns promis, dacă atelierul primește vizite.
12. Ce înseamnă „proiectare” în oferta PODREG (execuție structură din lemn vs. arhitectură/autorizare).
13. Foișor grătar Poiana Mărului: 5,339 € „cu livrare și montaj” pentru 32 m² — cifra pare prea mică față de restul; preț istoric sau ofertă curentă?

## 1. Anomalii care se repetă pe tot site-ul

| Tip | Ce am găsit | Unde |
|---|---|---|
| Destinație greșită | „Politica de cookie” din subsol → `/casute-de-lemn/` (pagina `/politica-de-cookie/` există, 200) | toate paginile |
| Linkuri rupte | „Look Here” → `/contact-us/` (404); `/get-a-quote/` (404) | antet/șablon |
| Engleză în RO | „Have a Project?”, „Let’s Talk”, „Get in touch”, „Where to Find Us?”, „Want to Stock Up?”, „Go to Shop”, „Hello”, „Scroll Down”, „Contacts”, „All rights reserved”, „Skip to content” | toate paginile |
| Date de șablon | `info@website.com`; icoane Twitter/Dribbble | antet/subsol |
| Română în EN | titlu, meta description și blocul Tiny House Caransebeș în română pe `/en/` | `/en/` |
| Traduceri automate de toponime | „Mărului Meadow”, „Hunting observer”, „Zefirului Teracce” | meniul EN |
| Eroare de șablon | `0{{total_slide_count}}` afișat ca text | `/casute-de-lemn/` |
| Prețuri scrise diferit | „56.960 EUR, fără TVA”, „58.970 Euro + TVA”, „44,875 Euro”, „3,199€”, „10.970 € + TVA”, „11,737 lei” | fișele de model |
| Același pachet, patru nume | „regim de automontaj, EXW Răstolița”, „furnitură KIT”, „kit la sediul firmei”, „livrare fără montaj la sediul firmei” | fișele de model |
| Cifre care nu se potrivesc | Comandău 58 m² „utili” (categorie) vs. 51,25 (pagină); Solovăstru 23 vs. 22,40 m²; Disney 35 vs. 33 m²; Poiana Mărului 7,52×7,84 (categorie) vs. 10,00×8,40 (pagină) | categorii vs. fișe |
| Text duplicat | paragraful „a nu se confunda cu… timber frame” pe ≥ 6 pagini; același text pe 3 scări; Carcassonne ≈ Saissac | modele vechi, scări |
| Structură | 0, 2 sau 9+ titluri H1 pe pagină; meta description generată automat; titluri de 56–90 de caractere cu sufixul „PODREG \| CASE DE LEMN \| CABANE \| FOISOARE” | toate |
| Diacritice | pagini întregi fără diacritice lângă pagini cu diacritice | modele vechi, foișoare, contact |
| Cifre neverificate | „peste 32 de ani”, „peste 400 de proiecte”, „Cel mai vizualizat produs”, „cele mai competitive prețuri”, „garanție 15 ani” | diverse |
| „Ofertă specială” | apare fără termen sau preț de referință | Valea Doftanei, Disney |

Ce e bine făcut și se păstrează: delimitarea „lemn masiv ≠ timber frame”; listele de excluderi de pe paginile noi (Valea Doftanei, Cassine, Disney, Tiny House Caransebeș, Comandău); mențiunea „fotografiile ilustrează configurația realizată pentru beneficiar”; onestitatea paginii „Despre noi” („o casă din lemn nu este un tratament medical”).

## 2. Reguli de redactare propuse

- **Un singur nume pentru pachet:** „kit de automontaj, ridicat din Răstolița (EXW)”. Prima apariție pe pagină explică: „EXW = preiei marfa de la atelierul nostru; transportul îl organizezi tu sau ți-l calculăm separat.”
- **Formularea de kit** — „Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.” — se pune **numai** la pachetele de kit. Nu se pune la: foișorul cu livrare și montaj incluse, scări, lucrări de portofoliu fără preț, cabana pe cadre de lemn (acolo pachetul e doar furnitura din lemn), Tiny House 22 m² finit.
- **Suprafețe:** întotdeauna cu felul lor — „m² construiți (la sol)”, „m² utili”, „m² desfășurați”, „terasă: m²”. Dacă nu știm, scriem „suprafața utilă: în curs de confirmare”, nu o deducem.
- **Prețuri:** „de la 56.960 EUR fără TVA”, cu punct la mii, monedă în litere, regimul de TVA lângă sumă. Nicio sumă fără bază („pentru ce”) și fără excluderi la vedere.
- **Lemn masiv vs. structură pe cadre:** păstrăm distincția tehnică; nu spunem „timber frame” despre casele din grindă masivă și nici invers. Cabana pe piloni rămâne etichetată separat.
- **Fără:** superlative nedovedite, „ofertă specială”, „premium”, „lux”, emoji în titluri, semne de exclamare multiple.
- **Portofoliu ≠ stoc:** pe lucrări scriem „lucrare executată în …, anul …”, nu „disponibil”.

## 3. Microcopy

Textele de mai jos sunt chei RO pentru `lang/*.json` (lead-ul le integrează). Variantele EN/FR/BG se fac după dicționarul din `docs/DICTIONAR-TEHNIC.md`, cu revizie nativă.

### 3.1 Primul ecran — cele două decizii

| Element | Text |
|---|---|
| Titlu (test) | Case din lemn masiv, făcute în Răstolița. |
| Subtitlu | Alege un proiect pe care îl adaptăm terenului tău sau vezi ce presupune livrarea unei case de 22 m². |
| Subtitlu, cât timp produsul de 22 m² e în draft | Alege un proiect pe care îl adaptăm terenului tău sau trimite-ne schița ta. |
| Card 1 — titlu | Vreau o casă pe proiectul meu |
| Card 1 — text | Pornești de la un model sau de la schița ta. Vezi pe loc o estimare, apoi primești analiza tehnică și devizul. |
| Card 1 — buton | Explorează casele |
| Card 2 — titlu | Am teren și caut o casă gata de livrare |
| Card 2 — text | Casa de 22 m²: ce primești, ce pregătești tu și cât costă până la tine. |
| Card 2 — buton | Vezi Tiny House 22 m² |
| Link secundar | Căsuțe de grădină, scări, terase, foișoare → Vezi tot catalogul |
| Etichetă stadiu livrare (pe carduri) | Kit de automontaj · Lucrare executată · Casă gata de livrare · La comandă |
| Notă sub carduri de portofoliu | Lucrare executată. Nu este un produs în stoc. |

### 3.2 Explicația „kit vs. cost complet” (apare înaintea întrebărilor despre buget)

> **Ce înseamnă prețul pe care îl vezi**
> Prețul „de la” este pentru **kit**: elementele din lemn, prelucrate și premontate în atelier, pe care le preiei din Răstolița.
> **Nu cuprinde:** transportul, montajul pe teren, fundația, învelitoarea, tâmplăria exterioară, instalațiile, proiectul și autorizația — dacă fișa modelului nu spune altfel.
> Costul casei terminate depinde de aceste lucrări și de terenul tău. Nu îl putem estima de aici; ți-l putem detalia în deviz pentru partea pe care o facem noi.

| Element | Text |
|---|---|
| Titlu scurt (mobil) | Preț de kit, nu de casă la cheie |
| Link | Ce include kitul la acest model |
| Înaintea câmpului de buget | Ca să-ți recomandăm ceva potrivit, spune-ne ce buget ai în vedere **pentru kit** (fără transport, montaj, fundație, instalații). Dacă nu știi încă, alege „Încă nu știu” — primești răspuns oricum. |
| Opțiuni buget | Încă nu știu · sub … · între … și … · peste … (praguri și monedă: DE CONFIRMAT) |

### 3.3 Configurator inline (pe pagina modelului)

| Element | Text |
|---|---|
| Buton deschidere | Vezi devizul rapid |
| Titlu panou | Deviz orientativ — {model} |
| Rezumat permanent | {model} · {suprafață} m² construiți · {pachet} |
| Secțiune incluse | Inclus în pachet |
| Secțiune opționale | Opționale alese |
| Secțiune de cotat | Necesită ofertă |
| Linie unică, fără defalcare | Pachet {pachet} — {sumă} |
| Total | Total orientativ: {sumă} {monedă} {regim TVA} |
| Regim TVA | fără TVA · cu TVA inclus · regim TVA în curs de confirmare |
| Notă sub total | Deviz orientativ, calculat acum. Nu este ofertă și nu cuprinde transportul și montajul pe teren. |
| Când s-a schimbat prețul | Prețul acestui model s-a actualizat de când ai deschis pagina. Verifică noul total înainte să trimiți. — [Am văzut, continuă] |
| Butoane | Trimite-mi devizul · Vreau să modific proiectul |
| Mod „doar e-mail” | Pentru acest model trimitem devizul pe e-mail. Lasă-ne adresa și îl primești după ce îl verifică un coleg. |
| Opțiune incompatibilă | Nu se poate combina cu {opțiune}. |
| Preț „de la” | de la {sumă} |

### 3.4 „Necesită ofertă”

| Element | Text |
|---|---|
| Etichetă | Necesită ofertă |
| Explicație (tooltip / sub linie) | Pentru această parte nu avem un preț fix. Depinde de proiectul și de terenul tău, așa că o calculăm separat. |
| Modificare structurală | Ai schimbat structura casei. Partea cunoscută rămâne afișată; pentru rest îți pregătim o ofertă. |
| Total parțial | Parte cunoscută: {sumă}. Mai sunt {n} elemente care necesită ofertă — totalul final va fi mai mare. |
| Buton | Cere oferta pentru configurația mea |
| Terasă fără regulă de preț | Terasă opțională de {x} m² — necesită ofertă. |

### 3.5 Formulare

| Câmp | Etichetă | Ajutor / validare |
|---|---|---|
| Mesaj liber | Ce ai vrea să schimbi sau să afli? | Opțional. |
| Nume | Nume și prenume | „Scrie numele tău.” |
| Canal preferat | Cum preferi să te contactăm? | Telefon · E-mail · WhatsApp |
| Telefon | Telefon | „Scrie un număr de telefon, cu prefixul țării dacă nu ești în România.” |
| E-mail | E-mail | „Adresa pare incompletă. Verifică partea de după @.” |
| Localitate, țară | Unde este terenul? | Localitate și țară. Ne ajută la transport. |
| Stadiu | În ce stadiu ești? | Am teren și proiect · Am teren, nu am proiect · Am o schiță sau o idee · Vreau consultanță completă · Deocamdată mă informez |
| Suprafață | Suprafață dorită (m²) | „Alege între 10 și 300 m².” |
| Termen | Când ai vrea să începi? | În mai puțin de 3 luni · 3–12 luni · Peste un an · Încă nu știu |
| Acces și utilități | Ce știi despre teren? | Acces pentru camion: da / nu / nu știu · Curent · Apă |
| Atașament | Atașează schița sau planul (opțional) | PDF, JPG sau PNG, cel mult {n} MB. Fișierul îl vede doar echipa PODREG. |
| Informare date | — | Folosim datele tale ca să răspundem la această cerere. Detalii în [politica de confidențialitate]. |
| Acord marketing (separat, nebifat) | Vreau să primesc și noutăți de la PODREG. | Opțional. Răspunsul la cerere nu depinde de această bifă. |
| Buton | Trimite cererea | În timpul trimiterii: „Se trimite…” (buton dezactivat) |

### 3.6 Confirmări (fără a pretinde livrarea e-mailului)

| Situație | Text |
|---|---|
| Cerere salvată | **Am înregistrat cererea ta.** Referința este **{referință}**. Păstreaz-o: ne ajută să te găsim repede. |
| Urmează | Îți trimitem o confirmare la {email}. Dacă nu ajunge în câteva minute, verifică în Spam sau sună-ne la {telefon} și spune referința. |
| Fără e-mail furnizat | Te sunăm la {telefon}. |
| Estimare „doar e-mail” | Am înregistrat cererea. Estimarea pleacă pe e-mail la {email}. Dacă nu o găsești, sună-ne și spune referința {referință}. |
| Cerere repetată (dublu click) | Cererea ta este deja înregistrată cu referința {referință}. Nu trebuie să o trimiți din nou. |
| Comandă plasată | **Comanda {număr} este înregistrată și așteaptă plata.** Rezervarea este valabilă până la {dată, oră}. Mai jos găsești datele pentru transfer. |
| „Am făcut transferul” | Am primit dovada. Comanda este **în verificare**. Plata se confirmă după ce apare în extrasul bancar; te anunțăm atunci. |
| Cerere logistică | Am trimis cererea de confirmare a livrării. Coșul tău rămâne salvat; primești un link ca să continui după ce avem costul. |

De evitat: „E-mailul a fost trimis”, „Plata a fost primită” (înainte de verificare), „Felicitări!”.

### 3.7 Erori

| Situație | Text |
|---|---|
| Câmp obligatoriu | Completează {câmp}. |
| Rezumat erori (sus) | Mai sunt {n} câmpuri de corectat. Restul datelor au rămas completate. |
| Fișier prea mare | Fișierul are peste {n} MB. Alege unul mai mic sau trimite-l pe e-mail după ce primești referința. |
| Tip de fișier | Putem primi doar PDF, JPG sau PNG. |
| Server / rețea | Nu am putut salva cererea. Datele tale au rămas în formular. Încearcă din nou sau sună-ne la {telefon}. |
| Prea multe încercări | Ai trimis mai multe cereri la rând. Mai încearcă peste câteva minute sau sună-ne. |
| Sesiune expirată | Pagina a stat deschisă prea mult. Reîncarc-o; ce ai completat se păstrează. |
| Calcul blocat (preț ambiguu) | Pentru acest model verificăm prețul. Îți trimitem devizul pe e-mail după confirmare. |
| Stoc epuizat la checkout | Între timp, ultima unitate a fost rezervată de altcineva. Poți lăsa datele și te anunțăm dacă se eliberează. |
| Rezervare expirată | Rezervarea a expirat la {dată, oră}. Dacă ai făcut deja transferul, scrie-ne: verificăm disponibilitatea. |
| 404 | Pagina aceasta nu mai există. [Vezi casele] · [Vezi tot catalogul] · [Contact] |
| Asistent indisponibil | Asistentul nu răspunde acum. Ne poți scrie prin [formularul de contact] sau la {telefon}. |

### 3.8 Banner cookies

> **Cookie-uri**
> Folosim cookie-uri necesare pentru funcționarea site-ului. Cu acordul tău, folosim și cookie-uri de măsurare (ca să știm ce pagini ajută) și de marketing (ca să măsurăm reclamele).
> [Accept toate] [Doar cele necesare] [Aleg eu]

| Element | Text |
|---|---|
| Categorie 1 | Necesare — mereu active |
| Categorie 2 | Măsurare (Google Analytics) |
| Categorie 3 | Marketing (Meta) |
| Salvare | Salvează alegerea |
| Link subsol | Setări cookie-uri · Politica de cookie-uri (→ `/politica-de-cookie/`, nu `/casute-de-lemn/`) |

„Accept toate” și „Doar cele necesare” au aceeași mărime și aceeași vizibilitate. Textul juridic final îl validează specialistul GDPR.

### 3.9 Stări goale

| Loc | Text |
|---|---|
| Căutare fără rezultate | Nu am găsit nimic pentru „{termen}”. Încearcă un cuvânt mai general sau [vezi tot catalogul]. |
| Filtru fără rezultate | Niciun model nu se potrivește cu filtrele alese. [Șterge filtrele] |
| Favorite | Nu ai salvat încă niciun model. Apasă pe ♡ la un model ca să-l regăsești aici. Lista se păstrează doar pe acest dispozitiv. |
| Comparație | Adaugă două sau trei modele ca să le compari. |
| Coș gol | Coșul este gol. [Vezi Tiny House 22 m²] |
| Model fără preț public | Pentru acest model nu afișăm un preț. [Cere devizul] |
| Fără recenzii | Încă nu avem recenzii publicate pentru acest model. |
| Tiny 22 înainte de activare | Pregătim fișa completă a casei de 22 m². [Anunță-mă când este gata] |
| Limbă nepublicată | Pagina aceasta nu este încă disponibilă în {limbă}. [Vezi versiunea în română] |
| Verificare livrare, zonă necunoscută | Pentru {localitate} nu avem un cost de livrare calculat. [Cere confirmarea livrării] — răspundem cu costul și cu ce trebuie pregătit. |

### 3.10 Campanie (pop-up / card)

| Element | Text |
|---|---|
| Titlu | Ai terenul? Vezi cum ajunge casa de 22 m² la tine. |
| Text | Ce vine cu casa, ce pregătești tu și ce confirmăm împreună. |
| Buton | Vezi casa de 22 m² |
| Închidere | Închide (aria-label: „Închide anunțul”) |

Fără cronometre, „ultimele bucăți”, „doar azi”.

## 4. Propuneri pe pagini (inventarul de 44 de URL-uri)

Fiecare „text propus” este un început de pagină (primele 2–4 propoziții), nu pagina întreagă. Prețurile citate în meta description sunt cele afișate azi pe site și se publică doar după reconfirmare.

### 0. /

- **Sursă:** https://podreg.ro/ · **Tip:** acasă
- **Intenție:** Vizitator nou care vrea să afle repede ce face PODREG și pe unde să o ia.
- **Întrebarea principală:** Construiți case pe proiectul meu sau aveți ceva gata de livrat?
- **Dovada disponibilă:** Atelier propriu în Răstolița (Mureș), firmă din 1994 (J1994…), galerie de lucrări în România și Franța, tur video Poiana Mărului.
- **Obiecția:** „Nu știu cât costă și nu vreau să sun doar ca să aflu un ordin de mărime.”
- **H1 propus:** Case din lemn masiv, făcute în Răstolița.
- **Text propus:** Alege un proiect pe care îl adaptăm terenului tău sau vezi ce presupune livrarea unei case de 22 m². Producem grinzile, le premontăm în atelier și îți spunem din start ce intră în preț și ce nu.
- **CTA:** Explorează casele · Vezi Tiny House 22 m² (al doilea buton rămâne ascuns până la activarea produsului)
- **Meta title (49):** Case din lemn masiv, făcute în Răstolița | PODREG
- **Meta description (132):** Case și cabane din lemn masiv, produse în atelierul din Răstolița, Mureș. Vezi modelele, prețul kitului și ce se calculează separat.
- **Observații editoriale:**
  - 9+ titluri H1 pe aceeași pagină; trebuie unul singur.
  - Mesaje contradictorii în primul ecran: „proiecte realizate la nivel național” vs. „clienți din toată Europa”.
  - Engleză rămasă în interfața RO (șablon de temă): „Have a Project?”, „Let’s Talk”, „Get in touch”, „Where to Find Us?”, „Want to Stock Up?”, „Go to Shop”, „Look Here”, „Hello”, „Scroll Down”, „Contacts”, „All rights reserved”.
  - Adresă de e-mail de șablon vizibilă: info@website.com.
  - Subsol: „Politica de cookie” trimite la /casute-de-lemn/ (pagina /politica-de-cookie/ există și răspunde 200).
  - Subsol/antet: „Look Here” → /contact-us/ (404); „Go to Shop” → /shop/ (pagină de șablon); /get-a-quote/ (404).
  - Linkuri către politica de confidențialitate fără bară finală și pe www (redirecționări inutile).
  - Meta description generată automat din text („Experienta de peste 30 de ANICine suntem?…”); titlu cu majuscule și 67 de caractere.
  - „Cel mai vizualizat produs” — afirmație fără sursă.
  - Textul „două condiții cumulative” (teren + schiță) descurajează vizitatorii aflați la început; mandatul cere un ordin de mărime fără apel.
  - Icoane sociale Twitter/Dribbble din șablon — de verificat dacă există conturi reale.
- **De confirmat:** Anul de referință și formularea experienței („din 1994” este verificabil; „peste 30/32 de ani” se schimbă anual). · Numărul de proiecte („peste 400”). · Țările în care s-a livrat efectiv, cu lucrări nominalizabile. · Fotografia de hero (arhitectură + detaliu de îmbinare) și drepturile asupra ei. · Conturile sociale reale.

### 1. /cabane-case-lemn/

- **Sursă:** https://podreg.ro/cabane-case-lemn/ · **Tip:** categorie
- **Intenție:** Compară modele de case și cabane ca mărime, stil și ordin de preț.
- **Întrebarea principală:** Ce modele aveți și de la ce preț pornește fiecare?
- **Dovada disponibilă:** 12 modele cu suprafețe și secțiuni de grindă; lucrări localizate în România și Franța.
- **Obiecția:** „Prețurile sunt pentru casa gata sau doar pentru lemn?”
- **H1 propus:** Case și cabane din lemn masiv
- **Text propus:** Fiecare model de aici a fost construit cel puțin o dată. Prețurile „de la” sunt pentru kitul din lemn, ridicat din Răstolița; transportul, montajul, fundația și instalațiile se calculează separat. Poți porni de la un model sau de la schița ta.
- **CTA:** Vezi devizul rapid (pe fiecare card) · Încarcă schița ta
- **Meta title (58):** Case și cabane din lemn masiv – modele și prețuri | PODREG
- **Meta description (139):** Modele de case și cabane din lemn masiv, cu suprafețe, secțiuni de grindă și preț de pornire pentru kit. Adaptăm orice model terenului tău.
- **Observații editoriale:**
  - Mai multe H1; cardul Enchastrayes și cardul Poșaga nu au numele modelului în titlu („Cabana”).
  - Descrierea Poiana Mărului din categorie („amprentă 7,52×7,84 m”, dublaj cu vată bazaltică) contrazice pagina modelului (10,00×8,40 m) — textul pare copiat de la Ibănești.
  - Cabana Comandău: „58 m² utili” în categorie, dar pagina modelului indică 57,75 m² construiți și 51,25 m² utili.
  - Les Thuiles: 173 m² aici, 173,54 m² pe pagină; Pont de Fosse: 81 m² aici, 81,86 m² pe pagină.
  - Paragraful „după intrare, intrăm în spațiul de zi…” apare identic la Les Thuiles, Carcassonne și Saissac.
  - Text fără diacritice amestecat cu text cu diacritice.
- **De confirmat:** Ordinea modelelor și care sunt disponibile efectiv pentru comandă în 2027. · Dacă toate prețurile „de la” sunt în aceeași bază (kit, fără TVA, EXW Răstolița).

### 2. /cabane-case-lemn/poiana-marului/

- **Sursă:** https://podreg.ro/cabane-case-lemn/poiana-marului/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 56.960 EUR fără TVA
- **Intenție:** Evaluează modelul Poiana Mărului: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Tur video al cabanei; exemplar construit vizitabil; fișă: 114 m², grinzi 100 × 200 mm, tălpi de stejar.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Poiana Mărului – 114 m², lemn masiv
- **Text propus:** Parter și mezanin, două dormitoare, living deschis până sub acoperiș. Pereți din grinzi masive de 100 × 200 mm, îmbinate în coadă de rândunică. Un exemplar construit poate fi văzut în Poiana Mărului (Caraș-Severin), cu acordul proprietarului. Terasa acoperită de 30 m² este opțională și se ofertează separat. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (55):** Cabana Poiana Mărului, 114 m² – kit lemn masiv | PODREG
- **Meta description (137):** Cabană din lemn masiv, 114 m² construiți, parter și mezanin. Kit de automontaj de la 56.960 EUR fără TVA, EXW Răstolița. Vezi ce include.
- **Observații editoriale:**
  - Două H1 (titlu + „CABANA POIANA MĂRULUI”).
  - „114 m² construiți” nu se regăsește în amprenta de 10,00 × 8,40 m (84 m²) + mezanin ≈ 27 m²: de precizat dacă 114 m² este suprafață desfășurată.
  - Învelitoarea nu este inclusă în configurația de automontaj — informația e îngropată în text; trebuie adusă lângă preț.
  - Formulările „peste 32 de ani” și „peste 400 de proiecte” sunt neverificate (firma e înființată în 1994 conform datelor din subsol).
  - „printre puținii meșteri autohtoni care păstrează această tehnică” — afirmație comparativă fără dovadă.
  - Meta description începe cu „Tur virtual…” și conține URL-ul fișierului video.
  - Test de regresie din mandat: nu se afișează 42.750 EUR (formula generică); terasa nu se taxează fără regulă.
- **De confirmat:** Natura celor 114 m² (construită la sol / desfășurată) și suprafața utilă. · Valabilitatea prețului 56.960 EUR și cota de TVA. · Acordul proprietarului pentru menționarea vizitelor. · Prețul terasei de 30 m² (acum: fără regulă ⇒ „Necesită ofertă”).

### 3. /cabane-case-lemn/cabana-valea-doftanei/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-valea-doftanei/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 58.970 Euro + TVA
- **Intenție:** Evaluează modelul Valea Doftanei: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Lucrare executată, fotografii cu ferma aparentă; fișă: 103,25 m², grinzi 150 × 200 mm.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Valea Doftanei – 103 m² la sol, cu mezanin
- **Text propus:** Trei dormitoare cu băi proprii, living înalt și o fermă structurală aparentă din grinzi de 350 × 200 mm. Pereți exteriori din grinzi masive de 150 × 200 mm. Mezaninul de aproximativ 66 m² a fost adăugat la cererea proprietarilor. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (51):** Cabana Valea Doftanei, 103 m² – lemn masiv | PODREG
- **Meta description (133):** Casă din lemn masiv cu fermă aparentă, 103,25 m² la sol și mezanin de circa 66 m². Vezi ce include kitul și ce se calculează separat.
- **Observații editoriale:**
  - Două H1 identice.
  - „Ofertă specială pentru livrare în kit” — nu există un termen sau un preț de referință; de eliminat „specială”.
  - Comparația „perete de 150 mm ≈ 50–70 cm de zidărie” nu are sursă tehnică.
  - „aproximativ două luni de activitate” este durata lucrării executate, nu un termen promis — de formulat ca atare.
  - Lista de excluderi (transport, montaj, fundație, proiectare, autorizare, tâmplărie exterioară, învelitoare, instalații) e corectă și trebuie afișată lângă preț.
  - Denumiri diferite ale aceluiași pachet pe site: „furnitură KIT”, „regim de automontaj”, „kit la sediul firmei”.
- **De confirmat:** Dacă mezaninul de 66 m² intră în prețul de 58.970 EUR. · Sursa tehnică pentru afirmația despre rezistența termică. · Valabilitatea prețului.

### 4. /cabane-case-lemn/cabana-apuseni-zakopane/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-apuseni-zakopane/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 38.375 Euro fără TVA
- **Intenție:** Evaluează modelul Apuseni–Zakopane (Măguri-Răcătău): mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 63,25 m² construiți, parter și etaj; balcon 6,20 m²; terasă 8,17 m²; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Măguri-Răcătău – 63 m², stil Zakopane
- **Text propus:** Cabană de munte construită în zona Măguri-Răcătău (Cluj), pe parter și etaj, din grinzi masive de rășinoase de 150 × 200 mm. Are balcon de 6,20 m² și terasă acoperită de 8,17 m². Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (50):** Cabana Măguri-Răcătău, 63 m² – lemn masiv | PODREG
- **Meta description (131):** Cabană de munte din lemn masiv, 63,25 m² construiți, parter și etaj, în stil Zakopane. Preț de pornire pentru kit și ce nu include.
- **Observații editoriale:**
  - Nume inconsecvent: meniul și URL-ul spun „Apuseni-Zakopane”, pagina spune „Măguri-Răcătău”. De ales un singur nume (slug-ul rămâne).
  - „surse gestionate durabil” — fără certificare numită (FSC/PEFC nu sunt menționate); nu se transformă în certificare.
  - Dacă 63,25 m² este amprenta la sol sau suma nivelurilor nu reiese din text.
  - Titlu cu spațiere greșită: „Apuseni- Zakopane”.
- **De confirmat:** Numele comercial al modelului. · Documentele de trasabilitate a lemnului pe care se poate sprijini textul. · Natura celor 63,25 m².

### 5. /cabane-case-lemn/cabana-enchastrayes/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-enchastrayes/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 19.525 EUR fără TVA
- **Intenție:** Evaluează modelul Enchastrayes: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Lucrare în Franța (de datat); fișă: 38,73 m².
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Enchastrayes – 39 m², model compact
- **Text propus:** Cabană compactă din lemn masiv, gândită de un arhitect pentru un complex de cabane din Alpii Francezi. Două dormitoare, baie și zonă de zi deschisă pe 38,73 m² construiți. Terasa acoperită de 16,67 m² este opțională. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (52):** Cabana Enchastrayes, 39 m² – kit lemn masiv | PODREG
- **Meta description (135):** Cabană compactă din lemn masiv, 38,73 m² construiți, proiectată pentru Alpii Francezi. Vezi prețul kitului și ce se calculează separat.
- **Observații editoriale:**
  - Două H1.
  - Localizare de verificat: categoria spune „Hautes Alpes”; comuna Enchastrayes ține, din câte știm, de Alpes-de-Haute-Provence — de validat înainte de versiunea FR.
  - Formulările „peste 32 de ani” și „peste 400 de proiecte” sunt neverificate (firma e înființată în 1994 conform datelor din subsol).
  - „complex de 4 cabane” — an și beneficiar nemenționate; pentru studiul de caz FR e nevoie de date.
- **De confirmat:** Departamentul, anul și numărul de cabane livrate la Enchastrayes. · Acordul beneficiarului pentru studiu de caz.

### 6. /cabane-case-lemn/cabana-ibanesti/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-ibanesti/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 28.950 EUR fără TVA
- **Intenție:** Evaluează modelul Ibănești: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Proiect datat (2004–2005, Pont-du-Fossé); tur video; fișă: 58,95 m².
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Ibănești – 59 m², două dormitoare
- **Text propus:** Două dormitoare, baie și zonă de zi deschisă pe o amprentă de 7,52 × 7,84 m. Modelul pornește de la cele cinci cabane realizate în 2004–2005 pentru proiectul „Les Chalets du Soleil”, la Pont-du-Fossé, în Alpii Francezi. Se poate face și cu mezanin. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (52):** Cabana Ibănești, 59 m² – kit din lemn masiv | PODREG
- **Meta description (129):** Cabană din lemn masiv cu două dormitoare, 58,95 m² construiți. Model derivat din cabanele livrate în Alpii Francezi în 2004–2005.
- **Observații editoriale:**
  - Două H1.
  - Preț prezent pe pagină (28.950 EUR), dar absent din inventarul CSV.
  - Tur video („Tur virtual”) — este un clip, nu un tur 360°; de numit „tur video”.
  - Formulările „peste 32 de ani” și „peste 400 de proiecte” sunt neverificate (firma e înființată în 1994 conform datelor din subsol).
  - Categoria spune „construite mai multe variante în România și Franța” — fără număr; nu se cuantifică.
- **De confirmat:** Confirmarea datelor 2004–2005 și a celor cinci cabane. · Prețul variantei cu mezanin (altfel „Necesită ofertă”).

### 7. /cabane-case-lemn/cabana-les-thuiles/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-les-thuiles/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 87.281 EUR fără TVA
- **Intenție:** Evaluează modelul Les Thuiles: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Lucrare în Franța (Les Thuiles, lângă Barcelonnette); fișă: 173,54 m².
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Les Thuiles – 173 m² pe două niveluri
- **Text propus:** Reședință de munte pe două niveluri: trei camere, două băi, birou, atelier și living cu gol peste parter. Garajul și terasa (61,50 m²) se ofertează suplimentar. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (53):** Cabana Les Thuiles, 173 m² – casă lemn masiv | PODREG
- **Meta description (129):** Casă din lemn masiv pe două niveluri, 173,54 m², construită lângă Barcelonnette. Preț de pornire pentru kit și ce nu este inclus.
- **Observații editoriale:**
  - Două H1.
  - „Suprafață construită de 173,54 m², distribuită pe două niveluri” — aceasta este suprafață desfășurată, nu construită la sol.
  - Preț prezent pe pagină (87.281 EUR), absent din CSV.
  - Formulările „peste 32 de ani” și „peste 400 de proiecte” sunt neverificate (firma e înființată în 1994 conform datelor din subsol).
  - Paragraf identic cu Carcassonne și Saissac în cardul de categorie.
- **De confirmat:** Amprenta la sol și suprafața utilă. · Dacă garajul și terasa au preț sau rămân „Necesită ofertă”. · Anul lucrării și acordul pentru studiu de caz FR.

### 8. /cabane-case-lemn/cabana-pont-de-fosse/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-pont-de-fosse/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 40.931 EUR fără TVA
- **Intenție:** Evaluează modelul Pont-du-Fossé: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Proiect realizat pentru Hautes-Alpes; fișă: 81,86 m².
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Pont-du-Fossé – 82 m², cu mezanin
- **Text propus:** Cabană de familie concepută pentru Hautes-Alpes, Franța: dormitor, cameră de zi cu bucătărie deschisă și mezanin de aproximativ 40 m². Grinzi dublu profilate de 100 × 200 mm, îmbinate în coadă de rândunică. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (49):** Cabana Pont-du-Fossé, 82 m² – lemn masiv | PODREG
- **Meta description (125):** Cabană din lemn masiv, 81,86 m² construiți și mezanin de circa 40 m², concepută pentru Alpii Francezi. Vezi ce include kitul.
- **Observații editoriale:**
  - Trei grafii ale aceluiași loc: „Pont de Fosse” (URL, meniu), „Pont de Fossé” (titlu), „Pont-du-Fossé” (text). Toponimul folosit în textul despre Ibănești este „Pont-du-Fossé”.
  - Două H1.
  - Preț prezent pe pagină (40.931 EUR), absent din CSV.
  - Ușile interioare sunt „Eco Euro Doors” (produs de la terți) — de spus clar că nu sunt producție proprie.
  - „prețuri directe de producător” — formulare acceptabilă, fără „cele mai mici”.
  - Formulările „peste 32 de ani” și „peste 400 de proiecte” sunt neverificate (firma e înființată în 1994 conform datelor din subsol).
- **De confirmat:** Grafia oficială a numelui de model. · Dacă ușile interioare intră în kit.

### 9. /cabane-case-lemn/cabana-posaga/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-posaga/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 34.970 Euro fără TVA
- **Intenție:** Evaluează modelul Poșaga: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 92 m² (parter, etaj, mezanin); fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Poșaga – 92 m², inspirată de casele moțești
- **Text propus:** Reinterpretare a casei moțești din Apuseni: acoperiș înalt, pridvor și grinzi de rășinoase de 150 × 200 mm. Învelitoarea din paie din fotografii și montajul ei nu fac parte din kit. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (54):** Cabana Poșaga, 92 m² – casă moțească din lemn | PODREG
- **Meta description (130):** Cabană din lemn masiv inspirată de casele moțești, 92 m², parter, etaj și mezanin. Vezi prețul kitului și ce rămâne în sarcina ta.
- **Observații editoriale:**
  - „92 m² suprafață construită, distribuiți pe parter, etaj și mezanin” — de clarificat: construită la sol sau desfășurată.
  - Fotografiile arată materiale și dotări care nu sunt în kit; pagina o spune corect, dar târziu.
  - Cardul de categorie nu are numele modelului.
- **De confirmat:** Natura celor 92 m². · Acordul beneficiarului pentru fotografii.

### 10. /cabana-comandau/

- **Sursă:** https://podreg.ro/cabana-comandau/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 23.856 euro fără TVA
- **Intenție:** Evaluează modelul Comandău: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă completă: suprafață construită și utilă, uși de 45 mm, termoizolație de 250 mm recomandată.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Comandău – 58 m² pe un nivel
- **Text propus:** Două dormitoare, living, bucătărie, baie și grup sanitar pe un singur nivel: 57,75 m² construiți, 51,25 m² utili. Terasa acoperită de 16,50 m² este opțională și nu intră în prețul afișat. Învelitoarea și termoizolația tavanului sunt furnizate de beneficiar. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (52):** Cabana Comandău, 58 m² – kit din lemn masiv | PODREG
- **Meta description (120):** Cabană din lemn masiv pe un nivel: 57,75 m² construiți, 51,25 m² utili, două dormitoare. Vezi ce include kitul și ce nu.
- **Observații editoriale:**
  - Pagina nu are H1.
  - Singurul model de casă cu URL la rădăcină (nu sub /cabane-case-lemn/) — URL-ul se păstrează.
  - Singura pagină care dă și suprafața utilă — bun model pentru celelalte fișe.
  - Categoria afișează greșit „58 m² utili”.
  - Text foarte lung (peste 14.000 de caractere) cu repetiții; „luxul autentic” nu spune nimic concret.
  - Mențiunea „Nu este vorba despre o certificare a cabanei” e corectă și trebuie păstrată.
- **De confirmat:** Dacă montajul învelitorii de către PODREG presupune contract de montaj separat (așa reiese).

### 11. /cabane-case-lemn/cabana-saint-denis/

- **Sursă:** https://podreg.ro/cabane-case-lemn/cabana-saint-denis/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 44,875 Euro (separator ambiguu)
- **Intenție:** Evaluează modelul Saint-Denis: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 120,12 m² construiți; terasă acoperită 47,32 m²; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Saint-Denis – 120 m² pe două niveluri
- **Text propus:** Cabană pe două niveluri, cu living înalt, bucătărie deschisă, trei camere, o baie și două WC-uri. Terasa acoperită are 47,32 m². Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (48):** Cabana Saint-Denis, 120 m² – lemn masiv | PODREG
- **Meta description (119):** Cabană din lemn masiv pe două niveluri, 120,12 m², cu trei camere și living înalt. Cere devizul pentru configurația ta.
- **Observații editoriale:**
  - Preț scris „44,875 Euro”: virgula e folosită ca separator de mii, spre deosebire de „56.960”. Valoare ambiguă ⇒ calcul automat blocat până la confirmare.
  - Text fără diacritice („Cabana rustica…”).
  - Paragraful „Subliniem faptul că… a nu se confunda cu…” apare identic pe cel puțin șase pagini.
  - Nu reiese dacă terasa de 47,32 m² este inclusă în preț.
  - Nu se spune unde este Saint-Denis (sunt multe localități cu acest nume).
- **De confirmat:** Prețul exact și moneda (44.875 EUR?). · Dacă terasa e inclusă. · Localitatea și anul lucrării.

### 12. /cabane-case-lemn/casa-carcassonne/

- **Sursă:** https://podreg.ro/cabane-case-lemn/casa-carcassonne/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 41,293 Euro (separator ambiguu)
- **Intenție:** Evaluează modelul Carcassonne: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 110,16 m² construiți; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Casa Carcassonne – 110 m², locuință permanentă
- **Text propus:** Casă pe un nivel, gândită ca locuință permanentă: trei dormitoare, cameră de zi cu bucătărie deschisă și fațadă sudică vitrată. Grinzi dublu profilate de 100 × 200 mm. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (55):** Casa Carcassonne, 110 m² – casă din lemn masiv | PODREG
- **Meta description (127):** Casă din lemn masiv pe un nivel, 110,16 m², cu trei dormitoare și fațadă vitrată spre sud. Cere devizul pentru configurația ta.
- **Observații editoriale:**
  - Preț „41,293 Euro” — separator ambiguu; lipsește din CSV (marcat „verificare necesară”).
  - Text aproape identic cu Saissac.
  - „bucătărie și baie integrate” în camera de zi — formulare greșită.
  - Semne „!!!” în text tehnic.
  - „locuință permanentă” — de susținut cu alcătuirea de perete/izolație ofertată; kitul standard (grindă de 100 mm) nu garantează singur asta.
- **De confirmat:** Prețul exact. · Ce alcătuire de perete se ofertează pentru locuire permanentă. · Localitatea și anul lucrării.

### 13. /cabane-case-lemn/casa-din-lemn-saissac/

- **Sursă:** https://podreg.ro/cabane-case-lemn/casa-din-lemn-saissac/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 47,017 Euro (separator ambiguu)
- **Intenție:** Evaluează modelul Saissac: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 125,65 m² construiți, fără verandă; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Casa Saissac – 126 m² pe un nivel, cu verandă
- **Text propus:** Casă pe un nivel cu trei dormitoare, cameră de zi cu bucătărie deschisă și verandă vitrată spre sud. Suprafața de 125,65 m² nu include veranda. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (51):** Casa Saissac, 126 m² – casă din lemn masiv | PODREG
- **Meta description (110):** Casă din lemn masiv pe un nivel, 125,65 m² fără verandă, trei dormitoare. Cere devizul pentru configurația ta.
- **Observații editoriale:**
  - Preț „47,017 Euro” — separator ambiguu.
  - Titlul spune „Casă”, subtitlul „Cabană Saissac”.
  - Text duplicat cu Carcassonne.
  - Suprafața verandei nu este dată.
- **De confirmat:** Prețul exact. · Suprafața verandei și dacă e în preț.

### 14. /casute-de-lemn/

- **Sursă:** https://podreg.ro/casute-de-lemn/ · **Tip:** categorie
- **Intenție:** Caută o construcție mică: căsuță de grădină, cabană turistică sub 40 m², tiny house.
- **Întrebarea principală:** Care e diferența dintre o căsuță de grădină, un kit de cabană și o casă gata de livrare?
- **Dovada disponibilă:** Nouă modele între 6 și 38 m², cu prețuri de kit; lucrări pentru turism în Franța.
- **Obiecția:** „Pot locui în ea tot anul?”
- **H1 propus:** Căsuțe și cabane din lemn sub 40 m²
- **Text propus:** Aici găsești trei lucruri diferite: căsuțe de grădină din lemn profilat, cabane mici din lemn masiv livrate în kit și, separat, casa de 22 m² gata de livrare. Pe fiecare card scrie ce fel de livrare este. O fotografie din portofoliu nu înseamnă produs în stoc.
- **CTA:** Vezi modelele · Compară kit și casă finită
- **Meta title (44):** Căsuțe și cabane din lemn sub 40 m² | PODREG
- **Meta description (134):** Căsuțe de grădină și cabane mici din lemn masiv, între 6 și 38 m². Vezi pe fiecare model ce include kitul și ce se calculează separat.
- **Observații editoriale:**
  - Eroare de șablon vizibilă: „0{{total_slide_count}}” lângă fiecare slide.
  - „la Choup” în slider vs. „La Chaup” în rest.
  - Mai multe H1.
  - Meniul numește categoria „TINY HOUSE”, pagina „Cabane sub 40 m2”, titlul „Casute de lemn”.
  - Cardul Tiny House 23 promite „locuire permanentă”, pagina produsului condiționează asta de termoizolație.
  - Observatorul de vânătoare este încadrat la căsuțe.
- **De confirmat:** Numele categoriei. · Dacă Tiny House 22 m² (produs nou) apare aici sau doar pe pagina de campanie.

### 15. /casute-de-lemn/cabana-din-lemn-masiv-model-cahute/

- **Sursă:** https://podreg.ro/casute-de-lemn/cabana-din-lemn-masiv-model-cahute/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 14,245 Euro (separator ambiguu)
- **Intenție:** Evaluează modelul Cahute: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 38 m² construiți; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Cahute – 38 m², cu mezanin
- **Text propus:** Cabană pentru închiriere, cu mezanin: baie și zonă de zi cu pat dublu la parter, dormitor pentru copii sus. Varianta standard are grinzi masive de 100 × 200 mm. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (53):** Cabana Cahute, 38 m² cu mezanin – lemn masiv | PODREG
- **Meta description (134):** Cabană turistică din lemn masiv, 38 m², cu mezanin, pentru patru persoane. Vezi ce include kitul și opțiunea cu izolație suplimentară.
- **Observații editoriale:**
  - Preț „14,245 Euro” — separator ambiguu.
  - Asterisc la „Suprafata construita*” fără notă.
  - Dublajul interior e numit „timberframe”; corect: dublaj pe structură de lemn cu izolație (peretele rămâne din grindă masivă).
  - Fără diacritice.
  - „Concept inovator” — fără conținut; de înlocuit cu faptele.
- **De confirmat:** Prețul exact. · Dacă 38 m² include mezaninul.

### 16. /casute-de-lemn/cabana-din-lemn-masiv-model-cassine/

- **Sursă:** https://podreg.ro/casute-de-lemn/cabana-din-lemn-masiv-model-cassine/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 14.970 Euro + TVA
- **Intenție:** Evaluează modelul Cassine: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Lucrare pentru turism în Franța; fișă: 32,10 m²; învelitoare inclusă.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Cassine – 32 m², plan octogonal
- **Text propus:** Cabană octogonală din lemn masiv, cu cameră de zi, pat dublu și baie. A fost construită pentru un complex hotelier din sudul Franței, pe structură înălțată, cu pasarelă de acces. Învelitoarea metalică este livrată de PODREG; susținerea și pasarela se stabilesc pentru fiecare teren. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (55):** Cabana Cassine, 32 m², octogonală – lemn masiv | PODREG
- **Meta description (131):** Cabană octogonală din lemn masiv, 32,10 m², construită pentru un complex hotelier din Franța. Vezi prețul kitului și ce nu include.
- **Observații editoriale:**
  - Două H1 identice; titlul „Informații utile” apare de două ori.
  - Preț prezent pe pagină (14.970 Euro + TVA), absent din CSV.
  - Text de peste 14.000 de caractere, cu multă atmosferă și puține date.
  - „complexului hotelier construit de noi” — de precizat ce a construit PODREG (cabanele) și ce nu.
  - Aici învelitoarea ESTE inclusă, spre deosebire de majoritatea kiturilor — de afișat explicit.
- **De confirmat:** Numele și anul proiectului hotelier, acordul de menționare. · Dacă terasa de 8 m² e în preț.

### 17. /casute-de-lemn/cabana-din-lemn-masiv-model-fuste/

- **Sursă:** https://podreg.ro/casute-de-lemn/cabana-din-lemn-masiv-model-fuste/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 10,058 Euro (separator ambiguu)
- **Intenție:** Evaluează modelul Fuste: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 27,07 m² construiți fără terasă; 22,80 m² utili; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Fuste – 27 m² construiți, 22,80 m² utili
- **Text propus:** Cameră autonomă pentru turism, până la patru persoane: o încăpere cu pat dublu, una cu două paturi suprapuse, baie și terasă. 27,07 m² construiți, 22,80 m² utili. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (52):** Cabana Fuste, 27 m² – cabană turistică lemn | PODREG
- **Meta description (120):** Cabană din lemn masiv pentru turism: 27,07 m² construiți, 22,80 m² utili, până la patru persoane. Vezi ce include kitul.
- **Observații editoriale:**
  - Preț „10,058 Euro” — separator ambiguu.
  - Suprafața terasei nu e dată.
  - 22,80 m² utili — nu se confundă cu Tiny House 22 m² (produs nou) și nici cu Tiny House Caransebeș (22,04 m² construiți).
  - Formula „livrare fără montaj la sediul firmei” = același lucru cu EXW Răstolița; de unificat.
  - Fără diacritice.
- **De confirmat:** Prețul exact. · Suprafața terasei.

### 18. /casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/

- **Sursă:** https://podreg.ro/casute-de-lemn/cabana-din-lemn-masiv-model-la-chaup/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 13,158 Euro (separator ambiguu)
- **Intenție:** Evaluează modelul La Chaup: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 35,10 m² construiți; terasă opțională 16,67 m²; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana La Chaup – 35 m², două dormitoare
- **Text propus:** Cabană pentru patru persoane, desenată de un arhitect francez: zonă de zi cu bucătărie, două dormitoare, baie și WC pe 35,10 m². Terasa acoperită de 16,67 m² este opțională. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (52):** Cabana La Chaup, 35 m² – kit din lemn masiv | PODREG
- **Meta description (113):** Cabană din lemn masiv cu două dormitoare, 35,10 m² construiți. Vezi ce include kitul și ce se calculează separat.
- **Observații editoriale:**
  - Preț „13,158 Euro” — separator ambiguu și fără „pornind de la”, spre deosebire de celelalte modele.
  - Absent ca preț din CSV („verificare necesară”).
  - Grafie „la Choup” în slider.
  - Aceeași terasă de 16,67 m² ca la Enchastrayes — de verificat dacă e aceeași piesă sau o copiere.
- **De confirmat:** Prețul exact și dacă este fix sau „de la”. · Grafia numelui.

### 19. /casute-de-lemn/cabana-disney/

- **Sursă:** https://podreg.ro/casute-de-lemn/cabana-disney/ · **Tip:** model · **Pachet:** furnitură din lemn pentru structură pe cadre, EXW Răstolița · **Preț afișat acum pe site (de reconfirmat):** 11.970 Euro + TVA
- **Intenție:** Evaluează modelul Disney – Escape Adventure: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Proiect internațional pentru turism (de datat); fișă: C24, 45 × 150 mm.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabană pe piloni, 35 m² – structură pe cadre de lemn
- **Text propus:** Spre deosebire de celelalte modele PODREG, această cabană are structură pe cadre din lemn C24 (montanți de 45 × 150 mm), nu pereți din grindă masivă. A fost gândită pentru amplasare la circa patru metri deasupra solului, dar se poate monta și pe platformă de beton. Primești structura și elementele din lemn; termoizolația, plăcile OSB, membranele, tâmplăria, învelitoarea și substructura nu sunt incluse. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (53):** Cabană pe piloni, 35 m² – structură din lemn | PODREG
- **Meta description (134):** Cabană turistică de 35 m² pe structură din lemn C24, gândită pentru amplasare pe piloni. Vezi ce cuprinde furnitura din lemn și ce nu.
- **Observații editoriale:**
  - Numele „Disney” este marcă înregistrată a unui terț; folosirea lui în numele unui produs trebuie validată juridic. Propunem un nume descriptiv până la confirmare (slug-ul rămâne).
  - Singurul model declarat „Timber Frame” — trebuie păstrat separat de casele din lemn masiv, exact cum cere mandatul (nu se etichetează toate la fel).
  - Inconsecvență: „suprafață construită de 35 m²” și titlul de secțiune „confort în 33 m²”.
  - „Ofertă specială” fără termen.
  - Text de aproape 13.000 de caractere.
  - Formularea standard de kit NU se aplică identic aici: pachetul e doar furnitura din lemn, fără materialele de închidere.
- **De confirmat:** Dreptul de a folosi numele „Disney” și de a menționa beneficiarul. · Suprafața corectă (33 sau 35 m²). · Anul și locul lucrării.

### 20. /tiny-house-caransebes/

- **Sursă:** https://podreg.ro/tiny-house-caransebes/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 10.970 € + TVA
- **Intenție:** Evaluează modelul Tiny House Caransebeș: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă completă (suprafață construită și utilă, dimensiuni, listă „ce primești”, excluderi).
- **Obiecția:** „E casa de 22 m² din reclamă? De ce acolo e alt preț?”
- **H1 propus:** Tiny House Caransebeș – kit din lemn masiv, 22 m²
- **Text propus:** Kit de cabană din lemn masiv: pereți exteriori de 150 mm, pereți interiori, structura acoperișului, tâmplărie exterioară din PVC și învelitoare metalică. 22,04 m² construiți, aproximativ 18,70 m² utili. Se așază pe o fundație fixă pe care o pregătești tu. Acesta este un kit, nu casa de 22 m² gata de livrare. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (54):** Tiny House Caransebeș, 22 m² – kit lemn masiv | PODREG
- **Meta description (144):** Kit de cabană din lemn masiv, 22,04 m² construiți, cu tâmplărie și învelitoare incluse. Fundația, transportul și montajul se calculează separat.
- **Observații editoriale:**
  - RISC MAJOR DE CONFUZIE: există deja pe site un „Tiny House” de 22 m² (kit, 10.970 € + TVA), promovat pe prima pagină ca „Cel mai vizualizat produs”. Produsul nou de campanie „Tiny House 22 m²” (casă gata de livrare) are aceeași suprafață în nume. Fără nume și etichete distincte, vizitatorul va compara prețul kitului cu al casei finite.
  - Nu este în CSV-ul din mandat ca model distinct de testat, dar este în inventar (id 20) — datele lui NU alimentează SKU-ul nou.
  - Pagina are deja structura bună: „Ce primești pentru…”, excluderi, mențiunea că fotografiile pot diferi de configurația standard.
  - Telefon scris altfel decât în rest („0752 675 675”).
  - „Construim din 1994. Peste 30 de ani…” — formulare consecventă cu data înființării.
  - Meta/titlu: „Tiny house – Caransebeș”.
- **De confirmat:** Relația dintre Tiny House Caransebeș (kit) și produsul nou Tiny House 22 m²: același corp de casă livrat finit sau produs diferit? · Numele comercial al produsului nou, ca să nu se suprapună. · Dacă pagina Caransebeș rămâne „cel mai vizualizat produs” pe prima pagină în timpul campaniei.

### 21. /casute-de-lemn/casuta-de-gradina-din-lemn-profilat/

- **Sursă:** https://podreg.ro/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 4.100 Euro + TVA
- **Intenție:** Evaluează modelul Căsuță de grădină: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 14 m² suprafață totală, cu terasă inclusă; pereți de 40 mm; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Căsuță de grădină din lemn profilat – 14 m²
- **Text propus:** Căsuță din lemn de rășinoase profilat, cu pereți de 40 mm și terasă acoperită cu balustradă. Elementele vin tăiate și numerotate. Acoperișul este pregătit pentru învelitoare, care nu este inclusă. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (48):** Căsuță de grădină din lemn, 14 m² – kit | PODREG
- **Meta description (127):** Căsuță de grădină din lemn profilat de 40 mm, 14 m² cu terasă acoperită. Kit cu elemente tăiate și numerotate, 4.100 EUR + TVA.
- **Observații editoriale:**
  - „Suprafață totală: 14 m²” — de precizat cât e interior și cât e terasă.
  - Test de regresie din mandat: 14 m², kit 4.100 EUR + TVA; nu alimentează SKU-ul nou.
  - Perete de 40 mm = lemn profilat, nu „lemn masiv” în sensul caselor (100–150 mm); termenii nu se amestecă.
  - „kit complet” — nu e complet (lipsește învelitoarea); de scris „kit”.
- **De confirmat:** Împărțirea celor 14 m². · Valabilitatea prețului.

### 22. /tiny-house-23/

- **Sursă:** https://podreg.ro/tiny-house-23/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 11.700 Euro fără TVA
- **Intenție:** Evaluează modelul Tiny House 23 / Cabana Poiana Sărată: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 23 m² construiți; suprafața utilă „se determină conform planului”; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Cabana Poiana Sărată – 23 m², kit din lemn masiv
- **Text propus:** Cabană mică din lemn masiv de rășinoase, cu îmbinări în coadă de rândunică și terasă acoperită conform configurației ofertate. 23 m² construiți. Pentru folosire tot anul, termoizolația se stabilește prin proiect și ofertă. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (53):** Cabana Poiana Sărată, 23 m² – kit lemn masiv | PODREG
- **Meta description (122):** Cabană din lemn masiv de 23 m² construiți, livrată în kit. Conținutul kitului, terasa și montajul se stabilesc prin deviz.
- **Observații editoriale:**
  - Două nume pentru aceeași pagină: „Tiny House 23” (meniu, titlu, URL) și „Cabana Poiana Sărată” (tot textul). Mandatul cere să nu se presupună că sunt același produs — de confirmat.
  - Pagina nu are H1.
  - Suprafața utilă lipsește (pagina o spune deschis).
  - Cardul din categorie promite „locuire permanentă”; pagina o condiționează.
  - Test de regresie: 23 m², de la 11.700 EUR fără TVA; NU alimentează SKU-ul Tiny House 22 m².
  - Nu se dau grosimea peretelui și dimensiunile exterioare.
- **De confirmat:** Dacă „Tiny House 23” și „Cabana Poiana Sărată” sunt același produs. · Suprafața utilă, dimensiunile, grosimea peretelui. · Dacă terasa este în prețul de 11.700 EUR.

### 23. /casute-de-lemn/observator-vanatoare-fancel/

- **Sursă:** https://podreg.ro/casute-de-lemn/observator-vanatoare-fancel/ · **Tip:** model · **Pachet:** kit automontaj, EXW Răstolița (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 3,199€ (separator ambiguu)
- **Intenție:** Evaluează modelul Observator Fâncel: mărime, compartimentare, ce primește și cât costă.
- **Întrebarea principală:** Ce primesc pentru prețul afișat și ce mai am de plătit până la casa locuibilă?
- **Dovada disponibilă:** Fișă cu 6,25 m² construiți; fotografii ale lucrării executate.
- **Obiecția:** „Prețul pare mic față de o casă la cheie — ce lipsește?”
- **H1 propus:** Observator de vânătoare – 6,25 m², lemn masiv
- **Text propus:** Observator pentru faună din grinzi masive de rășinoase de 100 × 200 mm, cu pardoseală din dușumea de stejar de 40 mm, obloane din lemn și scară din stejar. Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.
- **CTA:** Vezi devizul rapid · Trimite-mi devizul · Vreau să modific proiectul
- **Meta title (53):** Observator de vânătoare din lemn masiv, 6 m² | PODREG
- **Meta description (122):** Observator de vânătoare din lemn masiv, 6,25 m², cu pardoseală și scară din stejar. Cere devizul pentru amplasamentul tău.
- **Observații editoriale:**
  - Preț „3,199€” — separator ambiguu.
  - Grafie „Fancel”, „vanatoare” fără diacritice (de verificat: Fâncel).
  - Pagina enumeră învelitoare Bilka și tâmplărie — de confirmat dacă sunt în preț (la alte kituri nu sunt).
  - Încadrat la căsuțe; e o construcție specială.
- **De confirmat:** Prețul exact. · Ce include prețul. · Grafia localității.

### 24. /scari-interioare-lemn/

- **Sursă:** https://podreg.ro/scari-interioare-lemn/ · **Tip:** categorie
- **Intenție:** Are o casă (în construcție sau existentă) și caută o scară interioară la comandă.
- **Întrebarea principală:** Faceți scara pe măsura casei mele și din ce lemn?
- **Dovada disponibilă:** Cinci lucrări fotografiate; execuție în atelierul propriu; esențe: stejar, frasin, cireș, larice, rășinoase (conform primei pagini).
- **Obiecția:** „Nu văd niciun preț.”
- **H1 propus:** Scări interioare din lemn, la comandă
- **Text propus:** Facem scara după măsurătorile luate la tine acasă, în atelierul nostru din Răstolița. Lucrăm în stejar, frasin sau rășinoase, pe structură nouă sau ca placare a unei scări din beton. Prețul se stabilește după măsurători.
- **CTA:** Cere o ofertă pentru scară
- **Meta title (46):** Scări interioare din lemn, la comandă | PODREG
- **Meta description (126):** Scări interioare din stejar, frasin sau rășinoase, făcute pe măsură în atelierul din Răstolița. Vezi lucrări și cere o ofertă.
- **Observații editoriale:**
  - Titlul paginii: „Scari de interioare”.
  - Trei carduri cu același text.
  - Mai multe H1.
  - Niciun preț și niciun CTA specific.
- **De confirmat:** Zona în care se fac măsurători și montaj de scări. · Dacă se poate afișa un interval orientativ de preț.

### 25. /scari-interioare-de-lemn-model-rastolita/

- **Sursă:** https://podreg.ro/scari-interioare-de-lemn-model-rastolita/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Scară placată cu frasin – Răstolița
- **Text propus:** Scară existentă din beton, placată cu trepte și contratrepte din lemn stratificat de frasin, cu mână curentă simplă.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (43):** Scară placată cu frasin, Răstolița | PODREG
- **Meta description (121):** Scară din beton placată cu trepte și contratrepte din frasin stratificat. Vezi lucrarea și cere o ofertă pentru scara ta.
- **Observații editoriale:**
  - Text identic pe trei pagini (Răstolița, Reghin, Reghin-Bărnuțiu): toate descriu „placarea scării existente din beton… frasin”.
  - Fără H1; „Rastolita” fără diacritice.
  - Descrierea trebuie verificată pe fotografii pentru fiecare dintre cele trei lucrări.
- **De confirmat:** Descrierea reală a acestei lucrări (esență, tip).

### 26. /scari-interioare-de-lemn-model-reghin/

- **Sursă:** https://podreg.ro/scari-interioare-de-lemn-model-reghin/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Scară interioară din lemn – Reghin
- **Text propus:** Scară interioară realizată la comandă pentru o locuință din Reghin. Descrierea tehnică se completează după validarea lucrării.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (42):** Scară interioară din lemn, Reghin | PODREG
- **Meta description (118):** Scară interioară din lemn realizată la comandă în Reghin. Vezi fotografiile lucrării și cere o ofertă pentru scara ta.
- **Observații editoriale:**
  - Text identic pe trei pagini (Răstolița, Reghin, Reghin-Bărnuțiu): toate descriu „placarea scării existente din beton… frasin”.
  - Fără H1; „reghin” cu literă mică în titlu.
- **De confirmat:** Descrierea reală a lucrării.

### 27. /scari-interioare-de-lemn-model-reghin-barnutiu/

- **Sursă:** https://podreg.ro/scari-interioare-de-lemn-model-reghin-barnutiu/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Scară interioară din lemn – Reghin, str. Bărnuțiu
- **Text propus:** Scară interioară realizată la comandă în Reghin. Descrierea tehnică se completează după validarea lucrării.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (51):** Scară interioară din lemn, Reghin Bărnuțiu | PODREG
- **Meta description (118):** Scară interioară din lemn realizată la comandă în Reghin. Vezi fotografiile lucrării și cere o ofertă pentru scara ta.
- **Observații editoriale:**
  - Text identic pe trei pagini (Răstolița, Reghin, Reghin-Bărnuțiu): toate descriu „placarea scării existente din beton… frasin”.
  - Fără H1; „reghin-barnutiu” cu literă mică și fără diacritice.
  - Un nume de stradă poate identifica locuința clientului — de verificat acordul.
- **De confirmat:** Descrierea reală. · Acordul pentru numele străzii.

### 28. /scara-si-riflaje-cluj/

- **Sursă:** https://podreg.ro/scara-si-riflaje-cluj/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Scară din stejar cu riflaje – Cluj
- **Text propus:** Scară interioară din stejar: trepte din lemn lamelar de 40 mm, contratrepte de 21 mm și riflaje verticale din lemn.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (42):** Scară din stejar cu riflaje, Cluj | PODREG
- **Meta description (110):** Scară interioară din stejar, cu trepte de 40 mm și riflaje verticale din lemn. Vezi lucrarea și cere o ofertă.
- **Observații editoriale:**
  - Fără H1.
  - Emoji (✔️) în loc de listă.
  - „aspect premium” — de înlocuit cu fapte.

### 29. /scara-gornesti/

- **Sursă:** https://podreg.ro/scara-gornesti/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Scară din stejar cu depozitare – Gornești
- **Text propus:** Scară din stejar cu trepte lamelare de 40 mm, balustradă și mână curentă din lemn masiv. Spațiul de sub scară a fost închis și transformat în depozitare, cu ușă integrată.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (49):** Scară din stejar cu depozitare, Gornești | PODREG
- **Meta description (111):** Scară interioară din stejar cu spațiu de depozitare dedesubt, făcută pe măsură. Vezi lucrarea și cere o ofertă.
- **Observații editoriale:**
  - Fără H1.
  - Lacul poliuretanic „cu rezistență ridicată la… UV și agenți chimici” — afirmație de produs fără fișă tehnică.
- **De confirmat:** Fișa tehnică a lacului folosit.

### 30. /terase-foisoare/

- **Sursă:** https://podreg.ro/terase-foisoare/ · **Tip:** categorie
- **Intenție:** Vrea un foișor, o terasă acoperită sau un carport în curte.
- **Întrebarea principală:** Cât costă un foișor și ce trebuie să pregătesc eu?
- **Dovada disponibilă:** Șapte lucrări cu dimensiuni; material lemnos produs în atelier.
- **Obiecția:** „Prețul include montajul și acoperișul?”
- **H1 propus:** Terase, foișoare și carporturi din lemn
- **Text propus:** Stâlpii, grinzile și lambriul sunt produse în atelierul nostru. La fiecare lucrare scrie ce cuprinde prețul: de regulă fundația, învelitoarea și vopsirea rămân în sarcina ta, iar transportul și montajul se calculează separat.
- **CTA:** Cere o ofertă pentru foișor sau terasă
- **Meta title (48):** Terase, foișoare și carporturi din lemn | PODREG
- **Meta description (120):** Foișoare, terase acoperite și carporturi din lemn, cu dimensiuni și prețuri de pornire. Vezi ce cuprinde fiecare ofertă.
- **Observații editoriale:**
  - Cardul Solovăstru nu are titlu.
  - „elementi” (greșeală repetată).
  - Prețurile sunt în lei la unele lucrări și în euro la altele.
  - Mai multe H1.
- **De confirmat:** Moneda unică de afișare pentru această categorie.

### 31. /foisor-gradina-medias/

- **Sursă:** https://podreg.ro/foisor-gradina-medias/ · **Tip:** lucrare · **Pachet:** elemente din lemn, fără transport și montaj (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 11,737 lei (separator ambiguu)
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Foișor de grădină 4 × 3 m – Mediaș
- **Text propus:** Foișor de 12 m², cu perete de fundal din lemn de 40 mm, acoperiș în două ape și finisaj din lambriu de 21 mm. Prețul afișat nu cuprinde transportul, montajul, vopsirea și învelitoarea; fundația o pregătești tu.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (42):** Foișor de grădină 4 × 3 m, Mediaș | PODREG
- **Meta description (106):** Foișor de grădină din lemn, 4 × 3 m, cu perete de fundal și acoperiș în două ape. Vezi ce cuprinde prețul.
- **Observații editoriale:**
  - Preț „11,737 lei” — separator ambiguu și monedă diferită de modelele în EUR.
  - Fără H1; fără diacritice.
  - Mult mai scump decât Sălard la aceeași suprafață (12 m²) — de verificat cifra.
- **De confirmat:** Prețul exact și moneda.

### 32. /foisor-gratar-poiana-marului/

- **Sursă:** https://podreg.ro/foisor-gratar-poiana-marului/ · **Tip:** lucrare · **Pachet:** lucrare completă cu livrare și montaj (conform paginii) · **Preț afișat acum pe site (de reconfirmat):** 5,339€ (separator ambiguu)
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Foișor pentru grătar 7,7 × 4,2 m – Poiana Mărului
- **Text propus:** Foișor de 32 m², cu pereți laterali din lambriu de 21 mm și acoperiș în două ape. Are o anexă cu baie (2,7 × 1,5 m) și magazie (1,5 × 1,5 m). Învelitoarea a fost furnizată de beneficiar și montată de noi.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (41):** Foișor pentru grătar 7,7 × 4,2 m | PODREG
- **Meta description (119):** Foișor pentru grătar de 32 m², cu baie și magazie în anexă. Vezi cum a fost realizat și cere o ofertă pentru curtea ta.
- **Observații editoriale:**
  - Preț „5,339€” — separator ambiguu.
  - Singura pagină unde prețul „include materiale + livrare + montaj”; formularea de kit NU se aplică.
  - 5.339 € pentru 32 m² cu livrare și montaj pare neobișnuit de mic față de celelalte foișoare — cifră de verificat înainte de publicare.
  - Anexa e descrisă ca „structură timber-frame” — corect tehnic pentru anexă, nu pentru foișor.
  - Fără H1.
- **De confirmat:** Prețul și ce include. · Dacă e preț istoric al lucrării sau ofertă curentă.

### 33. /foisor-podreg-model-salard/

- **Sursă:** https://podreg.ro/foisor-podreg-model-salard/ · **Tip:** lucrare · **Pachet:** elemente din lemn, fără transport și montaj · **Preț afișat acum pe site (de reconfirmat):** 7,468 lei (separator ambiguu)
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Foișor 3 × 4 m, acoperiș în patru ape – Sălard
- **Text propus:** Foișor de 12 m², cu stâlpi de 100 × 100 mm, acoperiș în patru ape și mână curentă de 40 mm. Prețul afișat nu cuprinde transportul, montajul, vopsirea și învelitoarea; fundația o pregătești tu.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (44):** Foișor 3 × 4 m în patru ape, Sălard | PODREG
- **Meta description (104):** Foișor din lemn de 3 × 4 m, cu acoperiș în patru ape și stâlpi de 100 × 100 mm. Vezi ce cuprinde prețul.
- **Observații editoriale:**
  - Preț „7,468 lei” — separator ambiguu.
  - Fără H1; fără diacritice.
- **De confirmat:** Prețul exact.

### 34. /foisor-podreg-solovastru/

- **Sursă:** https://podreg.ro/foisor-podreg-solovastru/ · **Tip:** lucrare · **Pachet:** elemente din lemn, fără transport și montaj · **Preț afișat acum pe site (de reconfirmat):** 7,789 lei (separator ambiguu)
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Foișor de 22 m² – Solovăstru
- **Text propus:** Foișor cu stâlpi de 150 × 150 mm și finisaj din lambriu de 21 mm. Pardoseala terasei este din rășinoase tratate în autoclavă, de 40 mm, profilată antiderapant. Prețul afișat nu cuprinde transportul, montajul, vopsirea și învelitoarea; fundația o pregătești tu.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (45):** Foișor din lemn de 22 m², Solovăstru | PODREG
- **Meta description (125):** Foișor din lemn de 22,40 m², cu stâlpi de 150 × 150 mm și pardoseală de terasă tratată în autoclavă. Vezi ce cuprinde prețul.
- **Observații editoriale:**
  - Suprafață „23 m2” în text și „22,40 m2” în fișă.
  - Preț „7,789 lei” — separator ambiguu.
  - „garanție 15 ani” pentru lemnul tratat — de susținut cu documentul furnizorului tratamentului; altfel se scoate.
  - „vă garantăm cele mai competitive prețuri” — superlativ nedovedit.
  - „clasa 4 biodegradabilitate” — termenul corect este clasa de utilizare 4.
- **De confirmat:** Prețul exact. · Documentul de garanție pentru lemnul tratat.

### 35. /terasa-budiu/

- **Sursă:** https://podreg.ro/terasa-budiu/ · **Tip:** lucrare · **Pachet:** elemente din lemn, fără transport și montaj · **Preț afișat acum pe site (de reconfirmat):** 6,719 lei (separator ambiguu)
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Terasă acoperită pentru grătar 6,2 × 2,3 m – Budiu
- **Text propus:** Terasă de 14 m², cu deschidere de 6 m fără stâlp intermediar și acoperiș în două ape asimetric. Stâlpi de 100 × 100 mm, grinzi de 240 × 100 mm, lambriu de 21 mm. Prețul afișat nu cuprinde transportul, montajul, vopsirea și învelitoarea; fundația o pregătești tu.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (44):** Terasă acoperită 6,2 × 2,3 m, Budiu | PODREG
- **Meta description (108):** Terasă acoperită din lemn, 14 m², cu deschidere de 6 m fără stâlp. Vezi ce cuprinde prețul și cere o ofertă.
- **Observații editoriale:**
  - Preț „6,719 lei” — separator ambiguu.
  - „cele mai competitive prețuri” — superlativ nedovedit.
  - Fără H1.
- **De confirmat:** Prețul exact.

### 36. /terasa-zefirului/

- **Sursă:** https://podreg.ro/terasa-zefirului/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Terasă acoperită de 70 m²
- **Text propus:** Terasă de 70 m², cu stâlpi de 150 × 150 mm, grinzi de 200 × 150 mm, căpriori de 120 × 80 mm și finisaj interior din lambriu de 21 mm.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (41):** Terasă acoperită din lemn, 70 m² | PODREG
- **Meta description (111):** Terasă acoperită din lemn de 70 m², cu stâlpi de 150 × 150 mm. Vezi lucrarea și cere o ofertă pentru terasa ta.
- **Observații editoriale:**
  - Pagină de un singur rând, fără preț, fără localitate („Zefirului” pare nume de stradă).
  - Fără H1.
- **De confirmat:** Localitatea și dacă numele străzii poate fi publicat.

### 37. /carport-sambata-de-sus/

- **Sursă:** https://podreg.ro/carport-sambata-de-sus/ · **Tip:** lucrare
- **Intenție:** Caută un exemplu apropiat de ce vrea și o cale de a cere preț.
- **Întrebarea principală:** Puteți face ceva asemănător la mine și cât ar costa?
- **Dovada disponibilă:** Fotografii ale lucrării executate.
- **Obiecția:** „Nu știu dacă lucrați și în zona mea.”
- **H1 propus:** Carport din lemn pentru rulotă – Sâmbăta de Sus
- **Text propus:** Carport din lemn masiv cu acoperiș în două ape, dimensionat pentru o rulotă. Dimensiunile și finisajele se adaptează.
- **CTA:** Cere o ofertă asemănătoare
- **Meta title (39):** Carport din lemn pentru rulotă | PODREG
- **Meta description (115):** Carport din lemn masiv pentru rulotă, cu acoperiș în două ape. Vezi lucrarea și cere o ofertă pe dimensiunile tale.
- **Observații editoriale:**
  - Nicio dimensiune, niciun preț.
  - Emoji în loc de listă; „Integrare armonioasă în orice curte” — text de umplutură.
  - Fără H1.
- **De confirmat:** Dimensiunile lucrării.

### 38. /despre-noi/

- **Sursă:** https://podreg.ro/despre-noi/ · **Tip:** instituțională
- **Intenție:** Verifică cine e în spatele firmei înainte de a cere o ofertă.
- **Întrebarea principală:** De când lucrați, unde e atelierul și ce ați construit?
- **Dovada disponibilă:** Firmă înființată în 1994 la Răstolița, a doua generație; experiență în Franța; atelier propriu.
- **Obiecția:** „E o firmă reală, cu atelier, sau un intermediar?”
- **H1 propus:** Despre PODREG: familie, atelier, lemn masiv
- **Text propus:** PODREG a pornit în 1994 la Răstolița, la poalele Călimanilor, ca afacere de familie; azi lucrează a doua generație. În atelierul nostru lemnul trece prin debitare, profilare și premontaj înainte să plece spre șantier. Am construit în România și în Franța.
- **CTA:** Vezi lucrările · Vizitează atelierul (cu programare)
- **Meta title (48):** Despre PODREG – atelier de familie din Răstolița
- **Meta description (139):** Afacere de familie din Răstolița, Mureș, din 1994. Producem și premontăm în atelierul propriu case din lemn masiv pentru România și Franța.
- **Observații editoriale:**
  - Pagina a răspuns o dată cu ecran de verificare anti-bot („One moment, please…”) — importul nu trebuie să arhiveze asemenea ecrane ca pagini.
  - Text bun și onest pe alocuri („o casă din lemn nu este un tratament medical”), dar foarte lung și fără fotografii datate din atelier.
  - „mai mult de 400 de proiecte” — neverificat.
  - „tehnologia CNC” — de confirmat ce utilaje există efectiv.
  - Biserica de lemn „Sf. Nicolae” (c. 1812) — fapt extern, de citat cu sursă.
  - „în inima Transilvaniei” apare de trei ori.
- **De confirmat:** Numărul de proiecte. · Utilajele (CNC) și fotografiile din atelier. · Numele membrilor familiei care pot apărea ca autori/persoane de contact. · Dacă atelierul poate fi vizitat.

### 39. /proces/

- **Sursă:** https://podreg.ro/proces/ · **Tip:** proces
- **Intenție:** Are un proiect propriu și vrea să știe pașii și costul până la contract.
- **Întrebarea principală:** Cum ajung de la schiță la un deviz ferm și cât mă costă analiza?
- **Dovada disponibilă:** Proces în pași; tarif de analiză 500–1.000 RON, deductibil din avans la semnare.
- **Obiecția:** „De ce să plătesc pentru o ofertă?”
- **H1 propus:** De la schiță la contract: cum lucrăm
- **Text propus:** 1. Estimare gratuită, pe loc sau pe e-mail. 2. Ne trimiți planurile, secțiunile și memoriul. 3. Primești oferta pentru studiul tehnico-financiar: între 500 și 1.000 RON, după complexitate. 4. După plată, pregătim devizul detaliat. 5. Dacă semnăm contractul, suma plătită pentru studiu se scade integral din avans.
- **CTA:** Începe cu estimarea gratuită · Trimite planurile
- **Meta title (45):** Cum lucrăm: de la schiță la contract | PODREG
- **Meta description (142):** Pașii unui proiect PODREG: estimare gratuită, studiu tehnico-financiar de 500–1.000 RON, deviz detaliat, contract. Studiul se scade din avans.
- **Observații editoriale:**
  - Pagina spune că estimarea ține cont de niveluri și tip de structură; configuratorul cere doar suprafața.
  - Emoji în titluri.
  - Două H1.
  - Pașii din mandat (solicitare planuri → ofertă de studiu → plată verificată → deviz → contract) sunt comprimați în doi pași pe pagină.
  - „sute de construcții realizate” — neverificat.
- **De confirmat:** Politica de 500–1.000 RON și deducerea din avans (mandatul cere confirmare înainte de activare). · Dacă tariful include TVA. · Termenul de livrare al studiului.

### 40. /servicii/

- **Sursă:** https://podreg.ro/servicii/ · **Tip:** servicii
- **Intenție:** Vrea să știe dacă PODREG face și proiectare, montaj, întreținere.
- **Întrebarea principală:** Ce faceți voi și ce trebuie să contractez separat?
- **Dovada disponibilă:** Listă de servicii: consultanță, ofertare, proiectare, execuție, întreținere contra cost, lambriuri, scări, terase.
- **Obiecția:** „Faceți și montajul, sau doar livrați lemnul?”
- **H1 propus:** Ce facem și ce rămâne în sarcina ta
- **Text propus:** Producem elementele din lemn și le premontăm în atelier. La cerere, le montăm pe terenul tău, pe bază de deviz separat. Mai facem scări, terase, foișoare și lambriuri, iar după predare oferim, contra cost, tratarea și protejarea lemnului. Fundația, instalațiile și autorizarea nu le facem noi.
- **CTA:** Cere un deviz · Vezi cum lucrăm
- **Meta title (47):** Servicii PODREG: producție, montaj, întreținere
- **Meta description (127):** Producție și premontaj în atelier, montaj la cerere, scări, terase, lambriuri și întreținerea lemnului. Vezi ce facem și ce nu.
- **Observații editoriale:**
  - Text generic, fără niciun fapt verificabil; emoji peste tot.
  - „Proiectare” — de precizat: proiectare de execuție a structurii din lemn, nu proiect de arhitectură/autorizare (alte pagini spun că proiectarea și autorizarea revin beneficiarului).
  - „Un parteneriat complet” — de înlocuit cu delimitarea clară a răspunderilor.
- **De confirmat:** Ce înseamnă exact „proiectare” la PODREG. · Zona în care se face montaj și întreținere. · Dacă lambriurile se vând și separat.

### 41. /contact/

- **Sursă:** https://podreg.ro/contact/ · **Tip:** contact
- **Intenție:** Vrea să sune, să scrie sau să vină la atelier.
- **Întrebarea principală:** Cum vă găsesc și cât de repede răspundeți?
- **Dovada disponibilă:** Adresă: Răstolița nr. 345/B, jud. Mureș; telefon fix și mobil; office@podreg.ro; WhatsApp.
- **Obiecția:** „Trimit formularul și nu mai aud nimic.”
- **H1 propus:** Contact
- **Text propus:** Sună-ne, scrie-ne pe WhatsApp sau lasă un mesaj mai jos. Atelierul este în Răstolița nr. 345/B, județul Mureș; pentru vizite, sună înainte.
- **CTA:** Trimite mesajul · Sună · WhatsApp
- **Meta title (33):** Contact PODREG – Răstolița, Mureș
- **Meta description (115):** Telefon, WhatsApp, e-mail și adresa atelierului PODREG din Răstolița, județul Mureș. Scrie-ne despre proiectul tău.
- **Observații editoriale:**
  - Două H1.
  - Fără diacritice („Ai vreo intrebare? Suna-ne acum!”).
  - Fără program de lucru și fără timp estimat de răspuns.
  - Acordul de contactare și „Am citit politica” sunt în aceeași zonă; răspunsul la cerere nu trebuie condiționat de acord de marketing.
  - Linkul către politica de confidențialitate merge pe www și fără bară finală.
- **De confirmat:** Programul de lucru. · Timpul de răspuns pe care îl putem promite. · Dacă atelierul primește vizite.

### 42. /configurator-cabane-lemn/

- **Sursă:** https://podreg.ro/configurator-cabane-lemn/ · **Tip:** configurator
- **Intenție:** Vrea un ordin de mărime pentru o suprafață, fără apel.
- **Întrebarea principală:** Cam cât costă lemnul pentru o cabană de X m²?
- **Dovada disponibilă:** Regulă existentă: 10–300 m², estimare trimisă pe e-mail; pachet de automontaj cu premontaj inclus.
- **Obiecția:** „Îmi cer datele și tot nu văd un preț.”
- **H1 propus:** Estimare rapidă pentru cabana ta
- **Text propus:** Alege suprafața și îți trimitem pe e-mail o estimare pentru pachetul de automontaj: elementele din lemn și premontajul în atelier. Transportul și montajul pe teren nu sunt incluse. Estimarea este orientativă și nu este ofertă.
- **CTA:** Trimite-mi estimarea pe e-mail
- **Meta title (48):** Configurator cabane din lemn – estimare | PODREG
- **Meta description (142):** Alege suprafața (10–300 m²) și primești pe e-mail o estimare orientativă pentru kitul din lemn. Transportul și montajul se calculează separat.
- **Observații editoriale:**
  - Lipsește meta description.
  - Mesajul de confirmare afirmă „Estimarea a fost trimisă pe email” înainte ca livrarea să fie confirmată — de înlocuit (vezi microcopy).
  - Aceeași propoziție despre incluziuni apare de două ori la rând.
  - „Echipa PODREG va primi solicitarea direct în CRM” — jargon intern.
  - Tariful pe m² nu trebuie să apară nicăieri în pagină (regulă din mandat) — textul propus nu conține cifre.
- **De confirmat:** Tariful de producție, valuta și regimul de TVA (blochează activarea comercială). · Dacă estimarea rămâne „doar pe e-mail”.

### 43. /en/

- **Sursă:** https://podreg.ro/en/ · **Tip:** acasă (EN)
- **Intenție:** Vizitator străin care vrea să afle dacă PODREG livrează în țara lui.
- **Întrebarea principală:** Do you deliver outside Romania, and what exactly do I get?
- **Dovada disponibilă:** Lucrări în Franța; versiune EN existentă pentru aproape toate paginile (49 de URL-uri /en/ găsite în linkuri).
- **Obiecția:** „The page is half in Romanian — is this a serious exporter?”
- **H1 propus:** Solid timber houses, made in Răstolița, Romania
- **Text propus:** (EN, de revizuit de un vorbitor nativ) Choose a design we adapt to your plot, or send us your own drawings. We cut, profile and pre-assemble the timber in our own workshop. Prices shown are ex works Răstolița; transport and on-site assembly are quoted separately.
- **CTA:** Explore the houses · Send your drawings
- **Meta title (41):** Solid timber houses from Romania | PODREG
- **Meta description (142):** Solid timber houses and cabins, cut and pre-assembled in our workshop in Răstolița, Romania. Kit prices ex works; transport quoted separately.
- **Observații editoriale:**
  - <html lang="en-GB">, dar titlul și meta description sunt în română.
  - Blocul „Most viewed product” (Tiny House Caransebeș) este integral în română.
  - Toponime traduse automat: „Mărului Meadow” (Poiana Mărului), „Barbecue gazebo Mărului meadow”; „Hunting observer”; „Zefirului Teracce”.
  - hreflang dublat: en + en-GB către același URL, ro + ro-RO către același URL; lipsește x-default.
  - Versiunile /en/ nu apar în sitemap.
  - „Go to Shop”, „Want to Stock Up?” — text de șablon fără legătură cu oferta.
- **De confirmat:** Țările în care se livrează efectiv și în ce condiții. · Cine face revizia nativă EN.

## Pagini descoperite în afara inventarului

| Cale | Stare | Notă |
|---|---|---|
| `/politica-de-cookie/` | 200 | Există, dar subsolul nu trimite la ea. |
| `/politica-de-confidentialitate/` | 200 | Linkuri interne fără bară finală / pe www. |
| `/termeni-si-conditii/` | 200 | De validat juridic înainte de checkout. |
| `/shop/` | 200 | Pagină de șablon; în sitemap; legată din antet („Go to Shop”). De scos (410) dacă nu are conținut. |
| `/contact-us/` | 404 | Legată din antet („Look Here”). |
| `/get-a-quote/` | 404 | Legată din șablon. |
| `/our-clients/` | în sitemap | Pagină de șablon — de verificat conținutul; nu se inventează clienți. |
| `/service-plus/` | în sitemap | Pagină de șablon. |
| `/privacy-policy/` | în sitemap | Dublură EN/șablon a politicii. |
| `/404-page/` | în sitemap | Pagină tehnică în sitemap. |
| `/en/… (49 URL-uri)` | — | Echivalente EN pentru aproape tot inventarul, inclusiv /en/tiny-house-23/ și /en/tiny-house-caransebes/; calitatea traducerii neverificată pagină cu pagină. |