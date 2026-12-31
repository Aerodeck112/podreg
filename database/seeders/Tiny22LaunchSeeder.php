<?php

namespace Database\Seeders;

use App\Domain\Cms\MediaLibrary;
use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\SkuChecklist;
use App\Models\Media;
use App\Models\Price;
use App\Models\Shop\Campaign;
use App\Models\Shop\Sku;
use App\Models\Shop\TermsVersion;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Tiny House PODREG – 22 m² | Ofertă de lansare 2027 — DATELE REALE furnizate de proprietar la 2026-12-31.
 * Sigur pentru producție și idempotent: a doua rulare nu suprascrie ce s-a modificat între timp din admin
 * (reaplicare completă numai cu TINY22_LAUNCH_FORCE=1). Nu conține nicio cifră sau dotare care nu apare în ofertă:
 * ce nu a fost furnizat rămâne NULL și nu apare pe pagină (vezi docs/CHECKLIST-TINY22.md).
 *
 * Regula de plată (decizia proprietarului, 2026-12-31: „Avans 5000 RON, fără termen de rezervare”): avans fix de
 * 5.000 RON, fără conversie valutară (prețul rămâne în EUR), rezervare care nu expiră automat. Se aplică o singură dată
 * (`tiny22.payment_rule_seeded_at`), și pe o bază în care datele de lansare existau deja.
 *
 * NU introduce: cont bancar / IBAN, termeni aprobați, garanție, tarife de transport, prețul de după lansare. Până când
 * contul în RON și termenii sunt introduși și aprobați în admin, pagina arată prețul și primește cereri (LeadIntake),
 * fără comandă cu transfer.
 */
class Tiny22LaunchSeeder extends Seeder
{
    public const SOURCE = 'ofertă proprietar 2026-12-31';

    public const NAME = 'Tiny House PODREG – 22 m²';

    public const PAYMENT_SOURCE = 'decizie proprietar 2026-12-31: „Avans 5000 RON, fără termen de rezervare”';

    /** Apare pe pagină numai cât timp comanda cu transfer este deschisă; „:avans” vine din fișa produsului. */
    public const FAQ_RESERVE = ['transfer' => true, 'q' => 'Cum rezerv?',
        'a' => 'Plasezi comanda pe site și virezi avansul de :avans prin transfer bancar, cu referința comenzii. Rezervarea devine fermă după ce confirmăm încasarea. Restul de plată se achită conform contractului, după scăderea avansului.'];

    /** fișier => [colecție, cheie stabilă, focal_y, alt] — texte alternative descriptive; imaginile sunt „de prezentare”. */
    private const IMAGES = [
        '01-exterior-fata-terasa.jpg' => ['hero', 'shop:tiny22:01', 0.62, 'Tiny House PODREG de 22 m² văzut din față: placare din lemn cu accente negre, fereastră mare cu ușă vitrată și terasă cu trepte'],
        '02-exterior-iarna-piloni.jpg' => ['gallery', 'shop:tiny22:02', 0.66, 'Tiny House PODREG de 22 m² amplasat pe piloni, iarna, cu munți împăduriți în fundal'],
        '04-exterior-sasiu-mobil.jpg' => ['gallery', 'shop:tiny22:04', 0.56, 'Tiny House PODREG de 22 m² amplasat pe șasiu mobil, văzut din lateral, cu trepte din lemn la intrare'],
        '05-exterior-iarna-terasa.jpg' => ['gallery', 'shop:tiny22:05', 0.52, 'Tiny House PODREG de 22 m² pe timp de iarnă, la apus, cu lumini calde la streașină și terasă în față'],
        '06-interior-soba.jpg' => ['gallery', 'shop:tiny22:06', 0.55, 'Interiorul casei, cu pereți și tavan din lemn, ușă vitrată și fereastră mare spre exterior; imagine de prezentare cu sobă și loc de luat masa'],
        '03-plan-760x290.jpg' => ['plan', 'shop:tiny22:03', null, 'Plan 3D al Tiny House PODREG de 22 m², cu cotele 7,60 m × 2,90 m: zonă de zi, chicinetă și baie cu spațiu de duș (compartimentare orientativă)'],
    ];

    public function run(): void
    {
        $this->call(Tiny22DraftSeeder::class); // SKU-ul separat, checklistul și campania (toate goale) există sigur
        $sku = Sku::tiny22();
        $first = ! Settings::get('tiny22.launch_seeded_at') || (bool) env('TINY22_LAUNCH_FORCE', false);
        $approver = User::where('role', 'superadmin')->where('is_active', true)->orderBy('id')->first();

        if ($first) {
            $this->product($sku);
            $this->price($sku, $approver);
            $this->checklist($sku);
            $this->termsDraft();
        } else {
            $this->command?->info('Tiny 22: datele de lansare au fost deja aplicate; fișa, prețul și stocul se administrează din admin (nu le suprascriu).');
        }
        if ($first || ! Settings::get('tiny22.payment_rule_seeded_at')) {
            $this->paymentRule($sku->fresh());
            Settings::set('tiny22.payment_rule_seeded_at', now()->toIso8601String(), 'shop');
        }
        $media = $this->media($sku);
        if ($first) {
            $this->campaign($sku, $media['hero'] ?? null);
            Settings::set('tiny22.launch_seeded_at', now()->toIso8601String(), 'shop');
        }
        app(CampaignGate::class)->sync();
    }

    /** Avans fix 5.000 RON (fără curs, fără conversie) și rezervare fără termen. Contul bancar în RON NU se creează aici. */
    private function paymentRule(Sku $sku): void
    {
        $content = $sku->content ?? [];
        $faq = array_values(array_filter((array) ($content['ro']['faq'] ?? []), fn ($f) => is_array($f) && ($f['q'] ?? null) !== self::FAQ_RESERVE['q']));
        $faq[] = self::FAQ_RESERVE;
        $content['ro']['faq'] = $faq;
        $sku->forceFill([
            'deposit_type' => 'fixed', 'deposit_fixed_minor' => 500000, 'deposit_currency' => 'RON', 'deposit_percent_bp' => null,
            'reservation_no_expiry' => true, 'reservation_hours' => null, 'content' => $content,
        ])->save();
        $sku->checklist()->where('key', 'deposit')->update(['value_note' => 'Avans fix 5.000 RON prin transfer, fără conversie valutară (prețul rămâne în EUR; restul se achită conform contractului). Fără termen de rezervare: rezervarea nu expiră automat, se eliberează numai prin anulare manuală — '.self::PAYMENT_SOURCE.'. Verificat automat de sistem.']);
        $sku->checklist()->where('key', 'iban')->update(['value_note' => 'NEFURNIZAT. Verificat automat: fără cont bancar activ și aprobat în RON (moneda avansului) nu se acceptă transfer.']);
        $sku->checklist()->where('key', 'beneficiary')->update(['value_note' => 'Se introduce de rolul Financiar odată cu contul bancar în RON. Verificat automat de sistem (cont activ și aprobat).']);
    }

    private function product(Sku $sku): void
    {
        // elementul din catalog rămâne CIORNĂ: pagina publică este /tiny-house-22/ (magazin), nu apare în listele de modele sau kituri
        $sku->item->forceFill([
            'title' => ['ro' => self::NAME],
            'area_built_m2' => 22,
            'dimensions' => '7,60 m × 2,90 m',
            'spec_sources' => ['area_built_m2' => ['source' => self::SOURCE], 'dimensions' => ['source' => self::SOURCE.' (planul furnizat)']],
        ])->save();

        $content = $sku->content ?? [];
        $content['ro'] = [
            'name' => self::NAME,
            'headline' => self::NAME,
            'badge' => 'Ofertă de lansare 2027',
            'intro' => 'Un Tiny House cu structură solidă Timber Frame, design modern și finisaje interioare incluse. Îl construim integral în fabrica noastră din Mureș și îl livrăm gata realizat, direct pe terenul dumneavoastră, fără lucrări de construcție și montaj la fața locului.',
            'usage' => 'Este o soluție modernă și mai accesibilă pentru cei care își doresc o căsuță de vacanță, un refugiu în natură sau o unitate de cazare compactă, cu un buget bine definit.',
            'dimensions' => '7,60 m × 2,90 m',
            'area' => '22 m²',
            'plan' => 'Conform planului: zonă de zi, chicinetă și baie cu spațiu de duș. Compartimentarea este orientativă; mobilierul, soba și obiectele sanitare desenate în plan sunt cu titlu de prezentare.',
            'comes_with' => [
                'Suprafață construită: 22 m².',
                'Structură Timber Frame, izolată pentru utilizare pe tot parcursul anului.',
                'Finisaje interioare incluse.',
                'Construit integral în fabrica PODREG.',
                'Livrat gata asamblat, pentru amplasare cu macara pe șasiu mobil, piloni sau fundație, în funcție de soluția aleasă și de condițiile terenului.',
            ],
            'not_included' => [
                'Obiectele sanitare (WC și chiuvetă).',
                'Transportul și descărcarea — se calculează separat, în funcție de locație.',
            ],
            'details' => [
                'Spațiul destinat băii este pregătit pentru instalare.',
                'Obiectele sanitare (WC și chiuvetă) nu sunt incluse în preț, oferindu-vă libertatea de a le alege după propriile preferințe.',
                'Transportul și descărcarea se calculează separat, în funcție de locație.',
            ],
            'confirm_together' => [
                'Soluția de amplasare: șasiu mobil, piloni sau fundație, în funcție de soluția aleasă și de condițiile terenului.',
            ],
            'delivery' => 'Îl livrăm gata asamblat, direct pe terenul dumneavoastră, pentru amplasare cu macara, fără lucrări de construcție și montaj la fața locului.',
            'gallery_note' => 'Imagini de prezentare. Terasa, scările, soba, mobilierul și obiectele sanitare din imagini nu fac parte din prețul de lansare dacă nu sunt menționate în ofertă.',
            'contact_note' => 'Scrieți-ne sau sunați-ne pentru planuri și detalii tehnice.',
            'tagline' => 'PODREG – constructori artizani din 1994.',
            'faq' => [
                ['launch' => true, 'q' => 'Cine beneficiază de prețul de lansare?', 'a' => 'Primii 10 clienți care semnează contractul beneficiază de prețul special de lansare: 14.000 € + TVA.'],
                ['q' => 'Ce include prețul?', 'a' => 'Suprafață construită de 22 m², structură Timber Frame izolată pentru utilizare pe tot parcursul anului, finisaje interioare, construcția integrală în fabrica PODREG și livrarea gata asamblat, pentru amplasare cu macara.'],
                ['q' => 'Ce nu este inclus în preț?', 'a' => 'Obiectele sanitare (WC și chiuvetă) nu sunt incluse; spațiul destinat băii este pregătit pentru instalare. Transportul și descărcarea se calculează separat, în funcție de locație.'],
                ['q' => 'Pe ce se amplasează casa?', 'a' => 'Pe șasiu mobil, piloni sau fundație, în funcție de soluția aleasă și de condițiile terenului. Soluția se stabilește împreună.'],
                ['q' => 'Sunt lucrări de construcție la fața locului?', 'a' => 'Nu. Casa este construită integral în fabrica noastră din Mureș și se livrează gata realizată, fără lucrări de construcție și montaj la fața locului.'],
                ['q' => 'În cât timp este gata?', 'a' => 'Când casa este în stoc, se livrează din stoc. Dacă stocul s-a epuizat, o construim la comandă, cu termen de execuție de :termen.'],
                ['q' => 'Ce dimensiuni are?', 'a' => '7,60 m × 2,90 m, cu o suprafață construită de 22 m².'],
            ],
        ];

        $sku->forceFill([
            'content' => $content,
            'published_locales' => ['ro'], // EN/FR/BG rămân nepublicate până la traduceri verificate
            'stock_qty' => 2,
            'backorder_enabled' => true,
            'lead_time_days' => 25,
            'capacity_note' => 'Proprietar, 2026-12-31: „avem mereu 2 bucăți pe stoc”; fără stoc: la comandă, termen de execuție 25 de zile.',
            'delivery_mode' => 'separate',
            'launch_limit' => 10,
            'launch_offline_contracts' => $sku->launch_offline_contracts ?? 0,
            'launch_show_remaining' => false,
            // avansul, termenul de rezervare și moneda de plată NU au fost furnizate: rămân necompletate și blochează transferul
            'info_campaign_enabled' => true,
            'status' => 'active', // comanda cu transfer se deschide singură când dispar blocajele (cont bancar, termeni, avans)
            'activated_at' => $sku->activated_at ?? now(),
        ])->save();
    }

    private function price(Sku $sku, ?User $approver): void
    {
        $scope = ['priceable_type' => $sku->getMorphClass(), 'priceable_id' => $sku->id, 'kind' => 'base'];
        // un eventual preț de test (seederul local) nu rămâne activ lângă cel real
        Price::where($scope)->where('approval_status', '!=', 'retired')->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', self::SOURCE))
            ->update(['approval_status' => 'retired']);
        $existing = Price::where($scope)->where('source', self::SOURCE)->first();
        $data = [
            'amount_minor' => 1400000, 'currency' => 'EUR', 'basis' => 'fixed',
            'vat_mode' => 'excluded', 'vat_rate_bp' => null, // „+ TVA”: cota vine din setarea pricing.default_vat_rate_bp
            'is_from' => false, 'is_public' => true, 'delivery_terms' => 'Transport și descărcare calculate separat',
            'conditions' => ['launch' => 'primele 10 contracte semnate'],
            'approval_status' => 'approved', 'approved_by' => $approver?->id, 'approved_at' => now(), 'author_id' => $approver?->id,
            'raw_source_value' => '14.000 € + TVA', 'ambiguity' => null, 'source' => self::SOURCE,
        ];
        $existing ? $existing->forceFill($data)->save() : Price::create($scope + $data + ['version' => ((int) Price::where($scope)->max('version')) + 1]);
    }

    /** Punct cu punct: validat (din ofertă), nefurnizat (nu apare pe pagină) sau verificat automat de sistem. */
    private function checklist(Sku $sku): void
    {
        $ok = fn (string $note) => ['ok', $note.' — '.self::SOURCE];
        $none = fn (string $note) => ['none', $note];
        $auto = fn (string $note) => ['auto', $note];
        $map = [
            'name' => $ok('„Tiny House PODREG – 22 m²”'),
            'distinct_name' => $ok('Produs finit, livrat asamblat; separat de kitul „Tiny House Caransebeș” (22,04 m², automontaj) și de „Tiny House 23”'),
            'area_nature' => $ok('Suprafață construită: 22 m²'),
            'plan' => $ok('Plan 3D cu cotele 7,60 m × 2,90 m (03-plan-760x290.jpg); compartimentare orientativă, nu plan tehnic semnat'),
            'transport_dimensions' => $none('Parțial: 7,60 m × 2,90 m din plan. LIPSESC înălțimea și masa la transport ⇒ pagina nu afișează dimensiuni de transport.'),
            'images' => $ok('6 imagini furnizate de proprietar (5 de prezentare + plan). Par vizualizări, nu fotografii: pe site sunt numite „imagini de prezentare”, cu nota că terasa, scările, soba, mobilierul și obiectele sanitare nu fac parte din preț'),
            'equipment' => $ok('Structură Timber Frame izolată; finisaje interioare incluse; construit integral în fabrică; livrat gata asamblat. Obiectele sanitare NU sunt incluse'),
            'insulation' => $none('Furnizat doar: „izolată pentru utilizare pe tot parcursul anului”. LIPSEȘTE alcătuirea (grosimi, materiale) ⇒ pagina nu afișează fișă tehnică de izolație.'),
            'heating' => $none('NEFURNIZAT. Soba din imagini nu este declarată ca inclusă ⇒ pagina nu menționează o soluție de încălzire.'),
            'furniture' => $none('NEFURNIZAT. Mobilierul din imagini nu este declarat ca inclus ⇒ pagina nu menționează mobilier inclus.'),
            'consumption' => $none('NEFURNIZAT ⇒ pagina nu afișează consumuri.'),
            'connections' => $none('Furnizat doar: „Spațiul destinat băii este pregătit pentru instalare”. LIPSESC cerințele de racordare (apă, curent, evacuare) ⇒ pagina nu le descrie.'),
            'warranty' => $none('NEFURNIZAT ⇒ pagina nu menționează durata sau condițiile de garanție.'),
            'zones' => $ok('Fără zone predefinite: „Transportul și descărcarea se calculează separat, în funcție de locație” (livrare: calculată separat)'),
            'costs' => $ok('Fără tarif automat: transportul și descărcarea se cotează separat pentru fiecare locație și nu intră în totalul comenzii'),
            'capacity' => $ok('„Avem mereu 2 bucăți pe stoc”; fără stoc: la comandă, termen de execuție 25 de zile'),
            'availability' => $ok('Stoc inițial 2; „În stoc” / „La comandă — termen de execuție 25 de zile”'),
            'price' => $ok('14.000 EUR + TVA pentru primele 10 contracte semnate. Prețul de după lansare NU este cunoscut ⇒ după al 10-lea contract: „Necesită ofertă”'),
            'tax' => $ok('Preț fără TVA („+ TVA”); cota se citește din setarea pricing.default_vat_rate_bp'),
            'deposit' => $auto('NEFURNIZAT: regula de avans și termenul de rezervare. Verificat automat de sistem: până când sunt completate în „Produse de vânzare → Plată”, comanda cu transfer rămâne închisă.'),
            'terms' => $auto('Există doar o CIORNĂ (Magazin → Termeni și condiții), nevalidată juridic: anulare, retur, garanție lipsesc. Verificat automat: fără versiune aprobată, comanda cu transfer rămâne închisă.'),
            'beneficiary' => $auto('Se introduce de rolul Financiar odată cu contul bancar. Verificat automat de sistem (cont activ și aprobat).'),
            'iban' => $auto('NEFURNIZAT. Verificat automat: fără cont bancar activ și aprobat în moneda de plată (EUR) nu se acceptă transfer.'),
        ];
        app(SkuChecklist::class)->ensure($sku);
        foreach ($sku->checklist()->get() as $item) {
            [$state, $note] = $map[$item->key] ?? [null, null];
            if ($state === 'ok') {
                $item->forceFill(['is_required' => true, 'value_note' => $note, 'completed_at' => now(), 'validated_at' => now()])->save();
            } elseif ($state !== null) {
                // nu se validează manual: fie lipsește (secțiunea nu apare), fie condiția o verifică sistemul la fiecare comandă
                $item->forceFill(['is_required' => false, 'value_note' => $note, 'completed_at' => null, 'completed_by' => null, 'validated_at' => null, 'validated_by' => null])->save();
            }
        }
    }

    /** Ciornă de termeni numai cu faptele din ofertă; NU se aprobă aici — aprobarea este a proprietarului, după validare juridică. */
    private function termsDraft(): void
    {
        if (TermsVersion::where('code', 'shop_terms')->where('locale', 'ro')->exists()) {
            return;
        }
        $body = implode("\n\n", [
            'CIORNĂ — de completat și validat juridic înainte de aprobare. Conține numai condițiile comunicate în oferta de lansare.',
            '1. Produsul: Tiny House PODREG – 22 m², suprafață construită 22 m², structură Timber Frame izolată pentru utilizare pe tot parcursul anului, finisaje interioare incluse, construit integral în fabrica PODREG și livrat gata asamblat.',
            '2. Prețul de lansare: 14.000 EUR + TVA, pentru primele 10 contracte semnate.',
            '3. Nu sunt incluse în preț: obiectele sanitare (WC și chiuvetă); transportul și descărcarea, care se calculează separat, în funcție de locație.',
            '4. Amplasare: pe șasiu mobil, piloni sau fundație, în funcție de soluția aleasă și de condițiile terenului.',
            '5. Disponibilitate: din stoc sau la comandă, cu termen de execuție de 25 de zile.',
            '6. Avans: 5.000 RON prin transfer bancar; restul se achită conform contractului, după scăderea avansului.',
            '7. DE COMPLETAT: termenele de plată a restului, anulare și restituire, garanție, predare-primire, răspunderi, date de identificare ale vânzătorului.',
        ]);
        TermsVersion::create(['code' => 'shop_terms', 'version' => 1, 'locale' => 'ro', 'title' => 'Condiții de vânzare — Tiny House PODREG 22 m² (ciornă)',
            'body' => $body, 'body_sha256' => hash('sha256', $body), 'status' => 'draft']);
    }

    /** @return array<string,Media> prima imagine din fiecare colecție */
    private function media(Sku $sku): array
    {
        $dir = database_path('fixtures/tiny22');
        $library = app(MediaLibrary::class);
        $firsts = [];
        $missing = [];
        foreach (self::IMAGES as $file => [$collection, $key, $focalY, $alt]) {
            $media = Media::where('source_key', $key)->first();
            if (! $media || ! Storage::disk($media->disk)->exists($media->path)) {
                if (! is_file("{$dir}/{$file}")) {
                    $missing[] = $file;

                    continue;
                }
                $stored = $library->store("{$dir}/{$file}", [
                    'alt' => ['ro' => $alt], 'rights_note' => 'Furnizată de proprietar, '.self::SOURCE.'. Imagine de prezentare (nu fotografie confirmată a produsului livrat).',
                    'is_authentic' => false,
                ], 'tiny-house-podreg-22mp-'.$file);
                if ($media && $media->id !== $stored->id) {
                    $media->forceFill(['source_key' => null])->save();
                }
                $media = $stored;
                $media->forceFill(['source_key' => $key, 'alt' => $media->alt ?: ['ro' => $alt], 'focal_x' => $focalY === null ? null : 0.5, 'focal_y' => $focalY])->save();
            }
            $library->attach($sku->item, $media, $collection);
            $firsts[$collection] ??= $media;
        }
        if ($missing) {
            $this->command?->warn('Tiny 22: lipsesc imaginile din database/fixtures/tiny22 ('.implode(', ', $missing).'). Încarcă-le din admin → Media și atașează-le produsului.');
        }

        return $firsts;
    }

    private function campaign(Sku $sku, ?Media $image): void
    {
        $c = Campaign::firstOrCreate(['code' => Campaign::TINY22], ['sku_id' => $sku->id]);
        $texts = $c->texts ?? [];
        $texts['ro'] = [
            'title' => 'Tiny House PODREG – 22 m² | Ofertă de lansare 2027',
            'benefit' => 'Primii 10 clienți care semnează contractul beneficiază de un preț special de lansare.',
        ];
        $c->forceFill([
            'sku_id' => $sku->id, 'is_enabled' => true, 'starts_at' => $c->starts_at ?? now(), 'ends_at' => null, // se oprește singură când se ocupă cele 10 contracte
            'locales' => ['ro'], 'pages' => [], 'sources' => [], 'device' => 'all',
            'show_home_card' => true, 'show_mobile_cta' => true, 'show_popup' => true, 'ab_test_enabled' => false,
            'texts' => $texts, 'media_id' => $image?->id ?? $c->media_id,
        ])->save();
    }
}
