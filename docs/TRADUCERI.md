# Traduceri EN / FR / BG — stare, reguli, revizie

Stare: **pregătite, nepublicate** · Actualizat: 2026-12-31

Interfața publică este tradusă integral în engleză (britanică), franceză și bulgară. **Nicio limbă nu este activată**: `site.published_locales` rămâne `['ro']` până la revizia nativă. Traducerile sunt făcute cu dicționarul din `docs/DICTIONAR-TEHNIC.md`, fără traducător nativ: sunt o bază de lucru corectă terminologic, nu text gata de publicat.

## 1. Stare pe limbă

Cifre din `php artisan podreg:i18n:audit` (2026-12-31).

| | EN | FR | BG |
|---|---|---|---|
| Chei text (`lang/<limbă>.json`) | 815 | 815 | 815 |
| Chei publice folosite în cod / traduse | 815 / 815 | 815 / 815 | 815 / 815 |
| Acoperire interfață publică | 100 % | 100 % | 100 % |
| Chei în fișierele PHP (`lang/<limbă>/*.php`) | 465 | 465 | 465 |
| Chei lipsă · în plus · placeholdere diferite · goale | 0 · 0 · 0 · 0 | 0 · 0 · 0 · 0 | 0 · 0 · 0 · 0 |
| Revizie nativă | de recitit | **obligatorie** | **obligatorie** |
| Publicată | nu | nu | nu |

Fișiere PHP pe limbă (aceleași chei în `ro`, `en`, `fr`, `bg`): `validation` (182), `offers` (111), `chat` (99), `shop` (37), `mail` (26), `passwords` (5), `auth` (3), `pagination` (2).

Ce acoperă: paginile publice, configuratorul, formularele și validările, coșul / verificarea livrării / comanda, e-mailurile către client, documentele de ofertă și de comandă, ghidul de amplasare (PDF), asistentul, bannerul de cookies, 404 / 410, textele alternative de interfață.

Ce rămâne în română, intenționat:

- administrarea (`/admin`, Filament) și instalatorul;
- e-mailurile către echipă (`*_internal`, `lead.internal_notification`, `order.bank_account_changed`) — subiectele au totuși traducere, pentru paritatea cheilor;
- jurnalele CRM și notele interne;
- bara de previzualizare pentru editor din layoutul public.

## 2. Ce NU este tradus aici: conținutul din baza de date

Fișierele `lang/` conțin doar interfața. Titlurile, descrierile, pachetele, opțiunile, paginile și întrebările frecvente stau în baza de date, pe limbă, și se traduc din administrare. O entitate apare într-o limbă numai dacă limba este în `published_locales` și câmpurile ei sunt completate.

Câmpuri care apar acum în română pe o pagină de model publicată în altă limbă (verificat pe Poiana Mărului în EN) și trebuie traduse din administrare înainte de publicare:

- pachetul de bază: „Pachet de automontaj (kit), EXW Răstolița”, rezumatul și lista „ce primești”;
- opțiunile modelului: „Terasă 30 m²”, „Vreau să modific planul”, nota „Terasa este opțională…”;
- rezumatul modelului („Cabană din lemn masiv, 114 m² construiți…”).

## 3. Regula de activare a unei limbi

O limbă se adaugă în `site.published_locales` **numai** după toți pașii de mai jos. Până atunci `/en/`, `/fr/`, `/bg/` răspund 404 (nu redirecționează la prima pagină).

1. Revizie nativă a `lang/<limbă>.json` și a fișierelor `lang/<limbă>/*.php`, cu termenii din secțiunea 5 hotărâți.
2. Validare juridică a textelor comerciale (TVA, avans, condiții de plată, termeni) pentru piața respectivă.
3. `php artisan podreg:i18n:audit --fail-on-missing` fără chei lipsă.
4. `php artisan test --filter=I18n` verde.
5. Conținutul din baza de date tradus pentru paginile care se publică (secțiunea 2).
6. Termenii din `glossary.json` marcați `aprobat: true` pentru limba respectivă.

Activarea înseamnă adăugarea limbii în setarea `site.published_locales` și o decide proprietarul. Ordinea recomandată: EN, apoi FR, apoi BG.

## 4. Cum se lucrează

- Textul românesc este cheia: `__('Trimite cererea')`. Traducerea se adaugă în `lang/en.json`, `lang/fr.json`, `lang/bg.json`, cu aceeași cheie.
- Textele structurate (e-mail, ofertă, magazin, asistent, validare) au chei pe fișier: `lang/ro/mail.php` și perechile lui.
- Placeholderele (`:name`, `:min`, `:attribute`) se păstrează identic. La fel HTML-ul.
- Nu se traduc: PODREG, EXW, Tiny House, numele de modele, toponimele românești (Răstolița, Mureș, Poiana Mărului, Călimani).
- Formule: FR „vous”; BG forma de politețe, cu „Вие / Ви / Вашият” scrise cu majusculă; EN britanică („lorry”, „storey”, „favourites”, „postcode”).
- Traducerea nu adaugă promisiuni și nu îndulcește condiții: „fără TVA”, „Necesită ofertă”, „se calculează separat”, „nu este ofertă fermă” rămân la fel de ferme. Testul `test_firm_commercial_terms_stay_firm` păzește câteva dintre ele.

### Comanda de audit

```
php artisan podreg:i18n:audit                    # raport pe limbă
php artisan podreg:i18n:audit --fail-on-missing  # cod 1 dacă lipsește ceva în zona publică (CI)
php artisan podreg:i18n:audit --hardcoded        # toate șirurile vizibile suspecte
php artisan podreg:i18n:audit --locale=fr -v     # o singură limbă, liste complete
php artisan podreg:i18n:audit --json             # raport pentru unelte
```

Ce verifică: cheile din `__()`, `trans()`, `trans_choice()`, `@lang`, `@choice`, `Lang::get()` din `app/` și `resources/views/`; cheile lipsă și cele nefolosite pe limbă; paritatea fișierelor PHP față de `lang/ro`; placeholderele; valorile goale; textul vizibil din șabloanele publice care nu trece prin `__()`; literalele românești din `resources/js`.

Etichetele care ajung în `__()` printr-o variabilă (țări, stările comenzii, motivele de livrare, enumerările cu `label()`) sunt declarate în `Audit::DYNAMIC`. O etichetă nouă de acest fel se adaugă acolo; altfel auditul o raportează ca „apel dinamic nerezolvat”.

Șirurile „suspecte” rămase (18) sunt cunoscute și nu ajung la vizitator: textele de rezervă din JavaScript (cele reale vin traduse din Blade, prin `data-txt-*`) și bara de previzualizare a editorului.

## 5. Termeni care necesită revizie nativă

### Franceză

| RO | Folosit acum | De hotărât |
|---|---|---|
| avans | acompte | „acompte” sau „arrhes” — regim juridic diferit; validare juridică |
| ofertă | offre | „offre” sau „devis” — în Franța „devis” acoperă și oferta fermă |
| deviz | devis détaillé | se suprapune cu „devis” = ofertă; vezi rândul de sus |
| deviz orientativ / estimare | estimation indicative | — |
| necesită ofertă | sur devis | folosește „devis” deși oferta este „offre”; de aliniat |
| necesită cotare (logistică) | cotation nécessaire / nécessite une cotation | termen de transport; de confirmat |
| fără TVA / TVA inclus | HT / TVA incluse | „TTC” în loc de „TVA incluse”, dacă se preferă |
| suprafață construită | emprise au sol | definiție legală proprie în Franța |
| suprafață utilă | surface habitable | definiție legală proprie; alternativă „surface utile” |
| suprafață desfășurată | surface de plancher | definiție legală proprie |
| „114 m² construiți / utili / desfășurați” | „d’emprise au sol / habitables / de surface de plancher” | sufixe după cifră; de recitit în context |
| pachet (de automontaj) | kit (en auto-montage) | „pachet” și „kit” sunt redate la fel |
| automontaj | auto-montage | alternativă „à monter soi-même” |
| asamblare de probă | montée à blanc | termen de atelier; de confirmat |
| grindă (perete) / grindă (structură) | madrier / poutre | alegerea depinde de context; de recitit fiecare apariție |
| cabană | chalet | — |
| căsuță de grădină | abri de jardin | alternativă „chalet de jardin” |
| foișor | kiosque de jardin | alternativă „gloriette” |
| observator | mirador | — |
| proiect executat / lucrare | réalisation | — |
| amplasare | mise en place / implantation | două sensuri (așezarea casei / poziția pe teren) |
| predare | remise | la EXW: „remise à l’atelier” |
| instalații | réseaux | alternativă „installations techniques” |
| persoană fizică / juridică | particulier / personne morale | — |
| județ | département | echivalare aproximativă; în adresă rămâne „jud.” |
| storno / stornare | annulation d’écriture | termen contabil; vizibil doar echipei |
| termeni și condiții | conditions générales | „CGV” dacă textul juridic se numește așa |
| dovada transferului | justificatif de virement | — |
| detalii plată (câmpul din ordinul de plată) | motif du virement | — |
| consultant | conseiller | — |

### Bulgară

| RO | Folosit acum | De hotărât |
|---|---|---|
| avans | авансово плащане | alternativă „капаро” — regim juridic diferit |
| fără TVA / TVA inclus | без ДДС / с включен ДДС | — |
| CUI / cod fiscal | ЕИК (CUI) / данъчен номер (ЕИК) | echivalare aproximativă între sisteme fiscale |
| Nr. Registrul Comerțului | № в Търговския регистър | — |
| suprafață construită | застроена площ | definiție legală proprie |
| suprafață desfășurată | разгъната застроена площ (РЗП) | definiție legală proprie |
| suprafață utilă | полезна площ | — |
| deviz | сметка / подробна сметка | dicționarul propune „количествено-стойностна сметка”; forma scurtă e folosită în interfață |
| estimare | ориентировъчна оценка / оценка | — |
| necesită ofertă | по запитване | — |
| necesită cotare | изисква оферта | se suprapune cu „ofertă” |
| kit | комплект | — |
| pachet | пакет | — |
| automontaj | самостоятелен монтаж | — |
| premontaj | предварителен монтаж | — |
| atelier | цех | alternativă „работилница” |
| cabană | вила | alternativă „хижа” |
| foișor | беседка | — |
| observator | наблюдателница | dicționarul notează „ловна чакало” — de validat |
| tâmplar / dulgher | дограмаджия / дърводелец | — |
| tâmplărie | дограма | — |
| amplasare | поставяне | — |
| suport (al casei) | основа | — |
| racordare | присъединяване | — |
| județ | окръг (în text) / област (în formular) / окр. (în adresă) | de unificat |
| Răstolița, Mureș, Călimani | lăsate în alfabet latin | transliterarea (Ръстолица, Муреш) — de hotărât de proprietar |
| la cheie | „до ключ“ | apare doar în negație („nu este casa la cheie”) |
| butoane | forma de politețe („Изпратете”, „Запазете”) | unele interfețe folosesc forma scurtă; de confirmat |
| Вие / Ви / Вашият | cu majusculă | uzual în corespondență; în interfață se poate scrie cu literă mică |
| storno | сторниране | vizibil doar echipei |

### Engleză (de recitit de un vorbitor nativ)

- „timber / log / beam”: „solid timber”, „beam” (element), „log” doar pentru buștean.
- „built footprint area”, „usable floor area”, „gross floor area”.
- „quotation” (ofertă), „indicative estimate” (estimare), „cost breakdown” (deviz), „Quote required” (eticheta „Necesită ofertă”).
- „deposit” (avans), „balance due” (rest de plată), „receipt” (încasare), „reversal” (storno).
- „cabin” (cabană), „garden cabin”, „gazebo”, „observation tower”.
- „county Mureș” în adresa atelierului (cheia „județul” servește și ca nume de câmp).

## 6. Probleme cunoscute

1. **Validarea prin `/api/leads` răspunde în română indiferent de limba paginii.** Formularul cu JavaScript trimite la `/api/leads`, rută fără prefix de limbă; `LeadRequest` validează înainte ca `LeadController` să citească câmpul `locale`. Formularul clasic (`/<limbă>/cerere/`) răspunde corect, în limba paginii. Remediu propus (în `LeadRequest::prepareForValidation()`): dacă `locale` din cerere este o limbă configurată, `app()->setLocale()` înainte de validare. Nu a fost aplicat aici: schimbă logica unui fișier al modulului public. De rezolvat înainte de activarea oricărei limbi.
2. **Cheia „județul” are două roluri** (numele câmpului de facturare și eticheta din adresa atelierului). În EN iese „county Mureș”. De despărțit în două chei.
3. **Cheile-fragment** („construiți”, „utili”, „desfășurați”, „pentru”, „de la”, „a fost anulată.”) se lipesc de o cifră sau de un nume. Ordinea cuvintelor diferă între limbi; un revizor trebuie să le citească în pagină, nu în fișier.
4. **Rezumatul erorilor din răspunsul JSON** („(and :count more errors)”) vine din Laravel și nu are traducere; interfața nu îl afișează.
5. **Numele limbilor și sluguri-le paginilor de sistem** (`log-cabin-configurator`, `configurateur-chalet-bois`, `konfigurator-darveni-kashti`…) sunt în `Urls::SYSTEM` și țin de planul SEO, nu de aceste fișiere.

## 7. Teste

`php artisan test --filter=I18n` — `tests/Feature/I18n/`:

- `I18nLangFilesTest`: JSON valid; aceleași chei în EN / FR / BG; nicio valoare goală; placeholdere și HTML identice cu sursa; fișierele PHP oglindesc `lang/ro`; `lang/ro/validation.php` acoperă toate regulile Laravel 13; BG este în chirilice; EN și FR nu conțin resturi românești; numele proprii și toponimele sunt păstrate; condițiile comerciale ferme; auditul nu raportează chei lipsă și eșuează pentru o limbă fără traduceri.
- `I18nPublicPagesTest`: implicit `/en/`, `/fr/`, `/bg/` răspund 404; cu cele patru limbi activate în test, șapte pagini de sistem pe limbă răspund 200, au `lang` corect și nu conțin texte românești de interfață (listă de control și diacritice românești în afara numelor proprii); termenii din dicționar apar în configurator; tariful generic nu apare; validarea formularului clasic răspunde în limba paginii; mesajele generale Laravel sunt localizate; e-mailul de confirmare se randează în limba cererii, cu subiect și condiții ferme traduse.
