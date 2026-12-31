# Decizii (ADR scurt)

| # | Data | Decizie | Motiv |
|---|------|---------|-------|
| 1 | 2026-12-30 | Laravel 13.x + PHP ≥ 8.3, Filament 5 / Livewire 4 pentru `/admin` | Versiune stabilă întreținută; Filament reduce timpul până la un CMS/CRM utilizabil de patron. cPanel trebuie să ofere PHP 8.3+ (de verificat pe cont). |
| 2 | 2026-12-30 | Bani în unități minore (`bigint`), `App\Support\Money`, rotunjire HALF_UP la 2 zecimale o dată pe linie calculată | Fără float; fără conversii valutare implicite (monede diferite ⇒ excepție). |
| 3 | 2026-12-30 | Ordinea calculului: preț pachet → opționale bifate cu preț aprobat (aceeași monedă și același regim TVA) → TVA o singură dată pe sumă. Reducerile (numai în oferte CRM) se aplică pe subtotal înainte de TVA. | Cerința „un singur serviciu de calcul”; evită taxarea dublă. |
| 4 | 2026-12-30 | TVA: `excluded` ⇒ TVA = rotunjit(net × cotă); `included` ⇒ net = rotunjit(brut / (1+cotă)); `unknown` ⇒ nu se afișează nicio cifră de TVA. Cota e configurabilă pe preț; nu presupunem o cotă. | Cota legală se confirmă cu beneficiarul. |
| 5 | 2026-12-30 | Valorile de forma `44,875` / `56.960` sunt tratate ca ambigue de `LegacyPriceParser` și blochează calculul până la confirmare manuală. Excepție: valorile confirmate explicit în mandat (§5) sunt introduse ca date pilot cu sursa notată. | Mandat §5. |
| 6 | 2026-12-30 | Tariful generic pe m² stă în `settings` (secret), folosit numai server-side, vizibilitate `email_only`; se folosește comercial doar după `pricing.generic_confirmed=true`. 375 EUR/m² doar în mod test. | Mandat §5. |
| 7 | 2026-12-30 | Outbox tranzacțional în DB + `outbox:process` din scheduler (cron cPanel), retry 1/5/15/60/180/720 min, apoi `dead` + tab „Netrimise”. | Fără worker permanent; cererea nu se pierde dacă SMTP cade. |
| 8 | 2026-12-30 | Contact separat de cerere (`contacts` 1—N `leads`); potrivire pe e-mail normalizat, apoi telefon. Lead-ul păstrează copia datelor trimise. | Același om poate cere mai multe modele fără pierderea istoricului. |
| 9 | 2026-12-30 | Traduceri pe câmp în coloane JSON + `published_locales` per entitate | Simplu pe shared hosting; o limbă nepublicată nu apare (nici în hreflang/sitemap). |
| 10 | 2026-12-30 | URL-urile publice păstrează bara finală și slug-urile WordPress; RO la rădăcină, `/en/`, `/fr/`, `/bg/` | Migrare fără pierderi; 301 doar unde e inevitabil. |
| 11 | 2026-12-30 | DB în UTC; afișare și programări de campanie în `Europe/Bucharest` | Evită ambiguitățile DST; importul vechi convertește din ora României. |
| 12 | 2026-12-30 | Referințele vechi rămân în `_kit/` (ignorat de git) și în ZIP-ul original; nu intră în `public/` sau în pachete | Mandat §1. |
| 13 | 2026-12-31 | **Datele se preiau identic cu site-ul live** (instrucțiunea proprietarului): texte, titluri, denumiri, cifre, ordinea galeriilor și șirul exact al prețului (`prices.raw_source_value`) se importă literal, fără rescriere. Anomaliile se raportează ca propuneri editoriale în `docs/MIGRATION.md`, nu se corectează în date. Calculul automat rămâne blocat pentru valorile cu separator ambiguu: prețul se afișează exact ca pe site, dar nu intră în devizul calculat până la confirmare. | Fidelitatea migrării are prioritate; siguranța comercială (§5) se păstrează prin separarea afișării de calcul. |
