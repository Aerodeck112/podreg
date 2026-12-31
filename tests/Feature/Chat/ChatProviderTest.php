<?php

namespace Tests\Feature\Chat;

use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\CostGuard;
use App\Models\Chat\Unanswered;
use App\Models\Chat\Usage;
use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Furnizor configurabil: local implicit, Anthropic prin HTTP (fals în teste), fallback, limite de cost, limită de cereri. */
class ChatProviderTest extends ChatTestCase
{
    private const PM = '/cabane-case-lemn/poiana-marului/';

    public function test_default_provider_is_local_and_makes_no_network_calls(): void
    {
        Http::fake();
        $res = $this->ask('Este montajul inclus?', self::PM)->assertOk();
        $this->assertTrue($res->json('answered'));
        Http::assertNothingSent();
        $this->assertSame('local', $this->conversation()->messages()->where('role', 'assistant')->oldest('id')->first()->provider);
        $this->assertSame('no-store, private', $res->headers->get('Cache-Control'));
    }

    public function test_anthropic_request_shape_sources_and_usage_accounting(): void
    {
        $this->useAnthropic();
        $this->fakeAnthropic(['answer' => 'Nu. Montajul pe teren se calculează separat.', 'answered' => true, 'used_sources' => [1], 'needs_human' => false], 1000, 200);

        $res = $this->ask('Este montajul inclus?', self::PM)->assertOk();

        $this->assertSame('Nu. Montajul pe teren se calculează separat.', $res->json('text'));
        $this->assertSame(self::PM, $res->json('sources.0.url'));
        Http::assertSent(function (Request $request) {
            $d = $request->data();
            $this->assertSame('https://api.anthropic.com/v1/messages', $request->url());
            $this->assertSame('test-key-not-real', $request->header('x-api-key')[0]);
            $this->assertSame('2026-10-21', $request->header('anthropic-version')[0]);
            $this->assertSame('claude-opus-5-6', $d['model']);
            $this->assertSame('low', $d['output_config']['effort']);
            $this->assertSame('json_schema', $d['output_config']['format']['type']);
            $this->assertFalse($d['output_config']['format']['schema']['additionalProperties']);
            $this->assertLessThanOrEqual(4000, $d['max_tokens']);
            $this->assertArrayNotHasKey('thinking', $d);
            $this->assertSame('user', $d['messages'][0]['role']);
            $this->assertStringContainsString('The visitor is on the page of the model: Cabana Poiana Mărului', $d['system']);
            $this->assertStringContainsString('<visitor_message>Este montajul inclus?</visitor_message>', end($d['messages'])['content']);

            return true;
        });
        $c = $this->conversation();
        $this->assertSame(1000, $c->tokens_in);
        $this->assertSame(200, $c->tokens_out);
        $this->assertSame(1000 * 4 + 200 * 20, $c->cost_micro); // 4 USD / 20 USD la un milion de tokeni
        $usage = Usage::where('provider', 'anthropic')->firstOrFail();
        $this->assertSame([1, 0, 8000], [$usage->requests, $usage->failures, (int) $usage->cost_micro]);
    }

    public function test_api_key_comes_only_from_env_config_and_missing_key_means_local(): void
    {
        ChatSettings::set('provider', 'anthropic');
        config(['chat.anthropic.api_key' => null]);
        Http::fake();
        $this->assertTrue($this->ask('Este montajul inclus?', self::PM)->json('answered'));
        Http::assertNothingSent();
        $this->assertNull(Setting::where('key', 'like', '%api_key%')->first());
    }

    public function test_provider_outage_falls_back_to_local_and_contact_stays_available(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'overloaded_error']], 529)]);

        $res = $this->ask('Este montajul inclus?', self::PM)->assertOk();
        $this->assertTrue($res->json('answered'));
        $this->assertStringContainsString('Nu este inclus', $res->json('text'));
        $this->assertSame(self::PM, $res->json('sources.0.url'));
        $this->assertSame('+40752675675', $res->json('contact.phone'));
        $m = $this->conversation()->messages()->where('role', 'assistant')->oldest('id')->first();
        $this->assertSame('local', $m->provider);
        $this->assertContains('fallback:http_529', $m->flags);
        $this->assertSame(1, Usage::where('provider', 'anthropic')->value('failures'));
    }

    public function test_timeout_refusal_and_invalid_output_all_fall_back(): void
    {
        $this->useAnthropic();
        $this->respondWith(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
        $this->assertStringContainsString('Nu este inclus', $this->ask('Este montajul inclus?', self::PM)->json('text'));

        foreach (['refusal', 'schema_enforcement_failed', 'max_tokens'] as $stop) {
            app(CostGuard::class)->reset();
            $this->token = null;
            $this->fakeAnthropic(['answer' => 'x', 'answered' => true, 'used_sources' => [], 'needs_human' => false], 500, 10, $stop);
            $res = $this->ask('Este montajul inclus?', self::PM);
            $this->assertStringContainsString('Nu este inclus', $res->json('text'), $stop);
            $this->assertContains('fallback:stop_'.$stop, $this->conversation()->messages()->where('role', 'assistant')->oldest('id')->first()->flags);
        }

        app(CostGuard::class)->reset();
        $this->token = null;
        $this->respondWith(fn () => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'nu e JSON']], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]));
        $this->assertStringContainsString('Nu este inclus', $this->ask('Este montajul inclus?', self::PM)->json('text'));
    }

    public function test_provider_down_and_no_local_answer_gives_honest_message_with_transfer(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response([], 500)]);
        // există o bucată potrivită la nivel de document, dar nicio propoziție care să răspundă ⇒ local nu are răspuns
        $res = $this->ask('Ce trebuie pregătit pe teren?')->assertOk();

        $this->assertFalse($res->json('answered'));
        $this->assertStringContainsString('Nu pot confirma asta de aici', $res->json('text'));
        $this->assertStringContainsString('Vrei să trimit', $res->json('text'));
        $this->assertSame('offered', $res->json('handoff.stage'));
        $this->assertSame('+40 752 675 675', $res->json('contact.phone_display'));
        $this->assertSame(1, Unanswered::count());
    }

    public function test_external_model_saying_it_has_no_answer_becomes_the_honest_no_answer_path(): void
    {
        $this->useAnthropic();
        $this->fakeAnthropic(['answer' => 'Nu pot confirma.', 'answered' => false, 'used_sources' => [], 'needs_human' => true]);
        $res = $this->ask('Este montajul inclus pe timp de iarnă?', self::PM);
        $this->assertFalse($res->json('answered'));
        $this->assertSame('offered', $res->json('handoff.stage'));
        $this->assertSame([], $res->json('sources'));
    }

    public function test_circuit_breaker_stops_calling_a_failing_provider(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response([], 500)]);
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($this->ask('Este montajul inclus?', self::PM)->json('answered'));
        }
        Http::assertSentCount(3); // după 3 eșecuri, întrerupătorul rămâne deschis
        $this->assertTrue(app(CostGuard::class)->breakerOpen());
        $this->assertContains('local:breaker_open', $this->conversation()->messages()->where('role', 'assistant')->latest('id')->first()->flags);
    }

    public function test_daily_monthly_and_conversation_cost_limits_switch_to_local(): void
    {
        $this->useAnthropic();
        Http::fake();
        ChatSettings::set('limits.daily_cost_usd', 1);
        Usage::create(['day' => now()->toDateString(), 'provider' => 'anthropic', 'cost_micro' => 1_000_000]);
        $res = $this->ask('Este montajul inclus?', self::PM);
        $this->assertTrue($res->json('answered')); // limita atinsă nu oprește asistentul, doar furnizorul extern
        $this->assertContains('local:daily_limit', $this->conversation()->messages()->where('role', 'assistant')->oldest('id')->first()->flags);

        Usage::query()->delete();
        Usage::create(['day' => now()->startOfMonth()->toDateString(), 'provider' => 'anthropic', 'cost_micro' => 70_000_000]);
        $this->token = null;
        $this->ask('Este montajul inclus?', self::PM);
        $expected = now()->day === 1 ? 'local:daily_limit' : 'local:monthly_limit';
        $this->assertContains($expected, $this->conversation()->messages()->where('role', 'assistant')->oldest('id')->first()->flags);

        Usage::query()->delete();
        $this->token = null;
        $this->ask('Vreau să vorbesc cu cineva', self::PM);
        $this->conversation()->forceFill(['cost_micro' => 600_000])->save();
        $this->ask('Nu');
        $this->ask('Este montajul inclus?', self::PM);
        $this->assertContains('local:conversation_limit', $this->conversation()->messages()->where('role', 'assistant')->latest('id')->first()->flags);
        Http::assertNothingSent();
    }

    public function test_rate_limit_returns_a_friendly_429_with_contact(): void
    {
        ChatSettings::set('limits.rate_per_minute', 3);
        for ($i = 0; $i < 3; $i++) {
            $this->ask('Este montajul inclus?', self::PM)->assertOk();
        }
        $res = $this->postJson('/chat/message', ['locale' => 'ro', 'text' => 'Este montajul inclus?', 'token' => $this->token]);
        $res->assertStatus(429);
        $this->assertTrue($res->json('limited'));
        $this->assertStringContainsString('+40 752 675 675', $res->json('text'));
    }

    public function test_conversation_message_limit_and_input_validation(): void
    {
        ChatSettings::set('limits.messages_per_conversation', 2);
        $this->ask('Este montajul inclus?', self::PM);
        $this->ask('Cât costă?', self::PM);
        $res = $this->ask('Și transportul?', self::PM);
        $this->assertStringContainsString('limita acestei conversații', $res->json('text'));
        $this->assertSame('offered', $res->json('handoff.stage'));

        $this->postJson('/chat/message', ['locale' => 'de', 'text' => 'x'])->assertStatus(422);
        $this->postJson('/chat/message', ['locale' => 'ro', 'text' => str_repeat('a', 2001)])->assertStatus(422);
        $this->postJson('/chat/message', ['locale' => 'ro', 'text' => ''])->assertStatus(422);
    }

    public function test_disabled_assistant_answers_503_with_contact(): void
    {
        ChatSettings::set('enabled', false);
        $res = $this->postJson('/chat/message', ['locale' => 'ro', 'text' => 'Salut']);
        $res->assertStatus(503);
        $this->assertStringContainsString('+40 752 675 675', $res->json('text'));
    }
}
