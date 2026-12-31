# Evenimente de măsurare — GA4 și Meta (Pixel / Conversions API)

Stare: propunere pentru validare · Actualizat: 2026-12-30

Taxonomia de evenimente pentru site, magazin și CRM. Varianta structurată: `database/fixtures/content/events.json`. Se sprijină pe ce există deja în cod: `window.podregTrack` (filtrează datele personale și împinge în `dataLayer` doar cu acord „analytics”) și `ShopTracker` (jurnal pe server, cu `event_id`).

Maparea către evenimentele standard GA4 și Meta este făcută din cunoștințele noastre despre cele două platforme, **fără** reverificarea documentației lor în această sesiune; numele standard (`view_item`, `generate_lead`, `add_to_cart`, `begin_checkout`, `purchase`; `ViewContent`, `Lead`, `AddToCart`, `InitiateCheckout`, `Purchase`, `CustomizeProduct`, `FindLocation`, `SubmitApplication`, `AddPaymentInfo`) trebuie confirmate la implementare.


> **Implementat în 0.1.2** (`resources/js/core/google.js`): `view_item`, `generate_lead`, `phone_click` și restul evenimentelor din browser, către GA4, Ads sau Tag Manager, după acord. Neimplementat: Meta, `purchase` trimis de pe server și `order_placed` către Google (pagina comenzii este privată).

## De confirmat cu proprietarul

1. Există proprietate GA4 și Pixel Meta pentru podreg.ro? Cine le administrează? (ID-urile și tokenul CAPI nu se pun în repository.)
2. Se dorește Conversions API (trimitere de pe server)? Presupune un token păstrat în setări și acordul vizitatorului.
3. Textul și categoriile bannerului de cookies — validare GDPR.
4. Definiția „cerere calificată” (propunere: stadiul `qualified` din CRM sau scor ≥ 6).
5. „Ore de ofertare”: echipa va consemna timpul pe sarcinile de deviz? Fără asta, indicatorul nu poate fi calculat.
6. Programul de lucru (pentru „timp până la răspuns” în ore lucrătoare).
7. Momentul „vânzării” la proiecte: contract semnat **și** prima încasare (propunerea noastră) sau doar contract semnat?
8. Cât timp se păstrează evenimentele în jurnalul intern.

## 1. Principii

1. **Fără date personale în analytics.** Niciun nume, e-mail, telefon, adresă, localitate, mesaj, nume de fișier, IBAN sau referință lizibilă. Țara de livrare este singurul nivel geografic.
2. **Acord pe categorie.** GA4 = „analytics”; Meta = „marketing”. Fără acord, scriptul nu se încarcă și evenimentul nu pleacă nici de pe server. CRM-ul și registrul de încasări nu depind de acord — sunt evidența firmei, nu analytics.
3. **Sursa adevărului este serverul.** Evenimentele de valoare (`lead_saved`, `order_placed`, `deposit_verified`, `offer_accepted`, `sale`) se nasc pe server, la tranzacția reușită, nu la click.
4. **Un `event_id` comun** (UUID generat pe server) merge și în browser, și în apelul de pe server, pentru deduplicare.
5. **Comanda în așteptare nu este venit.**
6. **Avansul și totalul nu sunt două vânzări.**
7. **Tariful pe m² nu ajunge în analytics** — nici direct, nici deductibil (suprafață exactă + total).
8. Abandonul anonim nu este lead; nu se înregistrează tastări sau câmpuri netrimise.

## 2. Evenimentele

| Eveniment | Când se emite | Emis de | GA4 | Meta | Canal Meta | Venit? |
|---|---|---|---|---|---|---|
| `view_model` | Pagina unui model/produs e afișată (o dată pe încărcare). | browser | view_item | ViewContent | Pixel + CAPI | nu |
| `configurator_start` | Vizitatorul deschide devizul rapid sau schimbă prima opțiune / suprafața în configuratorul generic. | browser | configurator_start (personalizat) | CustomizeProduct | Pixel + CAPI | nu |
| `configurator_complete` | Configurația ajunge la rezumat (toți pașii parcurși). | browser | configurator_complete (personalizat) | — (nu se trimite) | — | nu |
| `quote_viewed` | Devizul orientativ cu sumă publică e afișat în pagină (răspuns de la server). | server + browser | quote_viewed (personalizat) | — (nu se trimite) | — | nu |
| `lead_saved` | Cererea a fost salvată în CRM (tranzacția LeadIntake a reușit). | server (confirmat) + browser (pe pagina de confirmare) | generate_lead | Lead | Pixel + CAPI | nu |
| `analysis_requested` | Clientul cere studiul tehnico-financiar (pasul plătit din /proces/). | server | analysis_requested (personalizat) | SubmitApplication | Pixel + CAPI | nu |
| `delivery_check` | Verificarea de livrare e finalizată (cu orice rezultat). | server + browser | delivery_check (personalizat) | FindLocation | Pixel + CAPI | nu |
| `add_to_cart` | Produs finit adăugat în coș. | server + browser | add_to_cart | AddToCart | Pixel + CAPI | nu |
| `begin_checkout` | Primul pas de checkout afișat. | server + browser | begin_checkout | InitiateCheckout | Pixel + CAPI | nu |
| `order_placed` | Comanda e creată (număr unic, snapshot), ÎN AȘTEPTAREA PLĂȚII. | server + browser (pagina privată a comenzii) | order_placed (personalizat) — NU «purchase» | AddPaymentInfo sau eveniment personalizat OrderPlaced — NU «Purchase» | Pixel + CAPI | nu |
| `deposit_verified` | Financiarul confirmă din extras PRIMA încasare a comenzii (avans sau integral). | doar server | purchase (Measurement Protocol), transaction_id = numărul comenzii | Purchase (doar Conversions API), event_id = «purchase:{order_ref_hash}» | doar CAPI | **da** |
| `offer_accepted` | Clientul confirmă interesul / acceptă oferta din linkul privat (nu e semnarea contractului). | server | offer_accepted (personalizat) | — (nu se trimite) | — | nu |
| `sale` | Lead trecut în «won»: contract semnat ȘI prima încasare confirmată (proiecte pe ofertă). | doar server | purchase (Measurement Protocol), transaction_id = numărul contractului/ofertei | Purchase (doar CAPI), event_id = «purchase:{ref_hash}» | doar CAPI | **da** |

### Parametri și note pe eveniment

| Eveniment | Parametri permiși | Acord | Note |
|---|---|---|---|
| `view_model` | item_id, item_name, item_category, delivery_stage, price_shown (bool), value/currency doar dacă prețul e public și aprobat | analytics pentru GA4; marketing pentru Meta | — |
| `configurator_start` | item_id, configurator_type (inline / generic), area_bucket (10-39 / 40-79 / 80-149 / 150-300) | analytics pentru GA4; marketing pentru Meta | O dată pe sesiune și model. Nu se trimite suprafața exactă în modul privat dacă ar permite deducerea tarifului; se trimite intervalul. |
| `configurator_complete` | item_id, configurator_type, options_count, needs_quote (bool) | analytics | — |
| `quote_viewed` | item_id, quote_kind (model / generic), vat_mode, needs_quote (bool), value/currency numai pentru prețuri publice | analytics | Niciodată în modul «doar e-mail»: acolo nu există sumă în browser, deci nici în analytics. |
| `lead_saved` | lead_type (contact / model / configurator / chat / logistics / multi_unit), item_id, project_stage, has_attachment (bool), lead_ref_hash (opțional, nereversibil) | analytics pentru GA4; marketing pentru Meta | Se emite la salvare, nu la click pe «Trimite» și nu la trimiterea e-mailului. Cererea repetată (aceeași cheie de idempotență) nu emite din nou. |
| `analysis_requested` | lead_type=analysis, item_id (dacă pornește de la un model) | analytics pentru GA4; marketing pentru Meta | Fără valoare monetară până la confirmarea politicii de 500–1.000 RON. |
| `delivery_check` | item_id, delivery_country, result (calculable / needs_confirmation / not_eligible), access_known (yes / no / unknown), land_state (ready / not_ready / unknown) | analytics pentru GA4; marketing pentru Meta | Fără localitate, cod poștal sau adresă. Țara este singurul nivel geografic trimis. |
| `add_to_cart` | item_id, item_name, quantity, value, currency | analytics pentru GA4; marketing pentru Meta | — |
| `begin_checkout` | item_id, value, currency, customer_type (pf / pj), total_complete (bool) | analytics pentru GA4; marketing pentru Meta | — |
| `order_placed` | order_ref_hash, item_id, value, currency, payment_choice (deposit / full), deposit_value | analytics pentru GA4; marketing pentru Meta | Nu este venit. Nu intră în rapoartele de încasări și nu se optimizează reclamele pe el ca pe o achiziție. |
| `deposit_verified` | transaction_id (order_ref_hash), item_id, value = totalul comenzii, currency, amount_received, payment_stage (deposit / full) | se trimite către GA4/Meta doar dacă vizitatorul și-a dat acordul la momentul comenzii (starea acordului se păstrează pe comandă); în CRM se înregistrează oricum | Aceasta este «vânzarea» pentru produsul finit. Plățile următoare ale aceleiași comenzi NU mai emit «purchase». |
| `offer_accepted` | offer_ref_hash, item_id, currency, value (totalul ofertei), offer_version | analytics (prin Measurement Protocol, doar cu acordul păstrat pe lead) | Nu este venit. |
| `sale` | transaction_id, item_id, value = valoarea contractului, currency, sale_type (project / finished_product) | ca la deposit_verified | Pentru produsul finit, «sale» = «deposit_verified» (același transaction_id, deci un singur «purchase»). Pentru proiecte, «sale» e singurul «purchase». |
### Evenimente auxiliare (nu sunt în lista din mandat, dar sunt necesare)

| Eveniment | Rol |
|---|---|
| `campaign_impression`, `campaign_click`, `campaign_close` | Testul pop-up vs. card; poartă `ab_variant`. Există deja în `ShopTracker::CLIENT_EVENTS`. |
| `payment_proof_uploaded` | „Am făcut transferul”. **Nu** este încasare. |
| `payment_received` | Încasări confirmate după prima (sold). Doar intern; nu se trimite ca `purchase`. |
| `order_cancelled`, `refund_recorded` | Anulare, restituire; în GA4 `refund` pe același `transaction_id`. |
| `chat_opened`, `chat_handoff` | Asistentul; transferul către echipă emite separat `lead_saved` cu `lead_type=chat`. |

## 3. Parametri

**Comuni (opționali pe orice eveniment):** `event_id`, `page_type`, `locale` (ro/en/fr/bg), `delivery_country` (cod ISO, doar după ce vizitatorul l-a ales), `item_id` (codul intern al modelului, ex. `poiana-marului`, `tiny-house-22`), `item_name`, `item_category`, `delivery_stage` (`kit` / `executed_project` / `finished_product`), `source_bucket`, `ab_variant`.

**Valori monetare:** `value` ca număr zecimal în unități majore + `currency` (ISO). Se trimit doar sume **publice** (pe care vizitatorul le vede). Fără conversii între monede.

**Interziși:** nume, e-mail, telefon, adresă, localitate, cod poștal, mesaj liber, numele fișierelor încărcate, IBAN, referința bancară, numărul lizibil al comenzii sau ofertei, tokenuri de link privat, tariful pe m², costul intern, marja. Pentru comenzi și oferte se folosește un hash stabil, nereversibil (`order_ref_hash`), nu numărul afișat clientului.

**Potrivire avansată Meta (e-mail/telefon hash-uite):** nu o activăm în propunere. Este prelucrare de date personale în scop de marketing; se poate discuta doar cu acord explicit și validare GDPR.

**URL-uri:** paginile private (comandă, ofertă) au tokenul în cale; pentru ele se trimite un `page_location` curățat (fără token), iar titlul paginii nu conține numărul comenzii.

## 4. Deduplicare

```
server: event_id = uuid()            ──► ShopEvent / jurnal
   │
   ├─► browser: podregTrack(name, {event_id, …})
   │        ├─ GA4 (gtag/dataLayer): parametru event_id
   │        └─ Meta Pixel: fbq('track', Name, {…}, {eventID: event_id})
   │
   └─► server → Meta CAPI: event_name = Name, event_id = event_id
```

- Meta deduplică atunci când `event_name` și `event_id` coincid între Pixel și CAPI.
- GA4: pentru `purchase`, deduplicarea se face pe `transaction_id`. Evenimentele de valoare (`deposit_verified`, `sale`) se trimit **doar** de pe server, o singură dată; nu există variantă de browser care să le dubleze.
- Reîncărcarea paginii de confirmare nu retrimite evenimentul: coada din sesiune se golește la prima afișare.
- O cerere repetată cu aceeași cheie de idempotență nu produce un al doilea `lead_saved`.

## 5. Comandă ≠ venit; avans + total = o vânzare

Exemplul artificial din mandat (total 100.000 RON, avans 5.000 RON):

| Pas | Eveniment | `value` | Venit în raport | Încasat |
|---|---|---|---|---|
| Clientul plasează comanda | `order_placed` | 100.000 RON (informativ) | 0 | 0 |
| Încarcă dovada | `payment_proof_uploaded` | — | 0 | 0 |
| Financiarul confirmă avansul | `deposit_verified` → **un** `purchase`, `transaction_id` = comanda | 100.000 RON | **1 vânzare** | 5.000 |
| Financiarul confirmă soldul | `payment_received` (intern) | — | tot 1 vânzare | 100.000 |

Dacă plata integrală vine din prima: tot un singur `purchase`, cu `payment_stage=full`. Dacă comanda se anulează după avans: `refund` pe același `transaction_id`, cu suma restituită.

De ce `value` = totalul comenzii și nu avansul: altfel rapoartele de reclame ar subevalua sistematic vânzarea; iar dacă s-ar trimite și avansul, și soldul ca achiziții separate, ar apărea două vânzări. Încasările reale, pe date, se citesc din registrul de încasări, nu din GA4/Meta.

Optimizarea reclamelor Meta se face pe `Lead` sau pe `Purchase` (confirmat), **nu** pe `order_placed`.

## 6. Acord

| Categorie | Ce activează | Fără acord |
|---|---|---|
| Necesare | sesiune, coș, CSRF, alegerea privind cookie-urile, alocarea variantei de test | mereu active |
| Măsurare („analytics”) | GA4 (browser și Measurement Protocol) | nimic către Google |
| Marketing | Meta Pixel și CAPI | nimic către Meta |

Starea acordului din momentul cererii/comenzii se păstrează pe înregistrare (lead, comandă), ca evenimentele de pe server care apar mai târziu (`deposit_verified`, `sale`) să respecte alegerea de atunci. UTM-urile permise se salvează pe lead ca date de afacere (sursa cererii), independent de analytics.

## 7. Raportul pentru patron

Sursa principală: CRM și registrul de încasări (nu depind de acord și nu pierd date). GA4 completează partea anonimă de început de traseu.

Dimensiuni: **sursă** (UTM), **limbă**, **țară de livrare**, **model**.

| Indicator | Definiție | Sursă |
|---|---|---|
| Vizualizări de model | `view_model` | GA4 |
| Configurări începute / terminate | `configurator_start` / `configurator_complete` | GA4 |
| Devize văzute | `quote_viewed` | GA4 + jurnal |
| Cereri | lead-uri salvate | CRM |
| Cereri calificate | stadiul `qualified` sau scor ≥ 6 (de confirmat) | CRM |
| **Timp până la răspuns** | de la salvare până la primul contact consemnat; mediană și percentila 90, ore lucrătoare | CRM |
| Solicitări de analiză | `analysis_requested` | CRM |
| **Ore de ofertare** | timp consemnat pe sarcinile de deviz, per lead și per ofertă trimisă | CRM (necesită pontaj) |
| Oferte trimise / acceptate | `offer_sent` / `offer_accepted` | CRM |
| **Rată ofertă–contract** | contracte semnate / oferte trimise, pe cohorta lunii ofertei | CRM |
| Verificări de livrare | `delivery_check`, pe rezultat | GA4 + jurnal |
| Coș / checkout / comenzi plasate | `add_to_cart` / `begin_checkout` / `order_placed` | jurnal + CRM |
| **Comenzi confirmate** | comenzi cu `deposit_verified` | registru |
| **Încasări** | sume confirmate din extras, pe monedă, la data încasării | registru |
| Vânzări | `sale` (o dată pe comandă/contract) | CRM |

Reguli de citire: monedele nu se adună între ele; comenzile în așteptare se arată separat de cele confirmate; cifrele GA4 sunt parțiale (doar vizitatori cu acord) și nu se compară unu-la-unu cu CRM-ul; vizualizările de pe Facebook nu sunt vizitatori și cu atât mai puțin clienți.

## 8. Testare

- [ ] Fără acord: niciun apel către Google sau Meta (verificat în rețea), dar lead-ul se salvează.
- [ ] Cu acord: același `event_id` în Pixel și în CAPI pentru `Lead`, `AddToCart`, `InitiateCheckout`.
- [ ] Dublu click pe „Trimite”: un singur `lead_saved`.
- [ ] Reîncărcarea paginii de confirmare: niciun eveniment nou.
- [ ] Comandă plasată fără plată: zero `purchase`.
- [ ] Avans confirmat, apoi sold confirmat: exact un `purchase`.
- [ ] Niciun parametru cu „@”, cifre de telefon, localitate sau număr de comandă lizibil.
- [ ] Modul „doar e-mail”: nicio sumă și nicio suprafață exactă în evenimente.
- [ ] Pagini private: fără token în `page_location`.
