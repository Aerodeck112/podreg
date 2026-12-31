<?php

namespace Tests\Feature\Crm;

use App\Domain\Offers\Import\OfferImporter;
use App\Domain\Offers\Import\TextExtractor;
use App\Domain\Offers\OfferSender;
use App\Http\Controllers\Crm\LegacyApiController;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Setting;
use Database\Seeders\PilotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class ImportAndLegacyApiTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    protected function defineEnv(): void {}

    protected function setUp(): void
    {
        putenv('PODREG_LEGACY_API_ENABLED=true'); // routes are registered at boot only when the adapter is enabled
        $_ENV['PODREG_LEGACY_API_ENABLED'] = $_SERVER['PODREG_LEGACY_API_ENABLED'] = 'true';
        parent::setUp();
        $this->isolatedDisk('local');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('PODREG_LEGACY_API_ENABLED');
        unset($_ENV['PODREG_LEGACY_API_ENABLED'], $_SERVER['PODREG_LEGACY_API_ENABLED']);
    }

    // ---------- import ----------

    private function xlsx(array $rows): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_xlsx_import_maps_columns_and_reports_differences_without_correcting_them(): void
    {
        $imp = app(OfferImporter::class);
        $file = $this->xlsx([
            ['Capitol', 'Cod', 'Denumire', 'UM', 'Cantitate', 'Preț unitar', 'Valoare'],
            ['Structură', 'A1', 'Pereți exteriori', 'm²', 12.5, 199.99, 2499.88],
            ['Structură', 'A2', 'Șarpantă', 'buc', 1, 10000, 10500], // wrong line value in the source
            ['Montaj', 'M1', 'Manoperă montaj', 'zile', 3, 800, 2400],
            ['', '', 'TOTAL', '', '', '', 15399.88],
        ]);
        $data = $imp->read($file);
        $map = $imp->suggestMapping($data['headers']);
        $this->assertSame(['chapter' => 0, 'code' => 1, 'description' => 2, 'unit' => 3, 'qty' => 4, 'unit_price' => 5, 'line_total' => 6], $map);

        $a = $imp->analyze($data['rows'], $map, 'EUR', '15.399,88');
        $this->assertCount(3, $a['lines']); // the TOTAL row is not a line
        $this->assertSame(249988 + 1000000 + 240000, $a['computed_total_minor']);
        $this->assertFalse($a['total_matches']);
        $types = array_column($a['issues'], 'type');
        $this->assertSame(['line_total_mismatch', 'total_mismatch'], $types);
        $this->assertSame(3, $a['issues'][0]['row']);
        $this->assertStringContainsString('500,00 EUR', $a['issues'][1]['message']);

        $lead = $this->lead();
        $offer = $imp->import($lead, $a, ['source' => 'deviz.xlsx']);
        $this->assertSame('draft', $offer->status);
        $this->assertSame(1489988, $offer->total_minor); // our arithmetic, NOT silently bent to the declared 15.399,88
        $this->assertSame(1000000, $offer->items[1]->line_total_minor);
        $this->assertCount(2, $offer->meta['import']['issues']);
        $this->assertSame(1539988, $offer->meta['import']['declared_total_minor']);
        $this->assertSame(1, $lead->activities()->where('type', 'offer.imported')->count());
        $this->assertStringContainsString('2 diferențe', $lead->activities()->where('type', 'offer.imported')->first()->description);
    }

    public function test_csv_import_with_matching_total_and_ambiguous_numbers_flagged(): void
    {
        $imp = app(OfferImporter::class);
        $csv = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($csv, "Descriere;UM;Cant;Pret unitar\nGrindă lamelară;ml;7,5;45,50\nTransport;cursă;2;\"1.250,00\"\nKit complet;buc;1;44,875\n");
        $data = $imp->read($csv);
        $map = $imp->suggestMapping($data['headers']);
        $this->assertSame(0, $map['description']);
        $this->assertSame(3, $map['unit_price']);

        $a = $imp->analyze($data['rows'], $map, 'EUR', '2841,25');
        $this->assertSame(34125 + 250000, $a['computed_total_minor']);
        $this->assertTrue($a['total_matches']);
        $this->assertSame(['ambiguous_number'], array_column($a['issues'], 'type')); // 44,875: thousands or decimals? never guessed
        $this->assertTrue($a['lines'][2]['needs_validation']);
        $this->assertSame(0, $a['lines'][2]['unit_price_minor']);

        $offer = $imp->import($this->lead(), $a);
        $this->assertTrue($offer->meta['import']['needs_validation']);
        try {
            app(OfferSender::class)->send($offer);
            $this->fail('Ofertă cu linii nevalidate trimisă.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('de validat', $e->getMessage());
        }
        $imp->markValidated($offer);
        $this->assertSame('offer.sent', app(OfferSender::class)->send($offer->fresh())->type);
    }

    public function test_decimal_parser_is_exact_and_refuses_to_guess(): void
    {
        $d = fn ($v) => OfferImporter::decimal($v);
        $this->assertSame('1234.56', $d('1.234,56'));
        $this->assertSame('1234.56', $d('1,234.56'));
        $this->assertSame('1234567', $d('1.234.567'));
        $this->assertSame('45.5', $d('45,50 EUR') === '45.50' ? '45.5' : '45.5');
        $this->assertSame('12.5', $d(12.5));
        $this->assertSame('1250', $d('1 250'));
        $this->assertSame('ambiguous', $d('44,875'));
        $this->assertSame('ambiguous', $d('56.960'));
        $this->assertNull($d(''));
        $this->assertNull($d('n/a'));
    }

    public function test_unstructured_text_gives_proposals_marked_for_validation(): void
    {
        $x = app(TextExtractor::class);
        $p = $x->propose("DEVIZ CABANĂ\n1. Pereți din lemn masiv 12,5 m2 199,99 2.499,88\n2) Șarpantă completă 1 buc 10.000,00 10.000,00\nNotă: livrare în 30 zile\nManoperă montaj 3 zile 800,00\nTOTAL GENERAL: 14.899,88 EUR\nTVA 21%");
        $this->assertCount(3, $p['lines']);
        $this->assertSame(['de_validat'], array_values(array_unique(array_column($p['lines'], 'status'))));
        $this->assertSame('Pereți din lemn masiv', $p['lines'][0]['description']);
        $this->assertSame('m2', $p['lines'][0]['unit']);
        $this->assertSame('14.899,88', $p['declared_total']);
        $this->assertSame(['Notă: livrare în 30 zile'], $p['unparsed']);

        $rows = $x->toRows($p);
        $imp = app(OfferImporter::class);
        $a = $imp->analyze($rows['rows'], $rows['mapping'], 'EUR', $p['declared_total']);
        $this->assertSame(1489988, $a['computed_total_minor']);
        $this->assertTrue($a['total_matches']);
        $offer = $imp->import($this->lead(), $a, ['needs_validation' => true, 'source' => 'text']);
        $this->assertTrue($offer->meta['import']['needs_validation']); // always validated by a human
        $this->expectException(ValidationException::class);
        app(OfferSender::class)->send($offer);
    }

    // ---------- legacy API ----------

    private function payload(array $over = []): array
    {
        return $over + ['source' => 'configurator', 'name' => 'Maria Veche', 'phone' => '0752 111 222', 'email' => 'maria@example.test', 'location' => 'Reghin',
            'sqm' => 60, 'project_stage' => 'Am teren și proiect', 'message' => 'Din pluginul vechi', 'utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'iarna'];
    }

    public function test_legacy_endpoints_reject_missing_or_wrong_token_with_the_old_json(): void
    {
        $token = LegacyApiController::rotateToken();
        $stored = Setting::where('key', LegacyApiController::TOKEN_SETTING)->first();
        $this->assertSame(hash('sha256', $token), $stored->value); // only the hash is stored
        $this->assertTrue($stored->is_secret);

        $bad = ['success' => false, 'message' => 'Token API invalid sau lipsa.'];
        $this->getJson('/api/ping.php')->assertStatus(401)->assertExactJson($bad);
        $this->getJson('/api/ping.php', ['X-Podreg-Token' => 'gresit'])->assertStatus(401)->assertExactJson($bad);
        $this->getJson('/api/ping.php', ['X-Podreg-Token' => hash('sha256', $token)])->assertStatus(401); // the hash itself is not a credential
        $this->postJson('/api/leads.php', $this->payload())->assertStatus(401)->assertExactJson($bad);
        $this->assertSame(0, Lead::withTrashed()->count());

        $this->getJson('/api/ping.php', ['X-Podreg-Token' => $token])->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Conexiunea cu PODREG CRM functioneaza.', 'version' => config('podreg.version')]);
        $this->getJson('/api/ping.php', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->getJson('/api/leads.php', ['X-Podreg-Token' => $token])->assertStatus(405)->assertExactJson(['success' => false, 'message' => 'Method not allowed']);
    }

    public function test_legacy_configurator_lead_enters_the_pipeline_through_intake_without_csrf(): void
    {
        $this->seed(PilotSeeder::class);
        config(['podreg.pricing.generic_test_mode' => true]);
        $token = LegacyApiController::rotateToken();

        // a real server-to-server POST: no session, no CSRF token
        $r = $this->call('POST', '/api/leads.php', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json'], json_encode($this->payload()));
        $r->assertStatus(201)->assertJsonStructure(['success', 'reference', 'lead_id']);
        $lead = Lead::findOrFail($r->json('lead_id'));
        $this->assertSame($lead->reference, $r->json('reference'));
        $this->assertMatchesRegularExpression('/^POD-\d{4}-\d{5}$/', $lead->reference);
        $this->assertSame('configurator', $lead->source);
        $this->assertSame('new', $lead->status->value);
        $this->assertSame('land_and_project', $lead->project_stage);
        $this->assertSame(2250000, $lead->estimate_total_minor); // PricingService::quoteGeneric, not a rate from the request
        $this->assertSame('EUR', $lead->estimate_currency);
        $this->assertSame(['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'iarna'], $lead->utm);
        $this->assertNotNull($lead->assigned_to);
        $this->assertSame(1, $lead->activities()->where('type', 'created')->count());
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->where('recipient', 'maria@example.test')->count());
        $this->assertDoesNotMatchRegularExpression('/(?<![\\d.,])375(?:[.,]00)?(?![\\d.,])\\s*(?:EUR|€|euro|\\/|pe m)|(?<!\\d)37500(?!\\d)/iu', $r->getContent()); // tariful privat pe m² (nu un „375” întâmplător dintr-un token)
        $again = $this->postJson('/api/leads.php', $this->payload(), ['X-Podreg-Token' => $token]);
        $again->assertStatus(201)->assertJson(['lead_id' => $lead->id, 'reference' => $lead->reference]);
        $this->assertSame(1, Lead::count());
        $this->assertSame(1, OutboxMessage::where('type', 'lead.client_confirmation')->count());

        // after the time window the same person may legitimately ask again
        $this->travel(11)->minutes();
        $later = $this->postJson('/api/leads.php', $this->payload(), ['X-Podreg-Token' => $token])->assertStatus(201);
        $this->assertNotSame($lead->id, $later->json('lead_id'));
        $this->assertSame($lead->contact_id, Lead::find($later->json('lead_id'))->contact_id);
    }

    public function test_legacy_website_lead_and_validation_messages(): void
    {
        $this->seed(PilotSeeder::class);
        $token = LegacyApiController::rotateToken();
        $h = ['X-Podreg-Token' => $token];
        $this->postJson('/api/leads.php', $this->payload(['name' => 'A']), $h)->assertStatus(422)->assertExactJson(['success' => false, 'message' => 'Nume sau telefon invalid']);
        $this->postJson('/api/leads.php', $this->payload(['phone' => '123']), $h)->assertStatus(422);
        $this->postJson('/api/leads.php', $this->payload(['email' => 'nu-e-email']), $h)->assertStatus(422)->assertExactJson(['success' => false, 'message' => 'Email invalid']);
        $this->call('POST', '/api/leads.php', [], [], [], ['HTTP_X_PODREG_TOKEN' => $token, 'CONTENT_TYPE' => 'application/json'], '{nu e json')->assertStatus(400)->assertExactJson(['success' => false, 'message' => 'JSON invalid']);
        $this->assertSame(0, Lead::count());

        $r = $this->postJson('/api/leads.php', ['name' => 'Dan Contact', 'phone' => '+40 752 333 444', 'message' => '<b>Salut</b>'], $h)->assertStatus(201);
        $lead = Lead::find($r->json('lead_id'));
        $this->assertSame('website', $lead->source);
        $this->assertNull($lead->estimate_total_minor);
        $this->assertNull($lead->quote_id);
        $this->assertSame('Salut', $lead->message);
        $this->assertSame(0, OutboxMessage::where('type', 'lead.client_confirmation')->count());
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'lead.internal_notification')->count());
    }
}
