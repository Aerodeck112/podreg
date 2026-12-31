# PODREG — sistem de design (UI public)

Sursa de adevăr: `resources/css/tokens.css` (tokenuri), `resources/css/app.css` (componente),
`/_styleguide/` (intern, noindex; disponibil doar în afara producției sau autentificat) și `App\View\Contrast` (tabelul de contrast calculat).

## 1. Direcție
- Păstrăm caracterul podreg.ro: fundal verde-cețos, lemn în fotografii, DM Sans, verdele din logo.
- Aliniere la stânga, colțuri aproape drepte (3 px), fără carduri rotunjite și fără umbre decorative.
- Semnătura: îmbinarea „coadă de rândunică” dintre cele două uși de decizie din primul ecran. Restul paginii rămâne liniștit.
- Fotografii: doar reale, de pe podreg.ro. Unde lipsesc, apare un cadru neutru marcat „fotografie în curs de import”.

## 2. Culori — de unde vin
| Token | Valoare | Proveniență |
|---|---|---|
| `--c-mist` | `#EBF0ED` | tema live (fundal) |
| `--c-paper` | `#FFFFFF` | tema live (fundal alternativ) |
| `--c-line` | `#D0D5D1` | tema live (borduri) — doar decorativ |
| `--c-ink` | `#1C1F1B` | tema live (titluri) |
| `--c-night` | `#1C1E1D` | tema live (schema închisă) |
| `--c-lime` | `#AFBB42` | tema live (accent) — doar pe fundal închis sau ca suprafață cu text închis |
| `--c-amber` | `#DFB45F` | tema live (secundar) — decorativ |
| `--c-forest` | `#173F2D` | reper plugin (acțiune principală); apropiat de verdele din logo `#0E4C1E` |
| `--c-fir` | `#2D6548` | reper plugin (hover/linkuri) |
| `--c-cream` | `#F4F0E7` | reper plugin (panouri) |
| `--c-sage` | `#DCE5DD` | reper plugin (etichete) |
| `--c-muted` | `#56615A` | derivat: reperul `#68746B` are 4,24:1 pe `--c-mist` (sub AA), deci a fost închis |
| `--c-line-strong` | `#727D75` | derivat: contur de câmp cu minimum 3:1 |

Constatări față de live: textul curent al temei (`#797C7F` pe `#EBF0ED`, 3,64:1) și linkurile lime pe alb (2,1:1) nu trec AA și nu au fost preluate ca atare.
Reperele pluginului `#1E2C23` (text) și `#68746B` (text secundar) nu apar în tema live; primul a fost înlocuit cu `#1C1F1B` din live, al doilea cu `--c-muted`.

Contrast: perechile folosite pentru text trec WCAG 2.2 AA (≥ 4,5:1; ≥ 3:1 pentru text mare și componente). Tabelul complet, calculat, este în `/_styleguide/`.
Nu se folosesc pentru text: lime pe fundal deschis (1,82:1), `--c-line` ca unic indicator (1,49:1).

## 3. Tipografie
- DM Sans variabil, găzduit local (`@fontsource-variable/dm-sans`, subseturi latin + latin-ext). Fără Google Fonts la rulare.
- Scară: `--fs-xs` … `--fs-3xl`, titluri 600–700 cu spațiere negativă mică; text curent 1rem/1,6; rânduri sub 75 de caractere.
- Fără majuscule forțate pe etichete; un singur H1 pe pagină.

## 4. Spațiere, forme, straturi
- Spațiere `--s-1` … `--s-9` (bază 4 px); rază `--r` 3 px; ținte tactile `--tap` 44 px (minimum 24 px pentru linkuri izolate).
- Straturi (`--z-*`): header < bară de acțiune < tray comparație < banner cookie < chat < popup < lightbox.
- `--surface-bottom`: înălțimea ocupată jos de suprafețele fixe; folosită la `scroll-padding-bottom` și de widgetul de chat.

## 5. Suprafețe: `window.PodregSurfaces`
`register(name, {el, layer, priority, blocks})`, `show(name)`, `hide(name)`, `suppress(name, reason)`, `whenFree(cb)`, `isBlocked()`, `bottom()`, `refresh()`, `z(layer)`.
Reguli: o singură bară mobilă contextuală; bannerul de cookie are prioritate și ascunde bara cât e deschis; popupurile de campanie și chatul folosesc `whenFree()` și `bottom()` ca să nu se suprapună.

## 6. Consimțământ și măsurare
- `window.PodregConsent`: cookie `podreg_consent` (`all` | `necessary`). Scripturile opționale se scriu `type="text/plain" data-consent="analytics|marketing"` și pornesc doar după acord.
- `window.podregTrack(event, params)`: elimină e-mail, telefon, nume și orice valoare care arată ca date personale; trimite în `dataLayer` doar cu acord; emite mereu `podreg:track` pe `document`.

## 7. Mișcare
- Fără preloader, fără blocarea scrollului. O singură secvență orchestrată: „De la buștean la casă” (sincronizată cu scrollul, cu butoane înainte/înapoi și pauză).
- `prefers-reduced-motion`: scena devine listă statică, duratele devin 1 ms.

## 8. Contractul layoutului
`<x-layouts.public>` — proprietăți: `title`, `description`, `noindex`, `canonical`, `alternates`, `bodyClass`, slot `head`; opțional `:seo` (`App\Domain\Seo\Meta`), `:image`, `<x-slot:actionBar>`, `:action-bar="false"`, `bar-hide-over`.
Include: `@stack('head')`, `@stack('scripts')`, `@includeIf('shop.partials.campaign')`, `@includeIf('chat.widget')`.

## 9. Reguli de conținut în UI
- Prețul ajunge în pagină doar prin `QuoteResult::toPublicArray()`. Mereu împreună cu „fără TVA / cu TVA” și condiția de livrare.
- Tipul construcției și stadiul de livrare se afișează separat pe carduri.
- Fișa tehnică arată doar câmpurile cunoscute.
- Configuratorul generic nu afișează niciodată tarif sau total; estimarea pleacă doar pe e-mail.

## 10. Buget de performanță (build curent)
CSS 11,1 KB gzip; JS inițial 4,3 KB gzip (app + runtime), module la cerere 0,3–1,9 KB; Leaflet (43 KB gzip) se încarcă doar la click pe hartă.

## 11. Conținut importat „ca pe site” (decizia #13)
- `App\View\Content::sections()` transformă lista de blocuri în secțiuni, **în ordinea originală**. Acceptă ambele forme: forma plată a
  importului și contractul CMS (`{type, enabled, data, source}`); un bloc importat needitat se citește din `source`, unul editat din `data`.
- Randare: `resources/views/public/partials/content.blade.php`. O fotografie + text = rând pe două coloane; mai multe fotografii = galerie
  cu lightbox (`partials/gallery.blade.php`), în ordinea de pe site, cu `alt`/legendă.
- Titluri: primul titlu de nivel 1 al paginii vechi este H1-ul paginii noi (o singură dată); restul titlurilor de nivel 1 devin H2.
- Nu se afișează: contoarele de slider ale builder-ului (`{{total_slide_count}}`), butoanele către pagini care nu există aici
  (ex. `/our-process/`), scripturile externe necunoscute (widgetul vechi de chat). Linkurile absolute `podreg.ro` devin căi locale.
- Conținut extern (tur virtual CloudPano) și filmul propriu: fațadă cu buton; scriptul / playerul pornește doar la click.
- Preț neaprobat cu `raw_source_value`: șirul exact, cu mențiunea „preț afișat ca pe site; devizul calculat necesită confirmare”
  (`[data-price-raw]`); fără `Product/Offer`, fără calcul; devizul rapid arată „Necesită ofertă”. Preț aprobat: comportamentul obișnuit.
- Structura nouă rămâne strat peste original: primul ecran cu cele două decizii (homepage), panoul de preț + formularul contextual
  (model), formularele noi (contact, configurator), tipul construcției lângă fiecare model din lista categoriei.
- Stadiul livrării apare doar când a fost confirmat (importul pune o valoare implicită, marcată în `spec_sources._import`).
- Imagini: `Media` importată (`srcset` 480/960/1600 + WebP, dimensiuni rezervate, `loading="lazy"`). În `public/img/site/` au rămas doar
  logo-ul și trei fotografii folosite de primul ecran de rezervă și de scena de atelier.
