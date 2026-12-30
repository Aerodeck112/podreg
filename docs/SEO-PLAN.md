# Plan SEO internațional, local și pentru căutări asistate de AI

Stare: propunere pentru validare · Actualizat: 2026-12-30

Acoperă arhitectura pe limbi, harta de intenții (`database/fixtures/content/intents.json`), regulile tehnice, datele structurate, monitorizarea și conținutul pentru răspunsuri AI. **Nu conține promisiuni de clasare.** Nu am avut acces la Search Console, GA4 sau la vreun instrument de cuvinte-cheie: toți termenii sunt ipoteze „de validat local”, fără volume.

## De confirmat cu proprietarul

1. Acces la Search Console și GA4 pentru podreg.ro (fără el nu există punct de plecare măsurat și nici lista reală de interogări).
2. Țările în care PODREG livrează efectiv și în ce condiții (EXW, transport organizat, montaj) — determină ce pagini de țară au voie să existe.
3. Lucrările din Franța care pot deveni studii de caz: loc, an, beneficiar, acord, fotografii originale.
4. Există lucrări sau cereri documentate din Bulgaria, Austria, Serbia? Fără ele: `/bg/` rămâne traducere de catalog, iar ghidurile pentru Austria și Serbia nu se scriu.
5. Cine face revizia nativă pentru FR și BG (și EN).
6. Numele canonic al modelelor cu grafii multiple (vezi `docs/COPY-REVIZUIT.md`).
7. Persoanele care pot apărea ca autori ai conținutului tehnic (nume, rol).
8. Dacă pagina „Tiny House Caransebeș” (kit, 22 m²) rămâne indexată în paralel cu produsul nou de 22 m² — risc de canibalizare.

## 1. Starea de plecare (observată la 2026-12-30)

| Element | Observat pe site-ul live | Consecință |
|---|---|---|
| Domeniu canonic | `https://podreg.ro/`; `www` redirecționează către fără-www; canonical propriu pe fiecare pagină | se păstrează |
| Limbi | RO la rădăcină, EN la `/en/` (49 de URL-uri `/en/…` găsite în linkuri) | se păstrează structura |
| hreflang | perechi dublate: `ro` + `ro-RO` → același URL; `en` + `en-GB` → același URL; **fără `x-default`** | de simplificat |
| `/en/` | `lang="en-GB"`, dar titlu, meta description și un bloc întreg în română; toponime traduse automat („Mărului Meadow”) | conținut mixt; de retradus |
| Sitemap | `wp-sitemap.xml` cu 51 de pagini RO, **fără `/en/`**; include pagini de șablon (`/shop/`, `/our-clients/`, `/service-plus/`, `/privacy-policy/`, `/404-page/`), un sitemap de utilizatori și unul `cpt_layouts` | de refăcut |
| robots.txt | reguli WooCommerce, deși nu există magazin real | de rescris |
| Titluri | 51–90 de caractere, toate cu sufixul „PODREG \| CASE DE LEMN \| CABANE \| FOISOARE” | de rescris (vezi copy) |
| Meta description | generată automat din primele cuvinte; lipsește pe configurator | de rescris |
| H1 | 0, 2 sau 9+ pe pagină | unul singur |
| Date structurate | doar `Organization` pe prima pagină; nimic pe modele | de adăugat, cu regulile din §6 |
| Linkuri interne | subsol: „Politica de cookie” → `/casute-de-lemn/`; `/contact-us/` și `/get-a-quote/` → 404 | de corectat |
| Open Graph | aceeași imagine generică pe paginile de model | imagine proprie pe model |

Nu am măsurat performanța (Core Web Vitals) pe site-ul live: nu avem date de teren, iar un test de laborator pe WordPress-ul actual nu spune nimic despre platforma nouă.

## 2. Arhitectură pe limbi

| Limbă | Prefix | `hreflang` | Stare |
|---|---|---|---|
| Română | `/` | `ro` | implicită |
| Engleză | `/en/` | `en` | internațională, **fără țară** |
| Franceză | `/fr/` | `fr` | nouă |
| Bulgară | `/bg/` | `bg` | nouă |
| — | — | `x-default` | → versiunea română |
| Germană (Austria) | `/de-at/` (propunere) | `de-AT` | **pregătită, inactivă** |
| Sârbă, grafie latină | `/sr/` (propunere) | `sr-Latn-RS` | **pregătită, inactivă** |

Decizii:

- **Coduri de limbă fără regiune** pentru cele patru limbi active (`ro`, `en`, `fr`, `bg`). Regiunea ar restrânge inutil: franceza servește și Belgia și Elveția, engleza pe oricine. Se renunță la dublurile `ro-RO` / `en-GB`.
- **`x-default` → română.** Nu există pagină neutră de selecție a limbii și nu facem redirecționare după IP; versiunea implicită a site-ului este cea română. Alternativă de discutat: `x-default` → `/en/`, dacă publicul internațional devine prioritar. E o decizie de business, nu tehnică.
- **Engleza nu ține loc de germană sau sârbă.** O pagină în engleză despre Austria poartă `hreflang="en"`, niciodată `de-AT`. Extensiile `de-AT` și `sr-Latn-RS` se activează doar cu traducere reală, revizuită nativ.
- **Slug-uri:** cele românești rămân neschimbate (decizia 10). `/en/` păstrează URL-urile existente. Pentru `/fr/` și `/bg/` propunem slug-uri traduse la categorii și pagini de serviciu, iar numele de modele rămân ca nume proprii (ex. `/fr/chalets-maisons-bois/poiana-marului/`). Bulgara: slug-uri transliterate în alfabet latin, pentru linkuri ușor de copiat — de validat cu vorbitor nativ.
- **Selectorul de limbă** este o listă de linkuri obișnuite (`<a href>`), duce la echivalentul paginii curente și păstrează configurația. Dacă echivalentul nu e publicat, limba apare dezactivată cu textul „indisponibil în …”, nu trimite la prima pagină.
- **Fără redirecționare automată** după IP sau limba browserului. Cel mult o sugestie discretă, care se poate închide și e ținută minte.

### 2.1 Limba nu este țara de livrare

Patru lucruri separate, patru câmpuri separate:

| Dimensiune | Cine o stabilește | Unde se vede |
|---|---|---|
| **Limba** interfeței | vizitatorul (URL) | prefix, `hreflang`, `lang` |
| **Țara de livrare** | vizitatorul, în verificarea de livrare / formular | câmp „Unde este terenul?” |
| **Moneda** | prețul aprobat al produsului | lângă sumă; nu se convertește implicit |
| **Eligibilitatea** comercială | regulile aprobate pe produs și țară | răspunsul verificării de livrare |

Consecințe: un vizitator pe `/fr/` poate cere livrare în Belgia sau România; un român din Franța poate folosi site-ul în română pentru un teren din Franța. Pagina în franceză nu afirmă nicăieri că produsul „se livrează în Franța” dacă eligibilitatea nu e aprobată — spune „verifică livrarea”. Prețul rămâne în moneda în care a fost aprobat, indiferent de limbă.

### 2.2 Ce se publică și când

O pagină apare într-o limbă doar dacă toată pagina e tradusă (inclusiv validări, texte alternative, metadate) și limba e în `published_locales`. O traducere incompletă nu se publică, nu intră în sitemap și nu apare în `hreflang`.

| Etapă | RO | EN | FR | BG |
|---|---|---|---|---|
| Lansare | tot inventarul | paginile existente, retraduse și verificate | prima pagină, categoria de case, 3–5 modele cu lucrări în Franța, proces, contact | prima pagină, categoria de case, 3–5 modele, proces, contact |
| După validare | Tiny House 22 m² | idem | studii de caz din Alpi | pagini suplimentare doar cu revizie nativă |
| Mai târziu | ghiduri | ghiduri Austria/Serbia **numai** cu date logistice proprii | — | — |

## 3. Harta de intenții

Detaliat în `intents.json`. Pe scurt:

| Grup de intenție | Pagina principală (RO) | Studii de caz / dovezi | CTA |
|---|---|---|---|
| Case din lemn masiv | `/cabane-case-lemn/` | Valea Doftanei, Carcassonne, Saissac, Les Thuiles | Vezi devizul rapid · Încarcă schița ta |
| Cabane de munte | `/cabane-case-lemn/` (filtru „cabane de munte”, **nu** pagină nouă până nu există conținut distinct) | Poiana Mărului, Măguri-Răcătău, Poșaga, Ibănești, Pont-du-Fossé, Comandău | Vezi devizul rapid |
| Kit de automontaj | ghid nou „Ce este kitul de automontaj” (propunere: `/kit-automontaj/`) | fișele cu liste de incluziuni: Comandău, Tiny House Caransebeș, Cassine | Vezi modelele disponibile în kit |
| Tiny house la cheie | `/tiny-house-22/` (după activare) | turul interior, pașii de livrare | Verifică livrarea |
| Căsuțe mici de grădină | `/casute-de-lemn/` | Căsuța de grădină 14 m², Fuste, La Chaup, Cahute | Vezi ce include kitul |
| Proiect propriu | `/proces/` | o lucrare făcută după viziunea beneficiarului (Valea Doftanei, Poșaga) | Trimite planurile · Începe cu estimarea |
| Costuri de livrare | secțiunea `#livrare` din `/tiny-house-22/` + ghid „Transport și montaj: ce se calculează separat” (propunere) | o livrare documentată (când există) | Verifică livrarea · Cere confirmarea livrării |

### 3.1 Suprapuneri de rezolvat (canibalizare posibilă)

| Pagini | Problemă | Propunere |
|---|---|---|
| `/tiny-house-caransebes/` (kit, 22 m²) · `/tiny-house-22/` (finit) · `/tiny-house-23/` | trei pagini pe „tiny house” + „22/23 m²” | titluri și H1 care spun stadiul livrării: „kit din lemn masiv” vs. „casă gata de livrare”; link reciproc „Cauți varianta …?”; fără canonical încrucișat (sunt produse diferite) |
| `/cabane-case-lemn/` vs. `/casute-de-lemn/` | „cabane” apare în ambele | categoria mare = locuire/vacanță peste 40 m²; cealaltă = sub 40 m²; titluri distincte |
| Cele trei pagini de scări cu text identic | conținut duplicat | text propriu pe fiecare sau consolidare într-una, cu 301 individual (decizie după ce vedem fotografiile) |
| `/configurator-cabane-lemn/` vs. devizul inline | aceeași intenție | configuratorul generic rămâne (rută veche), dar paginile de model trimit la devizul lor, nu la el |
| Carcassonne vs. Saissac | text aproape identic | rescriere pe diferențe (verandă, suprafață) |

Nu am date despre care pagină primește azi afișări pentru ce interogare; suprapunerile sunt deduse din conținut, nu din Search Console.

### 3.2 Termeni de cercetat — toți „de validat local”

Nu inventăm volume. Lista este punct de plecare pentru cercetare cu un instrument și cu un vorbitor nativ.

| Limbă | Termeni de pornire | Observații |
|---|---|---|
| RO | case din lemn masiv · cabane din lemn · cabană de munte din lemn · kit casă lemn automontaj · tiny house România · căsuță de grădină din lemn · foișor din lemn · scări interioare din lemn · preț casă din lemn | „case din bârne”, „case din grinzi” — de verificat ce spune lumea; „la roșu” / „la cheie” sunt stadii pe care PODREG nu le vinde ca atare |
| EN | solid timber house kits · log cabin kit · solid wood cabin manufacturer Romania · self-build timber cabin kit | „log” sugerează bușteni rotunzi; grinzile PODREG sunt profilate — de ales termenul cu un nativ |
| FR | maison en bois massif · chalet en madriers · chalet en bois en kit · tiny house livrée · fabricant chalet bois Roumanie | „madrier” este termenul uzual pentru grinda profilată; „fuste” = bușteni rotunzi (alt produs; atenție la modelul numit „Fuste”) |
| BG | дървени къщи · малки дървени къщи · сглобяеми дървени къщи · дървена къща от масив | „сглобяеми” (prefabricate) poate trimite la alt tip de produs — de validat |
| de-AT (viitor) | Blockhaus Bausatz · Massivholzhaus | nu se publică |
| sr-Latn (viitor) | brvnare · drvene kuće | nu se publică |

## 4. Reguli de conținut local

- **România, național.** Conținutul local se sprijină pe două lucruri reale: atelierul din Răstolița și lucrările documentate (Poiana Mărului, Valea Doftanei, Poșaga, Comandău, Ibănești…). O pagină despre o lucrare într-o localitate e legitimă; o pagină „case din lemn [oraș]” fără lucrare acolo nu este.
- **Fără pagini în serie** în care se schimbă doar numele localității sau al județului. Nici „case din lemn Cluj / Brașov / Sibiu”, nici echivalentele în alte limbi.
- **Franța:** în franceză, cu lucrări reale din Alpi (Pont-du-Fossé 2004–2005, Les Thuiles, Enchastrayes — după confirmarea locului, a anului și a acordului). Fără „agence”, „bureau” sau adresă franceză care nu există.
- **Bulgaria:** în bulgară; fără studii de caz până nu există o lucrare acolo. Pagina spune de unde se livrează și ce se verifică.
- **Austria, Serbia:** ghiduri în engleză **doar** dacă există informații logistice specifice (traseu, documente de transport, experiență reală). Altfel, nimic. Nu simulăm sedii, livrări, acte sau termene.
- Fiecare lucrare are: loc, an, sistem constructiv, suprafețe cu felul lor, ce a făcut PODREG și ce nu, fotografii originale datate.

## 5. Reguli tehnice

### 5.1 Cerințele Google pentru versiuni localizate

Sursa: https://developers.google.com/search/docs/specialty/international/localized-versions — **accesată la 2026-12-30** (pagina nu afișa o dată de actualizare în conținutul citit). Rezumat:

- Sunt trei metode echivalente: elemente `<link rel="alternate" hreflang>` în `<head>`, antet HTTP `Link` (util pentru PDF) sau sitemap XML cu `xhtml:link`. Folosirea mai multora nu aduce nimic în plus.
- Fiecare versiune se enumeră **pe sine** și pe toate celelalte; setul este identic pe fiecare versiune.
- Legăturile trebuie să fie **reciproce**: dacă X indică Y, Y indică X; altfel pot fi ignorate.
- URL-uri **complete**, cu protocol.
- Coduri: limbă ISO 639-1; opțional regiune ISO 3166-1 Alpha 2; opțional grafie ISO 15924 (de aici `sr-Latn-RS`). Un cod de țară singur nu e valid.
- `x-default` pentru utilizatorii a căror limbă nu se potrivește cu niciuna.
- Greșeli frecvente: lipsa legăturii de întoarcere și coduri greșite.

Aplicare la PODREG:

- O singură metodă: **`<link>` în `<head>`**, generate din `published_locales` (aceeași sursă alimentează și sitemap-ul, ca să nu existe două implementări care se contrazic — dacă se preferă sitemap-ul, se scot din `<head>`).
- `hreflang` apare **numai** între echivalente publicate. O pagină care există doar în română nu are deloc alternative (nici către prima pagină a altei limbi).
- Fiecare versiune are **canonical propriu**, către ea însăși. Nu se pune canonical de la `/fr/…` către versiunea română.
- Test automat: pentru fiecare URL din sitemap, setul de alternative este simetric și fiecare destinație răspunde 200, e indexabilă și are canonical propriu.

### 5.2 Canonical, parametri, indexare

| Situație | Regulă |
|---|---|
| Parametri UTM, `fbclid`, `gclid` | canonical fără parametri |
| Filtre și sortări în catalog | canonical către categoria fără filtru; filtrele nu produc URL-uri indexabile, cu excepția celor care au conținut editorial propriu |
| Paginare | fiecare pagină are canonical propriu |
| Ancore (`#livrare`) | nu sunt URL-uri separate |
| Bară finală | păstrată; varianta fără bară → 301 |
| `www`, `http` | 301 către `https://podreg.ro/…` într-un singur pas |
| Coș, checkout, comenzi, cont, căutare internă, linkuri cu token, PDF-uri private, previzualizări semnate | `noindex` **și** acces controlat (autentificare/token) — `noindex` singur nu e protecție; nu apar în sitemap |
| `/admin`, CRM | autentificare; excluse din sitemap |
| Staging | autentificare HTTP + `noindex`; niciodată doar robots.txt |
| Pagini de șablon vechi (`/shop/`, `/our-clients/`, `/service-plus/`, `/404-page/`, `/privacy-policy/`) | 410 sau 301 individual către echivalentul real, după verificarea conținutului; nu către prima pagină |
| `/contact-us/`, `/get-a-quote/` (404 azi) | 301 către `/contact/`, respectiv configurator, **doar** dacă au avut vreodată trafic sau linkuri externe; altfel rămân 404 |
| Model retras | 410 sau pagină păstrată ca „lucrare executată”, fără ofertă |

### 5.3 Sitemap

- Index + câte un sitemap pe limbă (`sitemap-ro.xml`, `sitemap-en.xml`, `sitemap-fr.xml`, `sitemap-bg.xml`), cu `lastmod` real.
- Imagini (`image:image`) pentru fotografiile proprii ale modelelor; video (`video:video`) pentru clipurile găzduite local care au pagină proprie de vizionare sau sunt conținutul principal al paginii.
- Doar URL-uri canonice, indexabile, cu răspuns 200.
- Fără utilizatori, fără tipuri interne de conținut, fără pagini tehnice.

### 5.4 Pagină

- HTML complet de la server; conținutul util (text, preț public, tabele de incluziuni) e lizibil fără JavaScript.
- Un singur H1, descriptiv; titlu și descriere unice (propunerile sunt în `docs/COPY-REVIZUIT.md`, toate ≤ 60 / ≤ 155 de caractere).
- Fir de navigare (breadcrumbs) vizibil și marcat.
- Open Graph cu imaginea reală a modelului și `og:locale` corect pe limbă.
- Text alternativ descriptiv, tradus, pentru fiecare fotografie („Îmbinare în coadă de rândunică la colțul cabanei Poiana Mărului”, nu „IMG_2231”).
- 404 și 410 reale, cu pagină utilă.
- Redirecturile vechi → noi sunt testate automat: un singur pas, fără lanțuri.

### 5.5 Core Web Vitals

Sursa: https://developers.google.com/search/docs/appearance/core-web-vitals — **accesată la 2026-12-30** (fără dată de actualizare vizibilă în conținutul citit). Rezumat:

- Trei metrici: **LCP** (încărcare) — bun dacă apare în primele 2,5 s; **INP** (reacție la interacțiune) — bun sub 200 ms; **CLS** (stabilitate vizuală) — bun sub 0,1.
- Google recomandă insistent valori bune, pentru căutare și pentru experiența utilizatorului în general; documentul spune că acestea, împreună cu alte aspecte ale experienței paginii, se aliniază cu ce urmăresc sistemele de clasare. Nu spune că valori bune garantează o poziție.
- Metricile descriu experiența reală a utilizatorilor; se urmăresc în raportul Core Web Vitals din Search Console.

Aplicare: țintele din mandat sunt exact pragurile „bun”, la percentila 75, în teren. Lighthouse este laborator: îl folosim ca să găsim probleme, nu ca dovadă a experienței reale. Raportul din Search Console are date doar dacă există suficient trafic; pentru pagini cu trafic mic, absența datelor nu înseamnă nici „bine”, nici „rău”. Riscuri specifice proiectului: fotografia de hero (LCP), galeriile și scena „de la buștean la casă” (CLS dacă nu au dimensiuni rezervate), configuratorul, chatul și bannerul de cookies (INP).

## 6. Date structurate

Regula de bază: JSON-LD descrie **doar ce vede omul pe pagină**, din aceeași sursă de date. Dacă textul nu afișează un preț, nici marcajul nu are preț.

### Permise

| Tip | Unde | Condiții |
|---|---|---|
| `Organization` | toate paginile (un singur nod, cu `@id` stabil) | nume, URL, logo, date de contact reale; `sameAs` doar către conturi care există |
| `LocalBusiness` | prima pagină și contact | adresa atelierului din Răstolița; program **doar** dacă e confirmat; o singură locație — fără locații în alte țări |
| `BreadcrumbList` | toate paginile cu fir de navigare | identic cu cel vizibil |
| `Product` + `Offer` | modele și produse cu **ofertă validă**: preț aprobat, monedă, regim de TVA afișat, valabilitate | fără `Offer` dacă prețul e ambiguu, expirat sau „Necesită ofertă”; `availability` doar pentru produse cu stoc real (Tiny House 22 m² după activare), nu pentru lucrări de portofoliu |
| `VideoObject` | pagini cu clip propriu eligibil (tur, atelier) | titlu, descriere, miniatură, dată de încărcare, durată reale; clipul chiar e pe pagină |
| `ImageObject` (opțional) | galerii | autor/drepturi doar dacă sunt cunoscute |
| `Article` (opțional) | ghiduri | autor real, dată de publicare și de actualizare reale |
| `WebSite` | prima pagină | fără `SearchAction` dacă nu există căutare funcțională |

### Interzise

- `aggregateRating` / `review` fără un sistem real de recenzii afișat pe pagină. **Fără stele fabricate.**
- Preț fictiv, „de la” prezentat ca preț fix, preț în altă monedă decât cea aprobată, preț fără regimul de TVA vizibil în pagină.
- `Offer` pe lucrări de portofoliu care nu se vând ca atare.
- `availability: InStock` pentru ceva ce se produce la comandă.
- `LocalBusiness` pentru orașe sau țări în care nu există sediu.
- `FAQPage` folosit ca truc: întrebările marcate trebuie să fie vizibile pe pagină; afișarea ca rezultat îmbogățit nu e garantată și, din câte știm, este restrânsă de Google la anumite tipuri de site-uri — **de verificat în documentația curentă înainte de implementare**. Nu există un marcaj special „pentru AI”.
- Certificări, premii, ani de experiență sau număr de proiecte în marcaj, dacă nu sunt confirmate.

### Stare actuală → propunere

| Tip existent | Problemă | Dovadă | Modificare | Validare |
|---|---|---|---|---|
| `Organization` (prima pagină) | doar acolo; conținutul nodului nu a fost auditat câmp cu câmp | un singur bloc JSON-LD pe `/`, niciunul pe `/cabane-case-lemn/poiana-marului/` | nod unic generat din setările firmei | Schema Markup Validator; Rich Results Test |
| — (modele) | lipsește | pagina afișează suprafață și preț „de la” | `Product` + `Offer` numai după aprobarea prețului | Rich Results Test pe 3 modele cu preț și 1 fără |
| — (video) | lipsește | Poiana Mărului și Ibănești au clip | `VideoObject` după mutarea clipurilor în media proprie | Rich Results Test |

Teste automate propuse: JSON-LD valid sintactic pe fiecare tip de pagină; prețul din `Offer` egal cu prețul din HTML; niciun `Offer` pe produse cu `prices.ambiguity`; niciun `aggregateRating` în tot site-ul.

## 7. Conținut pentru căutări asistate de AI

Nu există o tehnică separată: aceleași pagini utile, scrise astfel încât un răspuns să poată fi extras fără a fi deformat. Nu promitem citări.

- **Răspunsul întâi.** Fiecare pagină de ghid și fiecare întrebare frecventă începe cu 1–2 propoziții care răspund direct, apoi condițiile. Exemplu: „Nu. Prețul afișat la Poiana Mărului este pentru kitul de automontaj, preluat din Răstolița. Montajul se ofertează separat.”
- **Tabele** pentru ce e comparabil: „Vine cu casa / Pregătești tu / Confirmăm împreună”; „kit / montaj / casă gata”; suprafețe pe modele. Cu titlu și cap de tabel, lizibile pe telefon.
- **Unități și feluri de suprafață** scrise complet („57,75 m² construiți; 51,25 m² utili”).
- **Surse tehnice** lângă afirmații: pentru comportamentul lemnului, rezistență termică, clase de utilizare — standardul sau documentul, cu link. Unde nu avem sursă, afirmația se scoate sau se califică („în funcție de…”).
- **Proiecte datate:** loc, an, ce s-a livrat. „În 2004–2005, cinci cabane la Pont-du-Fossé” e util; „numeroase proiecte în Europa” nu.
- **Autori și date:** fiecare ghid are autor (nume și rol reale), data publicării și „Actualizat la …”, vizibile și în marcaj.
- **Distincții păstrate** în fiecare răspuns: kit vs. finit; Tiny House 22 m² vs. Tiny House Caransebeș vs. Tiny House 23; EXW vs. livrat; cu/fără TVA.
- **Fără** text generat în masă, pagini „întrebare + oraș”, liste de cuvinte-cheie.
- Întrebările și răspunsurile aprobate (`faq.json`) alimentează și paginile publice, și asistentul de pe site — o singură sursă, ca să nu existe două versiuni ale aceluiași răspuns.

Ghiduri propuse (RO întâi; traducere doar după revizie):

| Ghid | Intenție | Dovezi necesare |
|---|---|---|
| Ce este kitul de automontaj și ce mai ai de plătit | kit automontaj | liste de incluziuni reale; fotografii din premontaj |
| Lemn masiv și structură pe cadre: diferențe | case din lemn masiv | secțiuni reale de perete; surse tehnice |
| De la schiță la contract | proiect propriu | pașii din `/proces/`, după confirmarea politicii |
| Ce pregătești pe teren înainte de livrare | costuri de livrare, tiny | fișa produsului; ghidul de fotografii |
| Cum se întreține o casă din lemn | post-vânzare | serviciile de întreținere confirmate |

## 8. Monitorizare Search Console

| Moment | Ce se face |
|---|---|
| **Înainte** (cel puțin 28 de zile înaintea migrării; ideal export pe 16 luni) | Export: interogări, pagini, țări, dispozitive (clicuri, afișări, CTR, poziție medie); starea indexării pe URL; sitemap-uri trimise; Core Web Vitals; lista linkurilor externe pe pagină. Se salvează ca referință datată. Se notează paginile care aduc cele mai multe clicuri — ele se verifică primele după lansare. |
| **Ziua lansării** | Trimiterea noilor sitemap-uri; inspecție URL pentru 10 pagini-cheie (prima pagină, 2 categorii, 3 modele, Tiny, proces, contact, `/en/`); verificarea redirecturilor din lista veche; proprietate de tip domeniu validă. |
| **+7 zile** | Erori de accesare (5xx, 404 noi), pagini excluse neașteptat („Duplicat, Google a ales alt canonical”, „Exclusă prin noindex”), redirecturi; se compară cu lista de URL-uri vechi. Nu se trag concluzii despre trafic. |
| **+30 de zile** | Clicuri și afișări pe pagină față de referință (aceeași perioadă, același număr de zile); pagini care au pierdut afișări → se verifică redirectul, titlul, conținutul; primele date pe `/fr/` și `/bg/`; erori `hreflang` din inspecția URL; date structurate (rapoartele de îmbunătățiri). |
| **+90 de zile** | Comparație completă pe interogări și țări; Core Web Vitals în teren (dacă există volum); canibalizări (aceeași interogare, două pagini care alternează); decizia: ce se rescrie, ce se consolidează, ce ghiduri se adaugă. |

Reguli de citire: o scădere temporară după migrare e posibilă și nu înseamnă eșec; o creștere nu e neapărat meritul migrării (sezon, campanie). Comparăm perioade egale, pe aceleași țări. Poziția medie pe tot site-ul nu se raportează ca indicator — doar pe pagini și interogări concrete.

Ce **nu** promitem: locul 1, un anumit număr de vizite, apariția în răspunsuri AI, afișarea rezultatelor îmbogățite.

## 9. Checklist de lansare SEO

- [ ] Fiecare URL vechi are destinație (200 sau 301 individual) ori excepție explicită (410)
- [ ] Un singur H1, titlu și descriere unice pe toate paginile publicate
- [ ] `hreflang` simetric, doar pe echivalente publicate, cu `x-default`; fără dubluri `ro`/`ro-RO`
- [ ] Canonical propriu pe fiecare versiune de limbă
- [ ] Sitemap pe limbi, fără pagini tehnice
- [ ] robots.txt rescris; staging protejat prin autentificare
- [ ] JSON-LD valid; niciun `Offer` fără preț aprobat; niciun rating
- [ ] Subsol: „Politica de cookie-uri” duce la `/politica-de-cookie/`
- [ ] Nicio secvență de șablon în engleză pe paginile românești și invers
- [ ] Texte alternative traduse
- [ ] Referința Search Console salvată înainte de lansare
