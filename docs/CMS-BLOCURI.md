# Blocuri de conținut (contract CMS ↔ site public)

Sursa unică: `App\Domain\Cms\BlockRegistry` (definiții, validare, normalizare). Formularul din admin
(`App\Filament\Forms\BlockBuilder`) și randarea publică trebuie să folosească exact aceste tipuri și câmpuri.

## Stocare

Coloana `blocks` (JSON) de pe `catalog_items`, `pages`, `categories`, **pe limbă**:

```json
{"ro": [
  {"type": "rich_text", "enabled": true,  "data": {"html": "<p>…</p>"}},
  {"type": "gallery",   "enabled": false, "data": {"media_ids": [12, 13], "layout": "grid"}}
]}
```

- Ordinea din listă = ordinea de afișare.
- `enabled: false` = blocul **nu se afișează**, dar datele rămân (dezactivarea nu șterge nimic). Randarea publică sare peste el.
- Un bloc dezactivat nu este validat (poate fi incomplet); unul activ incomplet blochează salvarea, cu mesaj în română.
- Cheie opțională `source`: blocul **exact așa cum a fost importat de pe site-ul vechi** (vezi mai jos). Nu se afișează și nu se modifică.
- Tot textul este curățat la salvare: câmpurile `html`/`a` trec prin `HtmlSanitizer::clean()` (listă albă de taguri),
  restul prin `HtmlSanitizer::text()` (fără HTML), adresele prin `HtmlSanitizer::safeUrl()`.
  Randarea poate afișa `html` și `a` cu `{!! !!}`; **toate celelalte câmpuri se afișează cu `{{ }}`**.

## Blocuri importate de pe site-ul vechi

Importul scrie blocurile în forma lui („plată”: `{"type":"rich_text","heading":{…},"html":"…"}`, `{"type":"gallery","images":[…]}`,
`{"type":"cta","label","url"}`, `{"type":"embed","src"}`, `{"type":"faq","items":[{"question","answer"}]}` …).
`BlockRegistry::normalize()` le recunoaște și le aduce la contractul de mai sus **fără să piardă nimic**:

- blocul importat rămâne integral în `source`;
- textul (`html`) rămâne octet cu octet; titlul blocului devine `<h2>…</h2>` în fața textului;
- un tabel cu mai mult de două coloane devine `table` (nu se înghesuie în `specs_table`);
- ce nu poate fi afișat (galerie fără nicio fotografie descărcată, `embed` de la alt furnizor decât YouTube/Vimeo/Facebook — ex. hartă Google,
  tip necunoscut) rămâne salvat, dar cu `enabled: false`.

**Randarea publică trebuie să treacă lista prin `BlockRegistry::normalize()` înainte de afișare** (altfel blocurile importate, încă neatinse
în CMS, nu au cheia `data`). După prima salvare din CMS, blocurile sunt stocate direct în forma contractului.

## Text păstrat identic („datele identic cum sunt pe site”)

- `HtmlSanitizer::clean()` întoarce textul **neschimbat, octet cu octet**, când nu are nimic de eliminat (diacritice, entități, tabele, liste,
  linkuri, imagini cu `srcset`, clase WordPress, `id`, `style="text-align:…"`). Elimină doar ce e periculos (script, atribute `on*`,
  `javascript:`, iframe, stiluri arbitrare).
- Editorul vizual rescrie HTML-ul pe care îl încarcă. De aceea (`App\Filament\Forms\HtmlField`): textul pe care editorul l-ar strica
  (figuri cu legendă, tabele în `figure` etc.) se editează ca **sursă HTML**; restul se editează vizual, iar o salvare fără modificări
  păstrează șirul stocat exact.
- Câmpurile simple (titlu, rezumat, liste) nemodificate se scriu înapoi exact cum erau. Cheile SEO pe care formularul nu le editează
  (`legacy_canonical`, `robots`, `og_*` din import) se păstrează.
- Prețuri: `prices.raw_source_value` (șirul exact de pe site) apare în listă și în formular („Pe site scrie exact: …”) și nu poate fi rescris.

## Tipuri

| `type` | `data` | Observații pentru randare |
|---|---|---|
| `rich_text` | `html` | HTML curățat: `p, br, hr, h2–h4, strong/b, em/i, u, s, sub, sup, small, mark, span, ul, ol, li, blockquote, figure, figcaption, a[href,title,target,rel], img[src,alt,width,height,loading], table, thead, tbody, tr, th, td`. Fără `style`, `class`, `script`, `iframe`. |
| `gallery` | `media_ids[]`, `layout` (`grid` \| `carousel` \| `masonry`) | `Media::whereIn('id', …)`, păstrează ordinea din `media_ids`. Folosește `$media->url(960)`, `$media->srcset()`, `$media->srcset(webp: true)`, `alt`/`caption` pe limbă, `focal_x/focal_y` pentru `object-position`. |
| `specs_table` | `rows[[label, value]]` | Tabel cu două coloane (date tehnice suplimentare). |
| `table` | `head[]`, `rows[][]` | `head` poate fi gol (fără antet). Celulele sunt text simplu. |
| `faq` | `items[{q, a}]` | `q` text, `a` HTML curățat. Potrivit pentru `FAQPage` JSON-LD. |
| `cta` | `title`, `text`, `button_label`, `button_url`, `style` (`primary` \| `secondary`) | `button_url`: cale internă (`/contact/`), `https://…`, `tel:`, `mailto:`. |
| `video` | `media_id` **sau** `embed_url`, `poster_media_id`, `title` (opțional) | Fișier propriu (mp4/webm): **poster obligatoriu** (`poster_media_id` sau posterul fișierului). `embed_url` este acceptat doar pentru YouTube/Vimeo/Facebook. |
| `embed` | `provider` (`youtube` \| `vimeo` \| `facebook`), `url` | Singurul loc unde apare `iframe`. Adresa iframe-ului se obține **numai** cu `BlockRegistry::embedSrc($provider, $url)` (întoarce `null` dacă adresa nu e validă → nu randa nimic). Încarcă după consimțământ / la click (fațadă cu poster), `loading="lazy"`. |
| `reviews` | `review_ids[]` | Afișează doar recenziile `is_approved = true` cu `source_url` (link „Vezi sursa”). Nu există notă/steluțe. |
| `banner` | `title`, `text`, `media_id`, `link` | Banner în pagină (diferit de bannerele de sit din tabela `banners`). |
| `price_note` | `text` | Notă lângă preț (ce include / ce nu include). Nu conține sume. |
| `form` | `form` (`contact` \| `model` \| `logistics`) | Inserează formularul corespunzător; `model` preia modelul paginii curente. |

## Helperi

```php
BlockRegistry::normalize($blocks);          // listă curată {type, enabled, data}
BlockRegistry::validate($blocks);           // ['0.button_url' => 'mesaj', …] — doar blocurile active
BlockRegistry::embedSrc('youtube', $url);   // https://www.youtube-nocookie.com/embed/ID sau null
BlockRegistry::mediaIds($blocks);           // id-urile media folosite (pentru eager-load)
```

Exemplu de randare:

```blade
@foreach (BlockRegistry::normalize($entity->blocks[$locale] ?? []) as $block)
    @continue(! $block['enabled'])
    @includeIf('blocks.'.$block['type'], ['data' => $block['data']])
@endforeach
```

## Alte structuri definite de CMS

- **SEO** pe entitate: `seo = {"ro": {"title", "description", "og_media_id", "noindex"}}` (chei goale lipsesc).
- **Liste pe limbă** la modele (`includes`, `excludes`, `conditions`): `{"ro": ["rând 1", "rând 2"]}`.
- **Media pe entitate** (pivot `mediables.collection`): `hero`, `exterior`, `interior`, `gallery`, `plan`, `video`, `document`
  (`MediaLibrary::collections($entity)` → `['exterior' => [id, …]]`).
- **Bannere de sit**: `Banner::visible($placement, $locale)`; plasări `top_bar`, `home`, `category`, `model`; stiluri `info`, `accent`, `campaign`.
- **Setări**: `setting('company.name' | legal_name | cui | reg_com | street | locality | county | postal_code | phone | email |
  founding_year | map_url | social_urls[] | schedule{locale})`, `setting('site.cta_label' | cta_text | footer_text | footer_note){locale}`,
  `setting('site.cta_url')`. Valorile necompletate sunt `null` — nu afișa nimic în locul lor.
- **Previzualizare ciornă**: ruta semnată `cms.preview` (30 min, `noindex`). Dacă `PageController` expune
  `preview(Request $request, Model $entity)`, previzualizarea folosește șablonul public real; altfel un șablon intern simplu.
