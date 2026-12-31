<?php

namespace Tests\Feature\Cms;

use App\Domain\Google\GoogleTags;
use App\Domain\Google\SearchConsole;
use App\Domain\Google\SearchConsoleException;
use App\Domain\Seo\SeoAudit;
use App\Filament\Pages\Cms\GoogleSeo;
use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\Setting;
use App\Support\Settings;
use Database\Seeders\PublicFaqSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class GoogleSeoTest extends CmsTestCase
{
    private static ?string $pem = null;

    private function key(): string
    {
        if (! self::$pem) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), self::$pem);
        }

        return json_encode(['type' => 'service_account', 'client_email' => 'raport@proiect-test.iam.gserviceaccount.com', 'private_key' => self::$pem, 'token_uri' => 'https://evil.example.test/token']);
    }

    public function test_only_administrators_open_the_page(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(GoogleSeo::class)->assertOk()->assertSee('Ce este pornit')->assertSee('Conectează Google');
        foreach ([$this->editor, $this->translator, $this->sales] as $user) {
            $this->actingAs($user);
            Livewire::test(GoogleSeo::class)->assertForbidden();
        }
    }

    public function test_ids_are_validated_saved_and_audited(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(GoogleSeo::class)->fillForm(['ga4_id' => 'UA-123-1', 'ads_id' => '"><script>', 'google_verification' => 'x', 'sc_site' => 'podreg'])
            ->call('save')->assertHasFormErrors(['ga4_id', 'ads_id', 'google_verification', 'sc_site']);
        $this->assertNull(setting('analytics.ga4_id'));

        Livewire::test(GoogleSeo::class)->fillForm(['ga4_id' => 'G-TEST12345', 'google_verification' => '<meta name="google-site-verification" content="abcDEF_123-456xyz" />', 'sc_site' => 'https://podreg.ro'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('G-TEST12345', setting('analytics.ga4_id'));
        $this->assertSame('abcDEF_123-456xyz', setting('google.site_verification'));
        $this->assertSame('https://podreg.ro/', setting('google.sc_site'));
        $this->assertTrue(AuditLog::where('action', 'cms.google.updated')->exists());

        Livewire::test(GoogleSeo::class)->fillForm(['ga4_id' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertNull(setting('analytics.ga4_id'));
    }

    public function test_tag_manager_replaces_direct_tags_and_ads_need_marketing_consent(): void
    {
        $this->app['env'] = 'production';
        $this->assertNull(GoogleTags::client());
        Settings::set('analytics.ga4_id', 'G-TEST12345', 'google');
        $this->assertSame(['ga4' => 'G-TEST12345'], GoogleTags::client());
        $this->assertFalse(GoogleTags::needsMarketing());
        $this->assertStringNotContainsString('doubleclick', json_encode(GoogleTags::csp()));
        Settings::set('google.ads_id', 'AW-123456789', 'google');
        Settings::set('google.ads_lead_label', 'AbCdEf_123', 'google');
        $this->assertSame(['ga4' => 'G-TEST12345', 'ads' => 'AW-123456789', 'lead' => 'AbCdEf_123'], GoogleTags::client());
        $this->assertTrue(GoogleTags::needsMarketing());
        Settings::set('google.gtm_id', 'GTM-ABC1234', 'google');
        $this->assertSame(['gtm' => 'GTM-ABC1234'], GoogleTags::client());
        $this->app['env'] = 'testing';
        $this->assertNull(GoogleTags::client(), 'în afara producției nu pornește nimic');
    }

    public function test_search_console_key_is_encrypted_never_shown_and_report_is_displayed(): void
    {
        $this->actingAs($this->admin);
        Settings::set('google.sc_site', 'https://podreg.ro/', 'google');
        Livewire::test(GoogleSeo::class)->callAction('connect', ['key' => '{"type":"authorized_user"}']);
        $this->assertNull(setting('google.sc_credentials'));
        Livewire::test(GoogleSeo::class)->callAction('connect', ['key' => $this->key()])->assertDontSee('PRIVATE KEY');
        $stored = Setting::where('key', 'google.sc_credentials')->first();
        $this->assertTrue($stored->is_secret);
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($stored->value));
        $this->assertStringNotContainsString('PRIVATE KEY', AuditLog::all()->toJson());

        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'jeton', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'https://www.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fpodreg.ro%2F/searchAnalytics/query' => function (Request $r) {
                $row = ['clicks' => 1234, 'impressions' => 45678, 'ctr' => 0.027, 'position' => 8.44];

                return match (true) {
                    ($r['scope'] ?? null) === 'generativeAi' => Http::response(['error' => []], 400),
                    ($r['dimensions'] ?? null) === ['query'] => Http::response(['rows' => [$row + ['keys' => ['<b>cabane</b> din lemn']]]]),
                    ($r['dimensions'] ?? null) === ['page'] => Http::response(['rows' => [$row + ['keys' => ['https://podreg.ro/proces/']]]]),
                    default => Http::response(['rows' => [$row]]),
                };
            },
        ]);
        Livewire::test(GoogleSeo::class)->callAction('refresh')
            ->assertSee('1.234')->assertSee('8,4')->assertSee('<b>cabane</b> din lemn')->assertDontSeeHtml('<b>cabane</b> din lemn')->assertSee('Google nu a oferit aceste date');
        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), 'oauth2')) {
                return false;
            }
            [$h, $c, $s] = explode('.', $r['assertion']);
            $claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
            $public = openssl_pkey_get_details(openssl_pkey_get_private(self::$pem))['key'];

            return $claims['scope'] === 'https://www.googleapis.com/auth/webmasters.readonly' && $claims['exp'] - $claims['iat'] === 3600
                && openssl_verify("$h.$c", base64_decode(strtr($s, '-_', '+/')), $public, OPENSSL_ALGO_SHA256) === 1;
        });

        Livewire::test(GoogleSeo::class)->callAction('disconnect');
        $this->assertNull(setting('google.sc_credentials'));
        $this->assertNull(setting('google.sc_report'));
    }

    public function test_a_google_error_is_explained_and_keeps_the_last_report(): void
    {
        $console = app(SearchConsole::class);
        $console->connect($this->key());
        Settings::set('google.sc_site', 'sc-domain:podreg.ro', 'google');
        Settings::set('google.sc_report', ['vechi' => true], 'google');
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'jeton']), '*' => Http::response(['error' => ['message' => 'no access']], 403)]);
        try {
            $console->refresh();
            $this->fail('trebuia să dea eroare');
        } catch (SearchConsoleException $e) {
            $this->assertStringContainsString('raport@proiect-test.iam.gserviceaccount.com', $e->getMessage());
        }
        $this->assertSame(['vechi' => true], setting('google.sc_report'));
        $this->assertSame($e->getMessage(), setting('google.sc_error')['message']);
        $this->artisan('seo:search-console')->assertFailed();
        $console->disconnect();
        $this->artisan('seo:search-console')->assertSuccessful();
    }

    public function test_prepared_questions_are_added_once_and_not_approved_for_the_assistant(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(GoogleSeo::class)->callAction('faq');
        $this->assertSame(10, Faq::where('is_active', true)->count());
        $this->assertSame(0, Faq::where('approved_for_ai', true)->count());
        Faq::query()->first()->update(['is_active' => false]);
        $this->assertSame(0, PublicFaqSeeder::load());
        $this->assertSame(9, Faq::where('is_active', true)->count());
    }

    public function test_audit_lists_weak_pages(): void
    {
        $this->artisan('db:seed', ['--class' => 'PilotSeeder']);
        $audit = SeoAudit::run();
        $this->assertGreaterThan(0, $audit['checked']);
        foreach ($audit['rows'] as $r) {
            $this->assertNotEmpty($r['issues']);
            $this->assertStringContainsString('/edit', GoogleSeo::editUrl($r['model']));
        }
        $this->actingAs($this->admin);
        Livewire::test(GoogleSeo::class)->assertOk()->assertSee('Pagini de îmbunătățit');
    }
}
