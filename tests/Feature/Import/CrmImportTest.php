<?php

namespace Tests\Feature\Import;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadNote;
use App\Models\LegacyIdMap;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\OfferSection;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrmImportTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $dump;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/podreg-crm-test-'.bin2hex(random_bytes(5));
        File::ensureDirectoryExists($this->root);
        config(['import.storage_root' => $this->root]);
        // discuri izolate per test (nu directorul comun al Storage::fake, pe care îl golesc alte rulări paralele de teste)
        foreach (['local'] as $disk) {
            config(["filesystems.disks.$disk.root" => $this->root.'/disk-'.$disk]);
            Storage::forgetDisk($disk);
        }
        $this->dump = database_path('fixtures/import/crm_v031_sample.sql');
        $this->storage = database_path('fixtures/import/crm_storage');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        Storage::forgetDisk('local');
        parent::tearDown();
    }

    private function import(?string $dump = null, array $extra = []): void
    {
        $this->artisan('podreg:import:crm', ['--dump' => $dump ?? $this->dump, '--storage' => $this->storage] + $extra)->assertSuccessful();
    }

    private function counts(): array
    {
        return ['users' => User::count(), 'contacts' => Contact::count(), 'leads' => Lead::count(), 'notes' => LeadNote::count(), 'tasks' => Task::count(), 'offers' => Offer::count(),
            'items' => OfferItem::count(), 'sections' => OfferSection::count(), 'activities' => Activity::count(), 'settings' => Setting::where('group', 'legacy')->count(),
            'audit' => AuditLog::where('action', 'legacy.update_history')->count(), 'documents' => LeadDocument::count(), 'maps' => LegacyIdMap::count(), 'sequences' => DB::table('sequences')->count()];
    }

    private function report(string $suffix = ''): array
    {
        return json_decode((string) file_get_contents($this->root."/reports/crm-reconcile$suffix.json"), true);
    }

    public function test_imports_all_tables_with_mapping_rules(): void
    {
        $this->import();

        $this->assertSame(['users' => 4, 'contacts' => 9, 'leads' => 10, 'notes' => 4, 'tasks' => 4, 'offers' => 4, 'items' => 7, 'sections' => 3, 'activities' => 5, 'settings' => 6, 'audit' => 2, 'documents' => 3, 'maps' => 52, 'sequences' => 1], $this->counts());

        // utilizatori: roluri mapate, parole nereutilizate, resetare obligatorie
        $roles = User::where('legacy_source', 'crm_v031')->orderBy('legacy_id')->get()->map(fn ($u) => $u->role->value)->all();
        $this->assertSame(['superadmin', 'admin', 'sales', 'sales'], $roles);
        $viewer = User::where('email', 'cititor@example.test')->firstOrFail();
        $this->assertFalse($viewer->is_active);
        foreach (User::where('legacy_source', 'crm_v031')->get() as $u) {
            $this->assertTrue($u->must_reset_password);
            $this->assertStringNotContainsString('FIXTUREHASH', $u->getRawOriginal('password'));
            $this->assertFalse(Hash::check('FIXTUREHASHNOTREAL', $u->getRawOriginal('password')));
        }

        // lead: referință, status, sume istorice în unități minore, UTC, UTM, responsabil
        $lead = Lead::where('legacy_id', 1)->where('legacy_source', 'crm_v031')->firstOrFail();
        $this->assertSame('POD-2026-00001', $lead->reference);
        $this->assertSame('offer_sent', $lead->status->value);
        $this->assertSame(2250000, $lead->estimate_total_minor);
        $this->assertSame('EUR', $lead->estimate_currency);
        $this->assertSame('2026-01-15 08:30:00', $lead->created_at->format('Y-m-d H:i:s'), 'Iarna: Europe/Bucharest = UTC+2');
        $this->assertSame(['source' => 'google', 'medium' => 'cpc', 'campaign' => 'cabane-iarna'], $lead->utm);
        $this->assertSame(User::where('email', 'vanzari1@example.test')->value('id'), $lead->assigned_to);
        $this->assertStringContainsString("cu terasă.\nRevin", $lead->message);
        $this->assertSame("Model Poiana Mărului; l'aș vrea cu terasă.", Lead::where('legacy_id', 3)->value('message'));
        $this->assertSame('2026-06-30 20:59:59', Lead::where('legacy_id', 9)->firstOrFail()->created_at->format('Y-m-d H:i:s'), 'Vara: Europe/Bucharest = UTC+3');
        $this->assertSame(1331250, Lead::where('legacy_id', 4)->value('estimate_total_minor'));
        $this->assertNull(Lead::where('legacy_id', 2)->value('estimate_total_minor'));
        $this->assertSame('RON', Lead::where('legacy_id', 5)->value('estimate_currency'));
        $this->assertSame('new', Lead::where('legacy_id', 10)->firstOrFail()->status->value, 'Status necunoscut → new (raportat).');

        // contactul e separat de solicitare: același client, două proiecte
        $l1 = Lead::where('legacy_id', 1)->firstOrFail();
        $l6 = Lead::where('legacy_id', 6)->firstOrFail();
        $this->assertSame($l1->contact_id, $l6->contact_id);
        $this->assertSame('40700000001', $l1->contact->phone_normalized);

        // oferte: versiuni, sume, meta fără token, blocare după trimitere
        $v1 = Offer::where('legacy_id', 1)->firstOrFail();
        $v2 = Offer::where('legacy_id', 2)->firstOrFail();
        $this->assertSame('OF-2026-001', $v1->number);
        $this->assertSame($v1->number, $v2->number);
        $this->assertSame($v1->id, $v2->parent_offer_id);
        $this->assertSame(2795161, $v2->total_minor);
        $this->assertSame(485111, $v2->vat_minor);
        $this->assertSame(2100, $v2->vat_rate_bp);
        $this->assertSame('excluded', $v2->vat_mode);
        $this->assertSame('accepted', $v2->status);
        $this->assertNotNull($v2->locked_at);
        $this->assertSame('2026-01-29 07:00:00', $v1->sent_at->format('Y-m-d H:i:s'));
        $this->assertNull($v1->public_token_hash);
        $this->assertSame('Cabană 60 m²', $v1->meta['legacy']['cabin_title']);
        $this->assertArrayNotHasKey('public_token', $v1->meta['legacy']);
        $this->assertStringNotContainsString('fixturetoken', json_encode(Offer::all()->toArray()).json_encode(DB::table('legacy_id_maps')->get()));
        $draft = Offer::where('legacy_id', 3)->firstOrFail();
        $this->assertNull($draft->locked_at);
        $this->assertSame('OF-POD-2026-00003', $draft->number);
        $this->assertSame(3734500, Offer::where('legacy_id', 4)->value('total_minor'));

        // poziții + meta
        $optional = OfferItem::where('legacy_id', 5)->firstOrFail();
        $this->assertTrue($optional->is_optional);
        $this->assertSame('B.1', $optional->code);
        $this->assertSame('Opționale', $optional->chapter);
        $this->assertSame(60050, $optional->line_total_minor);
        $this->assertSame($v2->id, $optional->offer_id);
        $this->assertNull(OfferItem::where('legacy_id', 7)->value('chapter'));
        $this->assertSame("EXW Răstolița.\nTermen: 75 de zile.", OfferSection::where('legacy_id', 2)->value('body'));

        // sarcini, activități, istoricul actualizărilor
        $this->assertNull(Task::where('title', 'Verifică stocul de lemn')->firstOrFail()->due_at, 'Data zero din MySQL → NULL.');
        $this->assertSame('done', Task::where('title', 'Finalizează devizul')->value('status'));
        $this->assertSame(1, Activity::whereNull('lead_id')->count());
        $audit = AuditLog::where('action', 'legacy.update_history')->orderBy('id')->first();
        $this->assertSame('0.3.0', $audit->after['to_version']);
        $this->assertSame('b1.zip', $audit->after['backup_path']);

        // setări: secretele nu se importă; tariful confidențial e marcat secret
        $this->assertSame('PODREG (fixture)', Setting::where('key', 'legacy.crm_v031.company_name')->firstOrFail()->value);
        $this->assertNull(Setting::where('key', 'like', '%api_token%')->first());
        $this->assertNull(Setting::where('key', 'like', '%smtp_password%')->first());
        $this->assertTrue(Setting::where('key', 'legacy.crm_v031.estimate_price_sqm')->firstOrFail()->is_secret);
        $this->assertStringNotContainsString('FIXTURE-API-TOKEN', json_encode(Setting::all()->toArray()));

        // documente: metadate + fișiere copiate pe discul privat
        $doc = LeadDocument::where('original_name', 'schita-teren.pdf')->firstOrFail();
        $this->assertSame('local', $doc->disk);
        $this->assertSame('import', $doc->kind);
        Storage::disk('local')->assertExists($doc->path);
        $this->assertSame(hash_file('sha256', $this->storage.'/documents/doc_fixture_0001.pdf'), $doc->sha256);
        Storage::disk('local')->assertMissing(LeadDocument::where('original_name', 'contract-semnat.pdf')->value('path'));

        // contorul de referințe continuă după cel mai mare număr importat
        $this->assertSame(10, (int) DB::table('sequences')->where(['name' => 'lead', 'year' => 2026])->value('value'));
    }

    public function test_reconciliation_totals_match_and_orphans_are_reported(): void
    {
        $this->import();
        $r = $this->report();

        $this->assertSame(['leads_by_status' => true, 'lead_estimates' => true, 'offers_totals' => true, 'offers_by_status' => true, 'counts' => true], $r['reconciliation']['matches']);
        $this->assertSame(['EUR' => 23306250, 'RON' => 3734500], $r['reconciliation']['lead_estimates_minor_by_currency']['imported']);
        $this->assertSame($r['reconciliation']['lead_estimates_minor_by_currency']['source'], $r['reconciliation']['lead_estimates_minor_by_currency']['imported']);
        $this->assertSame(['EUR V1' => ['count' => 2, 'total_minor' => 8418500], 'EUR V2' => ['count' => 1, 'total_minor' => 2795161], 'RON V1' => ['count' => 1, 'total_minor' => 3734500]], $r['reconciliation']['offers_by_currency_version']['imported']);
        $this->assertSame(1, $r['reconciliation']['leads_by_status']['imported']['won']);

        $orphans = collect($r['orphans'])->map(fn ($o) => $o['table'].' '.$o['row'])->all();
        foreach (['notes id=5', 'offers id=5', 'offer_items id=8', 'offer_meta offer_id=996', 'offer_item_meta offer_item_id=997'] as $expected) {
            $this->assertContains($expected, $orphans);
        }
        $this->assertCount(5, $orphans);
        $this->assertSame(2, $r['files']['copied']);
        $this->assertSame('doc_fixture_0003_missing.pdf', $r['files']['missing'][0]['stored_name']);
        $secrets = implode(' | ', $r['secrets_to_rotate']);
        $this->assertStringContainsString('settings.api_token', $secrets);
        $this->assertStringContainsString('settings.smtp_password', $secrets);
        $this->assertStringContainsString('3 tokenuri publice', $secrets);
        $this->assertStringNotContainsString('FIXTURE-API-TOKEN', json_encode($r));
        $this->assertStringNotContainsString('fixturetoken', json_encode($r));
        $this->assertFileExists($this->root.'/reports/crm-reconcile.md');
    }

    public function test_reimport_twice_creates_zero_duplicates(): void
    {
        $this->import();
        $first = $this->counts();
        $stamp = Lead::where('legacy_id', 1)->value('updated_at');

        $this->import();
        $this->import();

        $this->assertSame($first, $this->counts());
        $this->assertEquals($stamp, Lead::where('legacy_id', 1)->value('updated_at'));
        $r = $this->report();
        $this->assertSame(10, $r['tables']['leads']['unchanged']);
        $this->assertArrayNotHasKey('created', $r['tables']['leads']);
        $this->assertArrayNotHasKey('created', $r['tables']['offers']);
        $this->assertSame(0, $r['files']['copied']);
        $this->assertSame(2, $r['files']['already_present']);
        $this->assertSame([], $r['conflicts']);
    }

    public function test_updated_export_updates_untouched_rows_but_keeps_local_edits(): void
    {
        $this->import();
        // editare locală în noul CRM
        $local = Lead::where('legacy_id', 4)->firstOrFail();
        $local->update(['status' => 'qualified', 'next_action' => 'Sună joi']);
        $before = $this->counts();

        // export mai nou: lead 2 și lead 4 modificate în sursă, plus un lead nou și o notă nouă
        $sql = (string) file_get_contents($this->dump);
        $sql = str_replace("'Întrebare despre foișor', 'new', NULL", "'Întrebare despre foișor — a revenit cu dimensiuni', 'contacted', 1250.75", $sql);
        $sql = str_replace("'Caut teren', NULL, 'contacted', 13312.50", "'Caut teren', 'Mesaj nou din sursă', 'lost', 13312.50", $sql);
        $sql .= "\nINSERT INTO `leads` (`id`,`reference`,`source`,`name`,`phone`,`email`,`status`,`estimate_total`,`estimate_currency`,`created_at`) VALUES (11,'POD-2026-00011','configurator','Client Unsprezece','0700 000 011',NULL,'new',NULL,'EUR','2026-07-05 10:00:00');\n";
        $sql .= "INSERT INTO `notes` (`id`,`lead_id`,`user_id`,`note`,`created_at`) VALUES (6,11,3,'Notă pentru lead-ul apărut între export și lansare.','2026-07-05 10:05:00');\n";
        $newer = $this->root.'/newer.sql';
        file_put_contents($newer, $sql);
        $this->import($newer);

        // neatins local → actualizat din sursă
        $l2 = Lead::where('legacy_id', 2)->firstOrFail();
        $this->assertSame('contacted', $l2->status->value);
        $this->assertSame(125075, $l2->estimate_total_minor);
        $this->assertStringContainsString('a revenit cu dimensiuni', $l2->message);
        // editat local → păstrat, raportat ca conflict
        $l4 = Lead::where('legacy_id', 4)->firstOrFail();
        $this->assertSame('qualified', $l4->status->value);
        $this->assertNull($l4->message);
        $this->assertSame('Sună joi', $l4->next_action);
        $r = $this->report();
        $this->assertSame([['table' => 'leads', 'legacy_id' => 4]], array_map(fn ($c) => ['table' => $c['table'], 'legacy_id' => $c['legacy_id']], $r['conflicts']));
        $this->assertSame(1, $r['tables']['leads']['updated']);
        $this->assertSame(1, $r['tables']['leads']['created']);
        // doar rândurile noi s-au adăugat
        $after = $this->counts();
        $this->assertSame($before['leads'] + 1, $after['leads']);
        $this->assertSame($before['notes'] + 1, $after['notes']);
        $this->assertSame($before['offers'], $after['offers']);
        $this->assertSame($before['users'], $after['users']);
        $this->assertSame(11, (int) DB::table('sequences')->where(['name' => 'lead', 'year' => 2026])->value('value'));

        // încă o rulare cu același export: stabil, conflictul rămâne raportat, nimic suprascris
        $this->import($newer);
        $this->assertSame($after, $this->counts());
        $this->assertSame('qualified', Lead::where('legacy_id', 4)->firstOrFail()->status->value);
    }

    public function test_dry_run_changes_nothing_and_existing_local_user_is_linked_not_overwritten(): void
    {
        $existing = User::factory()->create(['email' => 'patron@example.test', 'name' => 'Cont local existent']);
        $existing->forceFill(['role' => 'admin'])->save();
        $hash = $existing->fresh()->getRawOriginal('password');

        $this->import(null, ['--dry-run' => true]);
        $this->assertSame(0, Lead::count() + Offer::count() + LegacyIdMap::count() + Contact::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertTrue($this->report('-dry-run')['reconciliation']['matches']['offers_totals']);

        $this->import();
        $this->assertSame(4, User::count(), 'Contul local cu același e-mail este legat, nu dublat.');
        $fresh = $existing->fresh();
        $this->assertSame('Cont local existent', $fresh->name);
        $this->assertSame($hash, $fresh->getRawOriginal('password'));
        $this->assertFalse($fresh->must_reset_password);
        $this->assertSame($existing->id, Lead::where('legacy_id', 4)->value('assigned_to'));
        $this->import();
        $this->assertSame(4, User::count());
    }

    public function test_command_requires_a_source(): void
    {
        $this->artisan('podreg:import:crm')->assertExitCode(2);
        $this->artisan('podreg:import:crm', ['--dump' => $this->root.'/nu-exista.sql'])->assertExitCode(1);
    }
}
