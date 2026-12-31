<?php

namespace Tests\Feature\Import;

use App\Domain\Import\Models\ImportLog;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Reports\Reconciler;
use App\Domain\Import\Wp\Discoverer;
use App\Domain\Import\Wp\OwnerDecisions;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\LegacyIdMap;
use App\Models\Media;
use App\Models\Page;
use App\Models\Price;
use App\Models\Redirect;
use App\Models\Revision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WpImportTest extends TestCase
{
    use FakesLegacySite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLegacySite();
    }

    protected function tearDown(): void
    {
        $this->tearDownLegacySite();
        parent::tearDown();
    }

    private function discover(): void
    {
        $this->artisan('podreg:import:discover')->assertSuccessful();
    }

    private function importAll(array $options = []): void
    {
        $this->artisan('podreg:import:run', $options)->assertSuccessful();
        $errors = ImportLog::where('level', 'error')->where('event', 'import_error')->get(['source_key', 'message'])->toArray();
        $this->assertSame([], $errors, 'Importul nu trebuie să producă erori pe site-ul de test.');
    }

    private function counts(): array
    {
        return [
            'pages' => Page::count(), 'items' => CatalogItem::count(), 'categories' => Category::count(), 'media' => Media::count(), 'prices' => Price::count(),
            'revisions' => Revision::count(), 'maps' => LegacyIdMap::count(), 'mediables' => DB::table('mediables')->count(), 'sources' => ImportSource::count(), 'redirects' => Redirect::count(),
        ];
    }

    public function test_discover_unifies_sources_and_establishes_canonical_domain_from_real_responses(): void
    {
        $this->discover();

        $facts = json_decode((string) file_get_contents($this->importRoot.'/reports/discover-facts.json'), true);
        $this->assertSame('https://legacy.test', $facts['canonical_origin']);
        $this->assertSame(301, $facts['domain_probe']['https://www.legacy.test/']['first_status']);

        $home = ImportSource::where('source_key', 'wp:/')->firstOrFail();
        $this->assertTrue($home->in_csv);
        $this->assertContains('csv', $home->discovered_via);
        $this->assertContains('mandate', $home->discovered_via);
        $this->assertContains('sitemap', $home->discovered_via);
        $this->assertSame(200, $home->http_status);
        $this->assertSame('https://legacy.test/', $home->canonical);
        $this->assertNotNull($home->content_hash);
        $this->assertFileExists($this->importRoot.'/'.$home->raw_path);
        $meta = json_decode((string) file_get_contents($this->importRoot.'/'.$home->raw_path.'.meta.json'), true);
        $this->assertSame(hash('sha256', $this->fixture('home.html')), $meta['sha256']);
        $this->assertSame('ro', $meta['locale']);

        // surse din fiecare canal
        $this->assertContains('sitemap', ImportSource::where('source_key', 'wp:/pagina-orfana/')->firstOrFail()->discovered_via);
        $this->assertContains('rest:pages', ImportSource::where('source_key', 'wp:/doar-in-rest/')->firstOrFail()->discovered_via);
        $this->assertContains('menu', ImportSource::where('source_key', 'wp:/cabana-radacina/')->firstOrFail()->discovered_via);
        $this->assertContains('hreflang', ImportSource::where('source_key', 'wp:/en/cabane-case-lemn/model-test/')->firstOrFail()->discovered_via);
        $this->assertSame('en', ImportSource::where('source_key', 'wp:/en/')->firstOrFail()->locale);
        $this->assertSame('45.000 EUR', ImportSource::where('source_key', 'wp:/cabane-case-lemn/model-test/')->firstOrFail()->csv_price_signal);
        $this->assertSame(3, ImportSource::where('source_key', 'wp:/cabane-case-lemn/model-test/')->firstOrFail()->wp_id);

        // robots.txt respectat; ecranul de verificare și 404 sunt excepții, nu pagini
        $this->assertNull(ImportSource::where('source_key', 'wp:/privat/secret/')->first());
        $protected = ImportSource::where('source_key', 'wp:/pagina-protejata/')->firstOrFail();
        $this->assertSame('exception', $protected->state);
        $this->assertSame('challenge', $protected->meta['exception_kind']);
        $this->assertNull($protected->raw_path);
        $this->assertSame('exception', ImportSource::where('source_key', 'wp:/pagina-disparuta/')->firstOrFail()->state);
        $redirect = ImportSource::where('source_key', 'wp:/politica-de-confidentialitate')->firstOrFail();
        $this->assertSame(301, $redirect->http_status);
        $this->assertSame('https://legacy.test/politica-de-confidentialitate/', $redirect->redirect_to);

        // media din REST și din pagini, cu cheie stabilă pe original
        $this->assertNotNull(ImportSource::where('source_key', 'wpmedia:/wp-content/uploads/2026/01/foto-1.jpg')->first());
        $this->assertNotNull(ImportSource::where('source_key', 'wpmedia:/wp-content/uploads/2026/01/nefolosit.jpg')->first());

        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', 'PodregMigrationBot/1.0'));
        $this->assertSame('done', ImportRun::latest('id')->first()->status);
    }

    public function test_import_creates_drafts_with_semantic_blocks_media_prices_and_recoverable_original(): void
    {
        $this->discover();
        $this->importAll();

        $item = CatalogItem::where('source_key', 'wp:/cabane-case-lemn/model-test/')->firstOrFail();
        $this->assertSame('draft', $item->status);
        $this->assertSame([], $item->published_locales);
        $this->assertSame('cabane-case-lemn/model-test', $item->path_ro);
        $this->assertSame('model-test', $item->slug['ro']);
        $this->assertSame('MODEL TEST', $item->title['ro']);
        $this->assertSame('cabin', $item->construction_type->value);
        $this->assertSame('executed_project', $item->delivery_stage->value);
        $this->assertNull($item->area_gross_m2, 'Specificațiile necunoscute rămân NULL.');
        $this->assertSame(Category::where('source_key', 'wp:/cabane-case-lemn/')->value('id'), $item->category_id);
        // titlul categoriei = titlul real al paginii de categorie, nu H1-ul primului produs listat
        $category = Category::where('source_key', 'wp:/cabane-case-lemn/')->firstOrFail();
        $this->assertSame('Cabane și case din lemn', $category->title['ro']);
        $this->assertNull($category->summary['ro'] ?? null, 'Primul paragraf al unui produs nu devine rezumatul categoriei.');
        // fișa tehnică: doar valorile etichetate explicit, cu textul exact ca sursă
        $this->assertEquals(50.0, (float) $item->area_built_m2);
        $this->assertSame(1, $item->levels);
        $this->assertNull($item->area_useful_m2);
        $this->assertNull($item->dimensions, '„amprenta la sol de 7,00 × 7,00 m” nu este un rând etichetat.');
        $this->assertSame(['source' => 'https://legacy.test/cabane-case-lemn/model-test/', 'text' => 'Suprafață construită: 50 m²', 'via' => 'import', 'checked_at' => null], $item->spec_sources['area_built_m2']);
        $this->assertSame('none', $item->price_display);

        // model la rădăcina site-ului: categoria vine din meniu, calea se păstrează
        $root = CatalogItem::where('source_key', 'wp:/cabana-radacina/')->firstOrFail();
        $this->assertSame('cabana-radacina', $root->path_ro);
        $this->assertSame($item->category_id, $root->category_id);
        $this->assertSame('/cabana-radacina/', ImportSource::where('source_key', 'wp:/cabana-radacina/')->value('new_path'));

        // blocuri semantice, fără scripturi vechi
        $blocks = $item->blocks['ro'];
        $types = array_column($blocks, 'type');
        foreach (['rich_text', 'embed', 'video', 'gallery', 'price_note', 'faq', 'cta'] as $type) {
            $this->assertContains($type, $types, "Lipsește blocul $type");
        }
        $json = json_encode($item->blocks, JSON_UNESCAPED_UNICODE).$item->description['ro'];
        $this->assertStringNotContainsString('<script', $json);
        $this->assertStringNotContainsString('alert(', $json);
        $this->assertStringNotContainsString('nonce', $json);
        $this->assertStringContainsString('<strong>lemn masiv</strong>', $item->description['ro']);
        $embed = collect($blocks)->firstWhere('type', 'embed');
        $this->assertSame('tours.example.test', $embed['provider']);
        $this->assertSame('tur1?mls=1', $embed['attrs']['data-short']);
        $faq = collect($blocks)->firstWhere('type', 'faq');
        $this->assertSame('Cât durează livrarea?', $faq['items'][0]['question']);

        // galeria în ordinea din pagină, cu originalul (nu miniatura) și legenda
        $gallery = collect($blocks)->where('type', 'gallery')->last();
        $this->assertSame(['wpmedia:/wp-content/uploads/2026/01/foto-1.jpg', 'wpmedia:/wp-content/uploads/2026/01/foto-2.jpg', 'wpmedia:/wp-content/uploads/2026/01/foto-1-copie.jpg', 'wpmedia:/wp-content/uploads/2026/01/foto-lipsa.jpg'], array_column($gallery['images'], 'media_key'));
        $this->assertSame('Fațada principală', $gallery['images'][0]['caption']);
        $this->assertNull($gallery['images'][3]['media_id'], 'Imaginea lipsă nu se substituie.');

        $foto1 = Media::where('source_key', 'wpmedia:/wp-content/uploads/2026/01/foto-1.jpg')->firstOrFail();
        $this->assertSame(1200, $foto1->width);
        $this->assertSame(64, strlen($foto1->sha256));
        $this->assertSame('Fațada principală', $foto1->caption['ro']);
        $this->assertArrayHasKey('480', $foto1->variants);
        $this->assertArrayHasKey('960', $foto1->variants);
        $this->assertArrayNotHasKey('1600', $foto1->variants, 'Nu se generează variante mai mari decât originalul.');
        Storage::disk('public')->assertExists($foto1->path);
        Storage::disk('public')->assertExists($foto1->variants['480']);
        if (function_exists('imagewebp')) {
            Storage::disk('public')->assertExists($foto1->variants['webp_480']);
        }
        // deduplicare după sha256: copia identică nu creează al doilea fișier
        $this->assertNull(Media::where('source_key', 'wpmedia:/wp-content/uploads/2026/01/foto-1-copie.jpg')->first());
        $copy = ImportSource::where('source_key', 'wpmedia:/wp-content/uploads/2026/01/foto-1-copie.jpg')->firstOrFail();
        $this->assertSame('imported', $copy->state);
        $this->assertSame($foto1->id, $copy->entity_id);
        $this->assertSame('error', ImportSource::where('source_key', 'wpmedia:/wp-content/uploads/2026/01/foto-lipsa.jpg')->firstOrFail()->state);

        // colecții: hero din fundalul CSS, plan din lazy-load (data-srcset), video, document
        $collections = DB::table('mediables')->where(['mediable_type' => $item->getMorphClass(), 'mediable_id' => $item->id])->orderBy('position')->get()->groupBy('collection');
        $this->assertSame('wpmedia:/wp-content/uploads/2026/01/fundal-model.jpg', Media::find($collections['hero'][0]->media_id)->source_key);
        $this->assertSame('wpmedia:/wp-content/uploads/2026/01/plan-parter.png', Media::find($collections['plan'][0]->media_id)->source_key);
        $this->assertSame('Plan parter', Media::find($collections['plan'][0]->media_id)->alt['ro']);
        $this->assertCount(2, $collections['gallery']);
        $this->assertSame('video', Media::find($collections['video'][0]->media_id)->kind);
        $this->assertSame('pdf', Media::find($collections['document'][0]->media_id)->kind);

        // preț: text brut păstrat, valoare ambiguă neconvertită, nepublic, neaprobat
        $price = Price::where('priceable_id', $item->id)->where('priceable_type', $item->getMorphClass())->firstOrFail();
        $this->assertSame('44,875 Euro*', $price->raw_source_value);
        $this->assertNull($price->amount_minor);
        $this->assertNotNull($price->ambiguity);
        $this->assertStringContainsString('CSV', $price->ambiguity);
        $this->assertSame('EUR', $price->currency);
        $this->assertSame('draft', $price->approval_status);
        $this->assertFalse($price->is_public);
        $this->assertTrue($price->is_from);
        $this->assertSame('excluded', $price->vat_mode);
        $this->assertNotNull($price->blockReason());
        $this->assertSame('none', $item->price_display);
        // valoarea de pe site fără alte semne de întrebare: separatorul e tratat ca separator de mii și prețul e aprobat (decizia proprietarului)
        $rootPrice = Price::where('priceable_id', $root->id)->firstOrFail();
        $this->assertSame('23 856 euro', $rootPrice->raw_source_value);
        $this->assertSame(2385600, $rootPrice->amount_minor);
        $this->assertNull($rootPrice->ambiguity);
        $this->assertSame('approved', $rootPrice->approval_status);
        $this->assertTrue($rootPrice->is_public);
        $this->assertNull($rootPrice->blockReason());
        $this->assertSame(OwnerDecisions::PRICE_CONFIRMATION, $rootPrice->conditions['approval']['note']);
        $this->assertSame(['public', true], [$root->fresh()->price_display, $root->fresh()->configurator_enabled]);
        $this->assertFalse($item->configurator_enabled, 'Fără preț aprobat nu se activează devizul rapid.');

        // originalul rămâne recuperabil
        $rev = Revision::where(['revisable_type' => $item->getMorphClass(), 'revisable_id' => $item->id, 'kind' => 'original'])->firstOrFail();
        $this->assertSame('applied', $rev->status);
        $this->assertStringContainsString('Preț de la 44,875 Euro*', $rev->data['text']);
        $this->assertSame('https://legacy.test/cabane-case-lemn/model-test/', $rev->data['source_url']);
        $this->assertSame(hash('sha256', $this->fixture('item.html')), $rev->data['raw_sha256']);

        // pagini și traduceri
        $home = Page::where('code', 'home')->firstOrFail();
        $this->assertSame('home', $home->template);
        $this->assertSame('draft', $home->status);
        $this->assertStringContainsString('Solid <strong>wood cabin</strong> with a 7.00 × 7.00 m footprint.', $item->fresh()->blocks['en'][3]['html']);
        $this->assertSame('MODEL TEST', $item->fresh()->title['en']);
        $this->assertSame([], $item->fresh()->published_locales, 'Traducerea importată nu se publică automat.');
        $this->assertSame('/en/cabane-case-lemn/model-test/', ImportSource::where('source_key', 'wp:/en/cabane-case-lemn/model-test/')->value('new_path'));
        // /en/ identic cu RO: nu este traducere
        $enHome = ImportSource::where('source_key', 'wp:/en/')->firstOrFail();
        $this->assertSame('exception', $enHome->state);
        $this->assertSame('untranslated', $enHome->meta['exception_kind']);
        $this->assertArrayNotHasKey('en', $home->fresh()->title);

        // ecranul de verificare nu a devenit pagină
        $this->assertNull(Page::where('code', 'pagina-protejata')->first());
        $this->assertSame(0, Page::where('status', 'published')->count() + CatalogItem::where('status', 'published')->count());
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_reimport_twice_is_idempotent(): void
    {
        $this->discover();
        $this->importAll();
        $first = $this->counts();
        $hashes = LegacyIdMap::orderBy('id')->pluck('local_hash', 'legacy_id')->all();
        $updated = CatalogItem::where('source_key', 'wp:/cabane-case-lemn/model-test/')->value('updated_at');

        $this->importAll();
        $this->assertSame($first, $this->counts());
        $this->artisan('podreg:import:delta')->assertSuccessful();
        $this->artisan('podreg:import:delta')->assertSuccessful();
        $this->discover();
        $this->importAll(['--refetch' => true]);

        $this->assertSame($first, $this->counts(), 'Reimportul repetat nu trebuie să creeze duplicate.');
        $this->assertSame($hashes, LegacyIdMap::orderBy('id')->pluck('local_hash', 'legacy_id')->all());
        $this->assertEquals($updated, CatalogItem::where('source_key', 'wp:/cabane-case-lemn/model-test/')->value('updated_at'));
        $this->assertSame(0, Revision::where('kind', 'editorial_proposal')->count());
    }

    public function test_delta_updates_untouched_entities_and_never_overwrites_local_edits(): void
    {
        $this->discover();
        $this->importAll();
        $contact = Page::where('source_key', 'wp:/contact/')->firstOrFail();
        $orphan = Page::where('source_key', 'wp:/pagina-orfana/')->firstOrFail();

        // editare locală în CMS pe „contact”; „pagina-orfana” rămâne neatinsă
        $contact->setT('title', 'ro', 'Contact — titlu editat local')->save();

        $this->siteOverrides['/contact/'] = [200, $this->simplePage('Contact', 'https://legacy.test/contact/', 'Text NOU pe site-ul vechi pentru pagina de contact, schimbat după import.')];
        $this->siteOverrides['/pagina-orfana/'] = [200, $this->simplePage('Pagină orfană', 'https://legacy.test/pagina-orfana/', 'Conținut actualizat pe site-ul vechi pentru pagina orfană.')];
        $this->siteOverrides['/doar-in-rest/'] = [404, 'gone'];

        $before = $this->counts();
        $this->artisan('podreg:import:delta')->assertSuccessful();

        // neatinsă local → actualizată, cu o nouă revizie „original”
        $this->assertStringContainsString('Conținut actualizat', json_encode($orphan->fresh()->blocks, JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, Revision::where(['revisable_type' => $orphan->getMorphClass(), 'revisable_id' => $orphan->id, 'kind' => 'original'])->count());

        // editată local → NU se suprascrie; propunere editorială în așteptare
        $fresh = $contact->fresh();
        $this->assertSame('Contact — titlu editat local', $fresh->title['ro']);
        $this->assertStringNotContainsString('Text NOU', json_encode($fresh->blocks, JSON_UNESCAPED_UNICODE));
        $proposal = Revision::where(['revisable_type' => $contact->getMorphClass(), 'revisable_id' => $contact->id, 'kind' => 'editorial_proposal'])->firstOrFail();
        $this->assertSame('pending_review', $proposal->status);
        $this->assertStringContainsString('Text NOU', $proposal->data['text']);
        $this->assertStringContainsString('Text NOU', json_encode($proposal->data['proposed'], JSON_UNESCAPED_UNICODE));

        // sursă dispărută → entitatea locală rămâne, sursa e semnalată
        $gone = ImportSource::where('source_key', 'wp:/doar-in-rest/')->firstOrFail();
        $this->assertSame('imported', $gone->state);
        $this->assertStringContainsString('404', $gone->meta['delta_issue']);
        $this->assertNotNull(Page::where('source_key', 'wp:/doar-in-rest/')->first());

        // a doua rulare delta: nimic nou (o singură propunere, aceleași numere)
        $after = $this->counts();
        $this->assertSame($before['revisions'] + 2, $after['revisions']);
        $this->artisan('podreg:import:delta')->assertSuccessful();
        $this->assertSame($after, $this->counts());
        $this->assertSame(1, Revision::where('kind', 'editorial_proposal')->count());
    }

    public function test_dry_run_and_batches(): void
    {
        $this->discover();
        $this->artisan('podreg:import:run', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Page::count() + CatalogItem::count() + Media::count() + Revision::count() + LegacyIdMap::count());
        $this->assertSame(0, ImportSource::where('state', 'imported')->count());
        $this->assertTrue(ImportRun::where('command', 'import:run')->firstOrFail()->dry_run, 'Rularea dry-run rămâne în jurnal, marcată ca atare.');
        $this->assertNotEmpty(glob($this->importRoot.'/logs/*import-run-dry.jsonl'));

        // loturi: --only și --limit, apoi reluare cu --resume
        $this->artisan('podreg:import:run', ['--only' => ['/contact/'], '--no-media' => true])->assertSuccessful();
        $this->assertSame(1, Page::count());
        $this->artisan('podreg:import:run', ['--limit' => 2, '--resume' => true, '--no-media' => true])->assertSuccessful();
        $this->assertSame(3, ImportSource::where('type', 'page')->where('state', 'imported')->count());
        $this->artisan('podreg:import:run', ['--resume' => true, '--no-media' => true])->assertSuccessful();
        $this->assertSame(0, ImportSource::where('type', 'page')->whereIn('state', ['discovered', 'fetched'])->count());
    }

    public function test_reconcile_gives_every_source_a_destination_or_exception_and_flags_anomalies(): void
    {
        $this->discover();
        $this->importAll();
        $summary = app(Reconciler::class)->run(false);
        $this->artisan('podreg:import:reconcile', ['--strict' => true])->assertSuccessful();

        $this->assertSame([], $summary['unresolved'], 'Fiecare URL sursă are destinație sau excepție explicită.');
        $this->assertSame(4, $summary['csv_total']);
        $this->assertSame(3, $summary['csv_imported']);
        $codes = $summary['anomaly_counts'];
        foreach (['footer_cookie_link_wrong', 'footer_demo_social', 'english_in_ro_ui', 'price_asterisk_note', 'price_differs_from_csv', 'h1_multiple', 'shortcode_leftover', 'meta_description_url', 'alt_missing', 'footer_link_no_trailing_slash'] as $code) {
            $this->assertArrayHasKey($code, $codes, "Anomalia $code nu a fost semnalată");
        }
        $this->assertNotEmpty(array_filter($summary['broken_links'], fn ($b) => str_contains($b['link'], '/pagina-disparuta/') && $b['http'] === 404));
        $this->assertNotEmpty(array_filter($summary['forms'], fn ($f) => str_contains($f['url'], '/model-test/') && str_contains($f['campuri'], 'telefon')));
        $this->assertSame(1, $summary['media_counts']['LIPSĂ']);
        $this->assertSame(1, $summary['media_counts']['neutilizat în pagini']);
        $row = collect($summary['price_rows'])->firstWhere('url', 'https://legacy.test/cabane-case-lemn/model-test/');
        $this->assertSame('DIFERĂ de CSV', $row['verdict']);

        foreach (['url-map.csv', 'media.csv', 'anomalies.csv', 'price-diff.csv', 'broken-links.csv', 'forms.csv', 'text-diff.csv', 'reconcile.md'] as $file) {
            $this->assertFileExists($this->importRoot.'/reports/'.$file);
        }
        $map = (string) file_get_contents($this->importRoot.'/reports/url-map.csv');
        $this->assertStringContainsString('wp:/cabane-case-lemn/model-test/', $map);
        $this->assertStringContainsString('/en/cabane-case-lemn/model-test/', $map);
        $this->assertStringContainsString('Ecran de verificare', $map);

        // editare locală vizibilă în raportul de diferențe
        Page::where('source_key', 'wp:/contact/')->firstOrFail()->setT('title', 'ro', 'Editat')->save();
        $this->assertSame(1, app(Reconciler::class)->run(false)['locally_edited']);
        $this->artisan('podreg:import:report')->assertSuccessful();
    }

    public function test_preexisting_published_entity_is_not_overwritten(): void
    {
        $existing = CatalogItem::create(['code' => 'model-test', 'construction_type' => 'cabin', 'delivery_stage' => 'kit', 'slug' => ['ro' => 'model-test'], 'title' => ['ro' => 'Titlu confirmat de echipă'],
            'blocks' => ['ro' => [['type' => 'rich_text', 'html' => '<p>Text aprobat.</p>']]], 'status' => 'published', 'published_locales' => ['ro'], 'source_key' => 'wp:/cabane-case-lemn/model-test/', 'path_ro' => 'cabane-case-lemn/model-test']);
        $this->discover();
        $this->importAll(['--only' => ['/cabane-case-lemn/model-test/'], '--no-media' => true]);

        $fresh = $existing->fresh();
        $this->assertSame('Titlu confirmat de echipă', $fresh->title['ro']);
        $this->assertSame('published', $fresh->status);
        $this->assertSame('kit', $fresh->delivery_stage->value);
        $this->assertSame(1, CatalogItem::count());
        $this->assertSame(1, Revision::where('kind', 'editorial_proposal')->where('status', 'pending_review')->count());
    }

    public function test_publish_as_is_publishes_literal_content_but_never_prices_or_fake_translations(): void
    {
        $this->discover();
        $this->importAll(['--publish-as-is' => true]);

        $item = CatalogItem::where('source_key', 'wp:/cabane-case-lemn/model-test/')->firstOrFail();
        $this->assertSame('published', $item->status);
        $this->assertSame(['ro', 'en'], $item->published_locales, 'EN se publică doar unde există traducere reală.');
        $home = Page::where('code', 'home')->firstOrFail();
        $this->assertSame(['ro'], $home->published_locales, '/en/ identic cu RO nu devine traducere publicată.');
        // textul și prețul rămân literal cum sunt pe site; prețul nu se aprobă și nu se calculează
        $this->assertStringContainsString('Preț de la <strong>44,875 Euro*</strong> fără TVA, EXW.', json_encode($item->blocks['ro'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $price = Price::where('priceable_id', $item->id)->where('priceable_type', $item->getMorphClass())->firstOrFail();
        $this->assertSame('44,875 Euro*', $price->raw_source_value);
        $this->assertNull($price->amount_minor);
        $this->assertFalse($price->is_public);
        $this->assertSame('draft', $price->approval_status);

        // publicarea nu este o „editare locală”: reimportul rămâne idempotent, fără propuneri
        $counts = $this->counts();
        $this->importAll(['--publish-as-is' => true]);
        $this->artisan('podreg:import:delta')->assertSuccessful();
        $this->assertSame($counts, $this->counts());
        $this->assertSame(0, Revision::where('kind', 'editorial_proposal')->count());
        $this->assertSame('published', $item->fresh()->status);
    }

    public function test_page_with_generic_rate_per_sqm_is_not_published(): void
    {
        $this->siteOverrides['/contact/'] = [200, $this->simplePage('Contact', 'https://legacy.test/contact/', 'Pentru estimări se poate folosi un preț orientativ de 123 EUR/m², fără TVA.')];
        $this->discover();
        $this->importAll(['--publish-as-is' => true]);

        $contact = Page::where('source_key', 'wp:/contact/')->firstOrFail();
        $this->assertSame('draft', $contact->status);
        $this->assertSame([], $contact->published_locales);
        $this->assertStringContainsString('123 EUR/m²', json_encode($contact->blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'Conținutul rămâne literal, doar nepublicat.');
        $summary = app(Reconciler::class)->run(false);
        $this->assertArrayHasKey('generic_rate_public', $summary['anomaly_counts']);
        $this->assertStringNotContainsString('123 EUR', json_encode($summary['anomalies_high'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function test_snapshot_round_trip_reproduces_the_import_without_crawling(): void
    {
        $this->discover();
        $this->importAll(['--publish-as-is' => true]);
        $dir = $this->importRoot.'/snapshot';
        $this->artisan('podreg:import:snapshot', ['--dir' => $dir])->assertSuccessful();

        $item = CatalogItem::where('source_key', 'wp:/cabane-case-lemn/model-test/')->firstOrFail();
        $expected = ['title' => $item->title, 'blocks' => json_encode($this->withoutMediaIds($item->blocks)), 'path' => $item->path_ro, 'locales' => $item->published_locales,
            'gallery' => $this->collectionKeys($item, 'gallery'), 'plan' => $this->collectionKeys($item, 'plan'), 'counts' => array_diff_key($this->counts(), ['revisions' => 1, 'sources' => 1])];
        $this->assertStringNotContainsString('"id":', (string) file_get_contents($dir.'/catalog_items.json'), 'Snapshotul leagă entitățile prin chei stabile, nu prin ID-uri.');

        // „bază nouă”: golim tot ce a produs importul, apoi încărcăm doar din snapshot — fără nicio cerere HTTP
        foreach (['mediables', 'prices', 'revisions', 'legacy_id_maps', 'import_logs', 'import_runs', 'import_sources', 'catalog_items', 'pages', 'categories', 'media'] as $table) {
            DB::table($table)->delete();
        }
        Category::create(['code' => 'cabane-case', 'slug' => ['ro' => 'vechi'], 'title' => ['ro' => 'Categorie din seed'], 'status' => 'draft', 'published_locales' => [], 'source_key' => 'wp:/cabane-case-lemn/']);
        $requests = count(Http::recorded());
        $this->artisan('podreg:import:load-snapshot', ['--dir' => $dir, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, CatalogItem::count());
        $this->artisan('podreg:import:load-snapshot', ['--dir' => $dir])->assertSuccessful();
        $this->artisan('podreg:import:load-snapshot', ['--dir' => $dir])->assertSuccessful();
        $this->assertCount($requests, Http::recorded());

        $loaded = CatalogItem::where('source_key', 'wp:/cabane-case-lemn/model-test/')->firstOrFail();
        $this->assertSame($expected, ['title' => $loaded->title, 'blocks' => json_encode($this->withoutMediaIds($loaded->blocks)), 'path' => $loaded->path_ro, 'locales' => $loaded->published_locales,
            'gallery' => $this->collectionKeys($loaded, 'gallery'), 'plan' => $this->collectionKeys($loaded, 'plan'), 'counts' => array_diff_key($this->counts(), ['revisions' => 1, 'sources' => 1])]);
        $this->assertSame('published', $loaded->status);
        $this->assertSame(1, Category::count(), 'Categoria existentă este actualizată, nu dublată.');
        $this->assertNotSame('Categorie din seed', Category::firstOrFail()->title['ro']);
        // blocurile indică spre media reîncărcată
        $gallery = collect($loaded->blocks['ro'])->where('type', 'gallery')->last();
        $this->assertSame($gallery['images'][0]['media_key'], Media::findOrFail($gallery['images'][0]['media_id'])->source_key);
        $price = Price::where('priceable_id', $loaded->id)->firstOrFail();
        $this->assertSame('44,875 Euro*', $price->raw_source_value);
        $this->assertNull($price->amount_minor);
        $this->assertFalse($price->is_public);
        $this->assertSame(1, Revision::where(['revisable_id' => $loaded->id, 'revisable_type' => $loaded->getMorphClass(), 'kind' => 'original'])->where('data->locale', 'ro')->count());

        // după încărcare, un delta pe aceeași sursă nu vede nicio schimbare (mapările de idempotență au fost refăcute)
        $before = $this->counts();
        $this->artisan('podreg:import:delta')->assertSuccessful();
        $this->assertSame(0, Revision::where('kind', 'editorial_proposal')->count());
        $this->assertSame($before['items'], CatalogItem::count());
        $this->assertSame($before['media'], Media::count());

        // câmpurile care nu vin de pe site (decizii comerciale, valori confirmate local, preț aprobat) supraviețuiesc reîncărcării
        $loaded->forceFill(['price_display' => 'public', 'configurator_enabled' => true, 'sku' => 'SKU-LOCAL', 'delivery_stage' => 'kit', 'area_built_m2' => 51.5, 'area_useful_m2' => 44,
            'spec_sources' => ['area_built_m2' => ['source' => 'măsurătoare', 'checked_at' => '2026-12-01']]])->save();
        $approved = Price::create(['priceable_type' => $loaded->getMorphClass(), 'priceable_id' => $loaded->id, 'kind' => 'from', 'amount_minor' => 4487500, 'currency' => 'EUR', 'vat_mode' => 'excluded',
            'is_from' => true, 'is_public' => true, 'approval_status' => 'approved', 'raw_source_value' => '44,875 Euro*', 'source' => 'https://legacy.test/cabane-case-lemn/model-test/']);
        $this->artisan('podreg:import:load-snapshot', ['--dir' => $dir])->assertSuccessful();
        $kept = $loaded->fresh();
        $this->assertSame(['public', true, 'SKU-LOCAL', 'kit'], [$kept->price_display, $kept->configurator_enabled, $kept->sku, $kept->delivery_stage->value]);
        $this->assertEquals([51.5, 44.0], [(float) $kept->area_built_m2, (float) $kept->area_useful_m2], 'Valoarea confirmată local nu e înlocuită, iar NULL din snapshot nu șterge nimic.');
        $this->assertSame('măsurătoare', $kept->spec_sources['area_built_m2']['source']);
        $this->assertSame(1, $kept->levels, 'Câmpul necompletat local se ia de pe site.');
        $this->assertNotNull(Price::find($approved->id), 'Prețul aprobat nu se șterge.');
        $this->assertSame(1, Price::where('priceable_id', $kept->id)->where('approval_status', 'draft')->count());
        $this->assertStringContainsString('44,875 Euro*', json_encode(collect($kept->blocks['ro'])->firstWhere('type', 'price_note')), 'Blocul cu șirul exact al prețului rămâne în conținut.');

        $this->artisan('podreg:import:load-snapshot', ['--dir' => $dir, '--as-draft' => true])->assertSuccessful();
        $this->assertSame(0, CatalogItem::where('status', 'published')->count());
    }

    public function test_committed_snapshot_is_loadable_and_carries_no_secrets(): void
    {
        $dir = database_path('fixtures/import/site-snapshot');
        if (! is_file($dir.'/manifest.json')) {
            $this->markTestSkipped('Snapshotul site-ului nu este prezent.');
        }
        $all = '';
        foreach (glob($dir.'/*.json') as $file) {
            $all .= (string) file_get_contents($file);
        }
        $this->assertDoesNotMatchRegularExpression('/_wpnonce|"password"|"api_token"|<script/i', $all);
        $this->artisan('podreg:import:load-snapshot')->assertSuccessful();
        $this->artisan('podreg:import:load-snapshot')->assertSuccessful();
        $manifest = json_decode((string) file_get_contents($dir.'/manifest.json'), true);
        $this->assertSame($manifest['counts']['catalog_items'], CatalogItem::count());
        $this->assertSame($manifest['counts']['pages'], Page::count());
        $this->assertSame($manifest['counts']['media'], Media::count());
        // prețurile de pe site: aprobate cu separatorul de mii, șirul original păstrat, nimic ambiguu
        $this->assertSame(26, Price::where('approval_status', 'approved')->where('is_public', true)->whereNotNull('amount_minor')->whereNull('ambiguity')->count());
        $this->assertSame(0, Price::whereNotNull('ambiguity')->whereNotNull('amount_minor')->count());
        $saintDenis = Price::where('source', 'https://podreg.ro/cabane-case-lemn/cabana-saint-denis/')->firstOrFail();
        $this->assertSame(['44,875 Euro*', 4487500, 'EUR', 'excluded', true], [$saintDenis->raw_source_value, $saintDenis->amount_minor, $saintDenis->currency, $saintDenis->vat_mode, $saintDenis->is_from]);
        $this->assertSame(1173700, Price::where('source', 'https://podreg.ro/foisor-gradina-medias/')->value('amount_minor'));
        $this->assertSame('RON', Price::where('source', 'https://podreg.ro/foisor-gradina-medias/')->value('currency'));
        // tariful generic pe m² nu apare în niciun fișier comis al importului
        foreach (File::allFiles(database_path('fixtures/import')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/\d+\s*(?:EUR|euro|€)\s*\/\s*m(?:²|2|p)\b/iu', $file->getContents(), $file->getRelativePathname());
        }
        // paginile demo ale temei și vechii termeni nu mai sunt în snapshot; adresele demo răspund 410
        foreach (['our-clients', 'service-plus', 'privacy-policy', '404-page', 'termeni-si-conditii'] as $code) {
            $this->assertNull(Page::where('source_key', "wp:/$code/")->first(), $code);
        }
        $this->assertSame(0, Page::where('source_key', 'like', 'wp:/layouts/%')->count());
        $this->assertSame(410, (int) Redirect::where('from_path', '/our-clients/')->value('status'));
        $this->assertSame('removed', ImportSource::where('source_key', 'wp:/layouts/header-default/')->firstOrFail()->meta['exception_kind']);
        $this->assertStringContainsString('Înlocuită cu text nou', ImportSource::where('source_key', 'wp:/termeni-si-conditii/')->value('exception_reason'));
    }

    public function test_theme_demo_pages_are_removed_with_410_and_old_terms_are_not_imported(): void
    {
        $this->discover();
        foreach (['/our-clients/', '/layouts/header-default/', '/en/service-plus/', '/termeni-si-conditii/'] as $path) {
            $this->siteOverrides[$path] = [200, $this->simplePage('Demo', 'https://legacy.test'.$path, 'Dear Customers, text demo al temei cu un preț orientativ de 123 EUR/m², fără TVA.')];
            ImportSource::create(['source_key' => 'wp:'.$path, 'url' => 'https://legacy.test'.$path, 'type' => 'page', 'locale' => str_starts_with($path, '/en/') ? 'en' : 'ro', 'state' => 'discovered', 'discovered_via' => ['sitemap']]);
        }
        $pages = Page::count();
        $this->importAll(['--publish-as-is' => true]);
        $this->importAll(['--refetch' => true]);

        foreach (['/our-clients/', '/layouts/header-default/', '/en/service-plus/'] as $path) {
            $src = ImportSource::where('source_key', 'wp:'.$path)->firstOrFail();
            $this->assertSame(['exception', 'removed', OwnerDecisions::REMOVED_REASON, null], [$src->state, $src->meta['exception_kind'], $src->exception_reason, $src->entity_id], $path);
            $this->assertSame([410, null], [(int) Redirect::where('from_path', $path)->value('status'), Redirect::where('from_path', $path)->value('to_path')], $path);
        }
        $terms = ImportSource::where('source_key', 'wp:/termeni-si-conditii/')->firstOrFail();
        $this->assertSame(['exception', 'replaced', OwnerDecisions::REPLACED_REASON], [$terms->state, $terms->meta['exception_kind'], $terms->exception_reason]);
        $this->assertNull(Redirect::where('from_path', '/termeni-si-conditii/')->first(), 'Adresa termenilor se păstrează pentru pagina nouă.');
        $this->assertSame(0, Page::whereIn('code', ['our-clients', 'service-plus', 'termeni-si-conditii', 'header-default'])->count());
        $this->assertStringNotContainsString('123 EUR', json_encode(Page::all()->toArray()).json_encode(Revision::all()->toArray()));
        $this->assertSame([], app(Reconciler::class)->run(false)['unresolved']);
        $this->assertNull(Discoverer::exceptionFor('https://legacy.test/contact/'));
        $this->assertSame(OwnerDecisions::REMOVED_REASON, Discoverer::exceptionFor('https://legacy.test/en/layouts/panel-bar-1/'));
    }

    private function withoutMediaIds(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        unset($node['media_id']);

        return array_map(fn ($v) => $this->withoutMediaIds($v), $node);
    }

    private function collectionKeys(CatalogItem $item, string $collection): array
    {
        return DB::table('mediables')->join('media', 'media.id', '=', 'mediables.media_id')->where(['mediable_type' => $item->getMorphClass(), 'mediable_id' => $item->id, 'collection' => $collection])
            ->orderBy('position')->pluck('media.source_key')->all();
    }
}
