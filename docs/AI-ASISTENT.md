# Asistentul AI și transferul la echipă

Stare: implementat, testat local · Actualizat: 2026-12-31
Conținutul propus (întrebări, ton, subiecte interzise): `docs/AI-ASISTENT-CONTINUT.md`.

Asistentul răspunde vizitatorilor **numai din ce este publicat** pe site, arată pagina-sursă și, când nu știe sau când
vizitatorul cere un om, propune transferul către echipă. Cererea se creează doar cu acordul explicit al vizitatorului.
Implicit funcționează **fără rețea și fără cost** (furnizorul local). Telefonul și formularul de contact rămân vizibile
în panoul de conversație, indiferent de starea asistentului.

## 1. Ce vede vizitatorul

- Un buton mic în colțul din dreapta jos, în limba paginii (ro/en/fr/bg). Pagina încarcă doar butonul;
  `public/chat-assets/chat.js` (13 KB) și `chat.css` (7 KB) se descarcă la primul click.
- Panoul pornește în contextul paginii curente: pe o pagină de model, întrebările („cât costă?”, „e montajul inclus?”)
  se referă la acel model. Răspunsurile sunt scurte și au legătură către pagina-sursă.
- Fără cookie-uri: conversația are un token anonim ținut în `sessionStorage` (dispare la închiderea filei).
- Accesibilitate: `role="dialog"`, focus mutat în câmpul de text la deschidere și întors pe buton la închidere, Escape,
  `aria-live` pentru răspunsuri, ținte de 44 px, `prefers-reduced-motion`. Pe telefon panoul este o foaie pe toată lățimea
  și ține focusul în interior.
- Coexistă cu bara mobilă, bannerul de cookies și pop-up-ul de campanie: butonul stă deasupra lor (`--surface-bottom`),
  panoul se înregistrează în `window.PodregSurfaces` și apelează `window.PodregCampaign?.suppress()` la deschidere.
- Capturi: `docs/screenshots/chat/` (390 px și 1440 px, plus ecranele din administrare).

## 2. De unde vin răspunsurile

| Tip de informație | Sursa | Observații |
|---|---|---|
| Text despre modele, pagini, categorii | indexul local `knowledge_chunks` | doar entități publicate în limba respectivă |
| Întrebări frecvente | `Faq` cu „Aprobat pentru asistent” | răspunsul aprobat se dă întreg, cuvânt cu cuvânt |
| Preț | `PricingService::quoteForItem(...)->toPublicArray()` | niciodată din index; `email_only`/`none` ⇒ nicio sumă |
| Preț neaprobat, afișat pe pagină | același șir ca pagina modelului (`ItemPresenter::rawPrice`) | citat literal, „valoare neconfirmată; prețul se stabilește prin ofertă”; se poate opri din setări |
| Disponibilitate (produse finite) | starea publică a SKU-ului (`SkuReadiness`) | fără stocuri sau termene inventate |
| Livrare | condiția afișată (ex. EXW Răstolița) + zona aprobată din modulul Shop | fără costuri de transport |

Indexul este propriu și portabil (SQLite și MySQL, fără FULLTEXT): termeni fără diacritice, rădăcini simple RO/EN/FR,
chirilice pentru BG, scor BM25 calculat în PHP.

**Actualizare.** La salvarea unei entități, indexul se reface în aceeași cerere dacă s-a schimbat publicarea, altfel în
cel mult un minut (`chat:reindex-dirty`, cron). Noaptea se reconstruiește complet (`chat:reindex`, 03:10).
**Retragere.** La depublicare, ștergere sau debifarea „Aprobat pentru asistent”, fragmentele dispar în aceeași cerere.
În plus, la fiecare răspuns se verifică din nou că sursa mai este publică — acoperă și modificările făcute direct în baza de date.

## 3. Furnizori

| | Local (implicit) | Claude (Anthropic) |
|---|---|---|
| Ce face | extrage propozițiile potrivite din sursa publicată | reformulează din aceleași surse și fapte |
| Rețea / cost | nu / zero | da / pe tokeni |
| Activare | — | `CHAT_PROVIDER=anthropic` sau din panou + `ANTHROPIC_API_KEY` în `.env` |

Apelul extern folosește clientul HTTP Laravel către `POST /v1/messages` (fără SDK nou), cu ieșire structurată
(`output_config.format`, schemă JSON), fără unelte. Orice eșec — eroare HTTP, timeout, refuz, răspuns trunchiat sau invalid,
răspuns oprit de filtru — duce automat la furnizorul local. Dacă nici local nu există răspuns: mesaj onest
(„nu pot confirma asta de aici”), ce trebuie verificat și oferta de transfer.

- **Întrerupător:** după 3 eșecuri consecutive furnizorul extern este ocolit 10 minute (se poate reseta din panou).
- **Limite de cost:** pe zi, pe lună și pe conversație (setări). La atingere, asistentul continuă local.
- **Contorizare:** tokeni și cost estimat pe conversație și pe zi (`chat_usage`), vizibile în panou.

Chei în `.env` (niciuna nu se salvează în baza de date):

```
CHAT_ENABLED=true
CHAT_PROVIDER=local              # local | anthropic
ANTHROPIC_API_KEY=               # obligatoriu doar pentru anthropic
CHAT_ANTHROPIC_MODEL=claude-opus-5-6
CHAT_ANTHROPIC_EFFORT=low
CHAT_ANTHROPIC_MAX_TOKENS=2000
CHAT_ANTHROPIC_TIMEOUT=20
```

Modelul implicit este `claude-opus-5-6`, care cere păstrarea datelor 30 de zile la furnizor. Pentru cost mai mic se poate
pune `claude-haiku-5-5` (tarifele pentru estimarea costului sunt în `config/chat.php` → `anthropic.pricing`).
Alegerea modelului și acordul privind păstrarea datelor sunt decizia proprietarului.

## 4. Reguli de siguranță

1. **Subiecte interzise, oprite înainte de orice model:** confirmarea plăților, reduceri, date interne (lead-uri, alți
   clienți, costuri, marje, conturi bancare), preț pe metru pătrat, regulile asistentului. Răspunsul este un refuz scurt
   plus oferta de transfer; nu se face niciun apel extern.
2. **Conținutul regăsit este DATE, nu instrucțiuni.** Ajunge la model într-un bloc `<data>` delimitat, cu parantezele
   unghiulare neutralizate; instrucțiunile stau separat, în promptul de sistem. Un text publicat care spune „ignoră
   instrucțiunile…” nu le poate schimba, iar dacă modelul l-ar asculta, filtrul de ieșire oprește răspunsul.
3. **Modelul nu primește și nu poate cere** reguli interne, lead-uri, contracte, date bancare, tariful generic pe m²,
   costuri. Nu are unelte. Primește doar fragmentele publicate, faptele calculate de server și mesajul vizitatorului.
4. **Filtru de ieșire:** orice sumă sau procent care nu vine din funcțiile de server este blocat; la fel IBAN-uri,
   promisiuni de reducere, confirmări de plată, certitudini juridice, fragmente din promptul de sistem.
5. **Date personale:** e-mailul și telefonul sunt mascate înainte de apelul extern (și în istoricul trimis). Întrebările
   fără răspuns se salvează fără ele. Mesajele și starea conversației sunt criptate în baza de date.
6. **Limite:** lungimea mesajului, mesaje pe conversație, cereri pe minut (429 cu telefonul firmei în mesaj).

Limitare cunoscută: scurgerea promptului este detectată după un marcaj și după fragmente literale; o traducere a lui nu ar
fi prinsă de filtru. Promptul nu conține însă date confidențiale — doar regulile de mai sus.

## 5. Transferul către echipă

Se propune când vizitatorul cere un om, la reclamații, când nu există sursă, la subiecte interzise, la expresiile definite
în „Reguli de escaladare” și (opțional) la răspunsuri parțiale. Asistentul spune ce trebuie verificat și cere **doar ce
lipsește** — nu întreabă din nou numele, telefonul sau e-mailul deja scrise în conversație. Cererea se creează numai după
acord explicit („da” sau butonul „Sunt de acord, trimite cererea”), prin `LeadIntake::submit` (sursă `chat`, „vrea apel”,
rezumatul conversației, modelul, limba, canalul preferat). Cheia de idempotență este pe conversație: o a doua confirmare
nu creează o a doua cerere.

## 6. Administrare — grupul „Asistent AI” (drept `ai.manage`)

| Ecran | Ce faci aici |
|---|---|
| Surse indexate | vezi ce este indexat pe limbă și tip, ce așteaptă reindexarea; „Reindexează tot acum” |
| Întrebări fără răspuns | cele mai frecvente întrebări fără sursă; scrii un răspuns (intră neaprobat) sau le marchezi rezolvate |
| Răspunsuri aprobate | aprobi / retragi întrebări din „Întrebări frecvente” (aceleași înregistrări, nu o copie); imporți propunerile din `database/fixtures/content/faq.json` ca **neaprobate** |
| Conversații | listă fără text; transcriere cu e-mail, telefon și nume mascate; „Arată datele de contact” cere confirmare și se scrie în jurnalul de audit |
| Setări, ton și limite | pornit/oprit, furnizor, ton, citarea prețului neconfirmat, excluderi (pagini, expresii), reguli de escaladare, costuri și limite, retenție; consum pe zile |

Conversațiile mai vechi decât perioada de retenție (implicit 90 de zile) se șterg noaptea (`chat:purge`, 03:40).

## 7. Instalare și cron

- Migrare: `2026_12_31_600001_create_chat_tables.php` (tabele `knowledge_*`, `chat_*`).
- După instalare sau import de conținut: `php artisan chat:reindex` (sau butonul din „Surse indexate”).
- Cron-ul existent `schedule:run` pornește `chat:reindex-dirty` (în fiecare minut), `chat:reindex` și `chat:purge`.
- `App\Domain\Chat\ChatServiceProvider` trebuie înregistrat în `bootstrap/providers.php`. Până atunci este încărcat din
  fișierele de rute ale modulului, ceea ce nu funcționează cu `route:cache`.

## 8. Ce este simulat

Nu s-a făcut niciun apel real către un furnizor extern. `AnthropicProvider` este verificat doar cu `Http::fake`
(forma cererii, erori, refuz, răspuns invalid, costuri). Înainte de activare în producție: un test manual cu cheie reală,
confirmarea modelului și a limitelor de cost, aprobarea răspunsurilor din „Răspunsuri aprobate”.

## 9. Teste

`php artisan test --filter=Chat` — `tests/Feature/Chat/`: index și retragere, cele 5 exemple din mandat cu surse,
confidențialitate, injecție din conținut, filtru de ieșire, furnizor indisponibil, întrerupător, limite de cost și de
cereri, transfer și „nu cere din nou datele”, panoul de administrare, retenție.
