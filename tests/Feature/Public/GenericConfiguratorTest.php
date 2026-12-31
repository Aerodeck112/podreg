<?php

namespace Tests\Feature\Public;

use App\Models\Lead;
use App\Models\Quote;
use App\Support\Settings;

class GenericConfiguratorTest extends PublicTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['podreg.pricing.generic_test_mode' => true]);
    }

    private function payload(string $sqm, array $extra = []): array
    {
        return $this->leadPayload($extra + ['form' => 'configurator', 'sqm' => $sqm, 'project_stage' => 'land_and_project', 'levels' => 2, 'structure_type' => 'lemn_masiv', 'message' => null]);
    }

    private function assertNoRateLeak(string $body, string $where): void
    {
        foreach (['375', '37500', '22.500', '22500', '2250000', '22,500', 'rate_minor', 'estimate_total', 'total_minor'] as $needle) {
            $this->assertStringNotContainsString($needle, (string) preg_replace('#<style\b[^>]*>.*?</style>#si', '', $body), // CSS-ul inline al altor module (ex. „.9375rem”) nu e conținut
                "„{$needle}” a scăpat în {$where}");
        }
    }

    public function test_page_keeps_the_legacy_route_and_fields_without_any_rate(): void
    {
        $res = $this->get('/configurator-cabane-lemn/')->assertOk();
        $html = $res->getContent();
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
        $this->assertMatchesRegularExpression('/type="range" min="10" max="300" step="1" value="60"/', $html);
        foreach (['name="name"', 'name="phone"', 'name="email"', 'name="location"', 'name="project_stage"', 'name="message"', 'name="privacy"', 'name="levels"', 'name="structure_type"'] as $field) {
            $this->assertStringContainsString($field, $html);
        }
        foreach (['Am teren și proiect', 'Am teren, dar nu am proiect', 'Am deja o schiță sau o idee', 'Doresc consultanță completă', 'Analizez momentan opțiunile'] as $stage) {
            $this->assertStringContainsString($stage, $html);
        }
        $this->assertNoRateLeak($html, 'HTML configurator');
        $this->assertNoRateLeak(implode(' ', array_map(fn ($v) => implode(' ', $v), $res->headers->all())), 'antete');
    }

    public function test_sixty_sqm_is_recorded_privately_and_answer_reveals_nothing(): void
    {
        $res = $this->postJson('/api/leads', $this->payload('60'))->assertCreated();
        $this->assertNoRateLeak($res->getContent(), 'răspuns API');
        $this->assertStringContainsString('exclusiv prin e-mail', $res->json('message'));

        $lead = Lead::first();
        $this->assertSame('configurator', $lead->source);
        $this->assertEquals(60.0, (float) $lead->sqm);
        $this->assertSame(2, (int) $lead->levels);
        $this->assertSame('lemn_masiv', $lead->structure_type);
        $quote = Quote::first();
        $this->assertSame(2250000, $quote->total_minor); // 60 × 375 EUR, doar în snapshotul privat
        $this->assertSame('email_only', $quote->visibility);
        $this->assertNoRateLeak(json_encode($quote->public_snapshot), 'public_snapshot');
        $this->assertSame($quote->id, $lead->quote_id);
    }

    public function test_limits_9_10_300_301(): void
    {
        $this->postJson('/api/leads', $this->payload('9'))->assertStatus(422)->assertJsonValidationErrors(['sqm']);
        $this->postJson('/api/leads', $this->payload('301'))->assertStatus(422)->assertJsonValidationErrors(['sqm']);
        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Quote::count());

        $this->postJson('/api/leads', $this->payload('10'))->assertCreated();
        $this->postJson('/api/leads', $this->payload('300'))->assertCreated();
        $this->assertSame([375000, 11250000], Quote::orderBy('id')->pluck('total_minor')->all());
    }

    public function test_classic_post_flow_does_not_leak_the_total_either(): void
    {
        $from = '/configurator-cabane-lemn/';
        $res = $this->from($from)->post('/cerere/', $this->payload('60'));
        $res->assertRedirect();
        $html = $this->get($from)->getContent();
        $this->assertStringContainsString(Lead::first()->reference, $html);
        $this->assertNoRateLeak($html, 'pagina de confirmare');

        $res = $this->from($from)->post('/cerere/', $this->payload('301', ['name' => 'Păstrează Numele']));
        $res->assertSessionHasErrors(['sqm']);
        $this->assertStringContainsString('Păstrează Numele', $this->get($from)->getContent());
    }

    public function test_required_legacy_fields(): void
    {
        $this->postJson('/api/leads', $this->payload('60', ['email' => '', 'project_stage' => '']))->assertStatus(422)->assertJsonValidationErrors(['email', 'project_stage']);
    }

    public function test_unconfirmed_commercial_rate_still_records_the_request_without_a_total(): void
    {
        config(['podreg.pricing.generic_test_mode' => false]);
        Settings::set('pricing.generic_confirmed', false);
        $this->postJson('/api/leads', $this->payload('60'))->assertCreated();
        $this->assertNull(Quote::first()->total_minor);
        $this->assertTrue((bool) Quote::first()->requires_offer);
    }
}
