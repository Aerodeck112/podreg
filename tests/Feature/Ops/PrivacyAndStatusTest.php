<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\Health\HealthChecker;
use App\Domain\Ops\Privacy\PrivacyService;
use App\Models\AuditLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivacyAndStatusTest extends TestCase
{
    use OpsTestHelpers, RefreshDatabase;

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/private/privacy-exports/contact-*.zip')) ?: [] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** @return array{contact: int, lead: int} */
    private function contactWithLead(array $lead = [], array $contact = []): array
    {
        $cid = DB::table('contacts')->insertGetId($contact + [
            'name' => 'Maria Exemplu', 'email' => 'maria@example.test', 'email_normalized' => 'maria@example.test', 'phone' => '+40700000001',
            'phone_normalized' => '40700000001', 'locality' => 'Reghin', 'company_name' => 'Exemplu SRL', 'company_tax_id' => 'RO000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lid = DB::table('leads')->insertGetId($lead + [
            'reference' => 'POD-T-'.bin2hex(random_bytes(3)), 'contact_id' => $cid, 'name' => 'Maria Exemplu', 'email' => 'maria@example.test', 'phone' => '+40700000001',
            'location' => 'Reghin', 'message' => 'Vreau o cabană lângă pârâu.', 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lead_notes')->insert(['lead_id' => $lid, 'note' => 'A sunat soțul, Ion.', 'created_at' => now(), 'updated_at' => now()]);

        return ['contact' => $cid, 'lead' => $lid];
    }

    public function test_export_contains_contact_leads_and_related_rows(): void
    {
        $ids = $this->contactWithLead();
        $data = app(PrivacyService::class)->collect($ids['contact']);
        $this->assertSame('maria@example.test', $data['contact']['email']);
        $this->assertCount(1, $data['leads']);
        $this->assertSame('A sunat soțul, Ion.', $data['related']['lead_notes'][0]['note']);

        $this->artisan('privacy:export', ['contact' => $ids['contact']])->assertSuccessful();
        $files = glob(storage_path('app/private/privacy-exports/contact-'.$ids['contact'].'-*.zip'));
        $this->assertCount(1, $files);
        $zip = new \ZipArchive;
        $zip->open($files[0]);
        $json = json_decode($zip->getFromName('date.json'), true);
        $zip->close();
        $this->assertSame('Vreau o cabană lângă pârâu.', $json['leads'][0]['message']);
        $this->assertSame(1, AuditLog::where('action', 'privacy.exported')->count());
        $this->artisan('privacy:export', ['contact' => 999999])->assertFailed();
    }

    public function test_erase_anonymizes_personal_data(): void
    {
        // disc fals cu nume propriu: Storage::fake('local') împarte un director cu alte rulări paralele de teste
        $disk = 'ops-privacy-'.bin2hex(random_bytes(4));
        Storage::fake($disk);
        $ids = $this->contactWithLead();
        Storage::disk($disk)->put('leads/schita.pdf', 'PDF');
        Storage::disk($disk)->put('leads/contract.pdf', 'PDF');
        DB::table('lead_documents')->insert([
            ['lead_id' => $ids['lead'], 'kind' => 'attachment', 'original_name' => 'schita.pdf', 'disk' => $disk, 'path' => 'leads/schita.pdf', 'created_at' => now(), 'updated_at' => now()],
            ['lead_id' => $ids['lead'], 'kind' => 'signed_contract', 'original_name' => 'contract.pdf', 'disk' => $disk, 'path' => 'leads/contract.pdf', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // --dry-run nu schimbă nimic
        $this->artisan('privacy:erase', ['contact' => $ids['contact'], '--dry-run' => true])->assertSuccessful();
        $this->assertSame('maria@example.test', DB::table('contacts')->where('id', $ids['contact'])->value('email'));

        $this->artisan('privacy:erase', ['contact' => $ids['contact'], '--force' => true])->assertSuccessful();

        $contact = DB::table('contacts')->where('id', $ids['contact'])->first();
        $this->assertStringContainsString(PrivacyService::MARK, $contact->name);
        $this->assertNull($contact->email);
        $this->assertNull($contact->phone_normalized);
        $this->assertNotNull($contact->anonymized_at);
        $this->assertNull($contact->company_tax_id, 'fără documente financiare, nici datele de facturare nu rămân');

        $lead = DB::table('leads')->where('id', $ids['lead'])->first();
        $this->assertSame(PrivacyService::MARK, $lead->name);
        $this->assertNull($lead->email);
        $this->assertNull($lead->message);
        $this->assertNotNull($lead->reference, 'rândul rămâne pentru statistici');
        $this->assertSame(PrivacyService::MARK, DB::table('lead_notes')->where('lead_id', $ids['lead'])->value('note'));

        Storage::disk($disk)->assertMissing('leads/schita.pdf');
        Storage::disk($disk)->assertExists('leads/contract.pdf'); // document juridic păstrat
        $this->assertSame(1, AuditLog::where('action', 'privacy.erased')->count());
        $this->assertStringNotContainsString('maria@example.test', json_encode(AuditLog::where('action', 'privacy.erased')->first()->after));
    }

    public function test_erase_keeps_mandatory_financial_records(): void
    {
        if (! Schema::hasTable('orders')) {
            $this->markTestSkipped('Modulul magazin (tabelul orders) nu este prezent.');
        }
        $ids = $this->contactWithLead();
        // inserăm o comandă minimă, tolerând coloanele obligatorii ale modulului magazin
        $row = ['contact_id' => $ids['contact'], 'lead_id' => $ids['lead'], 'created_at' => now(), 'updated_at' => now()];
        foreach (Schema::getColumns('orders') as $col) {
            if (isset($row[$col['name']]) || $col['nullable'] || $col['default'] !== null || $col['auto_increment']) {
                continue;
            }
            $row[$col['name']] = str_contains($col['type_name'], 'int') || in_array($col['type_name'], ['numeric', 'decimal', 'tinyint', 'boolean'], true) ? 0 : 'T-'.bin2hex(random_bytes(4));
        }
        // comanda de test nu are SKU/cont bancar reale: amânăm verificarea cheilor străine (tranzacția testului nu se comite)
        DB::statement('PRAGMA defer_foreign_keys = ON');
        try {
            DB::table('orders')->insert($row);
        } catch (\Throwable $e) {
            $this->markTestSkipped('Nu pot construi o comandă de test pentru schema curentă: '.$e->getMessage());
        }
        $before = (array) DB::table('orders')->where('contact_id', $ids['contact'])->first();

        $report = app(PrivacyService::class)->erase($ids['contact']);

        $this->assertSame(1, $report['retained']['orders']);
        $this->assertEquals($before, (array) DB::table('orders')->where('contact_id', $ids['contact'])->first(), 'comanda rămâne neatinsă');
        $contact = DB::table('contacts')->where('id', $ids['contact'])->first();
        $this->assertNull($contact->email);
        $this->assertSame('RO000', $contact->company_tax_id, 'datele de facturare rămân cât există documente financiare');
    }

    public function test_retention_is_disabled_by_default_and_only_simulates(): void
    {
        $this->assertFalse((bool) config('ops.privacy.retention_enabled'));
        $old = now()->subMonths(30);
        $lost = $this->contactWithLead(['status' => 'lost', 'updated_at' => $old, 'created_at' => $old]);
        $spam = $this->contactWithLead(['quarantine' => 'spam_suspected', 'created_at' => now()->subDays(45), 'updated_at' => now()->subDays(45)], ['email' => 'spam@example.test']);
        $won = $this->contactWithLead(['status' => 'won', 'updated_at' => now()->subMonths(60), 'created_at' => now()->subMonths(60)], ['email' => 'client@example.test']);
        $recent = $this->contactWithLead(['status' => 'lost'], ['email' => 'recent@example.test']);

        $this->artisan('privacy:retention')->assertSuccessful(); // neactivat ⇒ simulare
        $this->assertSame('Maria Exemplu', DB::table('leads')->where('id', $lost['lead'])->value('name'));
        $this->assertSame(4, DB::table('leads')->count());

        $r = app(PrivacyService::class)->applyRetention(dryRun: true);
        $this->assertSame(1, $r['spam_deleted']);
        $this->assertSame(1, $r['lost_anonymized']);

        $this->artisan('privacy:retention', ['--force' => true])->assertSuccessful();
        $this->assertSame(PrivacyService::MARK, DB::table('leads')->where('id', $lost['lead'])->value('name'));
        $this->assertNull(DB::table('leads')->where('id', $spam['lead'])->first(), 'spamul vechi este șters');
        $this->assertNull(DB::table('contacts')->where('id', $spam['contact'])->first());
        $this->assertSame('Maria Exemplu', DB::table('leads')->where('id', $won['lead'])->value('name'), 'clienții câștigați nu se anonimizează automat');
        $this->assertSame('Maria Exemplu', DB::table('leads')->where('id', $recent['lead'])->value('name'));
    }

    public function test_retention_schedule_is_registered_but_gated(): void
    {
        $events = collect(app(Schedule::class)->events());
        $retention = $events->first(fn ($e) => str_contains($e->command ?? '', 'privacy:retention'));
        $this->assertNotNull($retention);
        $this->assertFalse($retention->filtersPass(app()), 'retenția nu rulează până la activarea explicită');
        $this->assertNotNull($events->first(fn ($e) => str_contains($e->command ?? '', 'ops:heartbeat')));
        $this->assertNotNull($events->first(fn ($e) => str_contains($e->command ?? '', 'ops:backup')));
    }

    public function test_heartbeat_and_health(): void
    {
        $this->assertNull(HealthChecker::lastCronRun());
        $this->artisan('ops:heartbeat')->assertSuccessful();
        $this->assertEqualsWithDelta(time(), HealthChecker::lastCronRun(), 5);

        $checks = collect(app(HealthChecker::class)->run())->keyBy('key');
        $this->assertTrue($checks['database']['ok']);
        $this->assertTrue($checks['migrations']['ok']);
        $this->assertTrue($checks['cron']['ok']);
        $this->assertTrue($checks['trust_key']['ok']);
        $this->assertFalse(collect(app(HealthChecker::class)->run('9.9.9'))->keyBy('key')['version']['ok']);

        $r = $this->getJson('/ops/health');
        $r->assertOk()->assertJson(['ok' => true]);
        $this->assertArrayNotHasKey('checks', $r->json(), 'fără token nu se dau detalii');
        config(['ops.health.token' => str_repeat('t', 40)]);
        $this->getJson('/ops/health?token='.str_repeat('t', 40))->assertOk()->assertJsonStructure(['checks', 'version']);
        $this->getJson('/ops/health?token=gresit')->assertJsonMissingPath('checks');
    }

    public function test_web_cron_is_disabled_by_default_and_token_protected(): void
    {
        $token = str_repeat('a1', 20);
        $this->get('/ops/web-cron/'.$token)->assertNotFound(); // dezactivat implicit

        config(['ops.cron.web_cron_enabled' => true, 'ops.cron.web_cron_token' => $token]);
        $this->get('/ops/web-cron/'.str_repeat('b2', 20))->assertNotFound();
        config(['ops.cron.web_cron_token' => 'scurt']);
        $this->assertNotSame(200, $this->get('/ops/web-cron/scurt')->getStatusCode(), 'un token scurt nu activează nimic');

        config(['ops.cron.web_cron_token' => $token]);
        Cache::flush(); // limita de 2 apeluri/minut a fost atinsă de încercările de mai sus
        $this->getJson('/ops/web-cron/'.$token)->assertOk()->assertJson(['ok' => true, 'ran' => true]);
        $this->getJson('/ops/web-cron/'.$token)->assertOk()->assertJson(['ran' => false]); // cel mult o dată pe minut
    }

    public function test_update_finalize_endpoint_requires_one_time_token(): void
    {
        config(['ops.update.workdir' => $dir = $this->tmpDir('upd')]);
        $this->post('/ops/update/finalize', ['token' => 'x', 'expected' => '0.1.0'])->assertNotFound();
        file_put_contents($dir.'/finalize.token', hash('sha256', 'bun').'|'.(time() - 5));
        $this->post('/ops/update/finalize', ['token' => 'bun', 'expected' => '0.1.0'])->assertNotFound(); // expirat
        $this->assertFileDoesNotExist($dir.'/finalize.token');
        $this->cleanupTmp();
    }
}
