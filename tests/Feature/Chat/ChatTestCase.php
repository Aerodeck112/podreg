<?php

namespace Tests\Feature\Chat;

use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\CostGuard;
use App\Domain\Chat\FaqImporter;
use App\Domain\Chat\Knowledge\Indexer;
use App\Models\CatalogItem;
use App\Models\Chat\Conversation;
use App\Models\Faq;
use Database\Seeders\PilotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class ChatTestCase extends TestCase
{
    use RefreshDatabase;

    protected ?string $token = null;

    protected ?\Closure $responder = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // niciun apel real la furnizor
        $this->seed(PilotSeeder::class);
        app(Indexer::class)->rebuild();
        app(CostGuard::class)->reset();
    }

    protected function item(string $code): CatalogItem
    {
        return CatalogItem::where('code', $code)->firstOrFail();
    }

    protected function ask(string $text, ?string $page = null, string $locale = 'ro', array $extra = []): TestResponse
    {
        $res = $this->postJson('/chat/message', ['token' => $this->token, 'locale' => $locale, 'page' => $page, 'text' => $text] + $extra);
        $this->token = $res->json('token') ?? $this->token;
        $this->assertNull($res->json('error'), 'Asistentul a întors eroarea generică (excepție internă): '.$res->json('text'));

        return $res;
    }

    protected function conversation(): Conversation
    {
        return Conversation::where('token_hash', hash('sha256', (string) $this->token))->firstOrFail();
    }

    /** Importă propunerile (neaprobate) și aprobă una, ca un om din panou. */
    protected function approveFaq(string $questionRo): Faq
    {
        app(FaqImporter::class)->import();
        $faq = Faq::all()->first(fn (Faq $f) => $f->t('question', 'ro', false) === $questionRo);
        $this->assertNotNull($faq, "Întrebarea nu există în fixture: {$questionRo}");
        $faq->update(['approved_for_ai' => true]);

        return $faq;
    }

    protected function useAnthropic(): void
    {
        config(['chat.anthropic.api_key' => 'test-key-not-real']);
        ChatSettings::set('provider', 'anthropic');
    }

    /** Răspuns fals de la Messages API (JSON validat de schemă în blocul de text). Poate fi schimbat în același test. */
    protected function fakeAnthropic(array $output, int $in = 900, int $out = 120, string $stop = 'end_turn'): void
    {
        $this->respondWith(fn () => Http::response([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => $stop,
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($output, JSON_UNESCAPED_UNICODE)]],
            'usage' => ['input_tokens' => $in, 'output_tokens' => $out],
        ]));
    }

    protected function respondWith(\Closure $responder): void
    {
        if ($this->responder === null) {
            Http::fake(['api.anthropic.com/*' => fn ($request) => ($this->responder)($request)]);
        }
        $this->responder = $responder;
    }

    /** Clientul de test taie bara finală; URL-urile publice sunt canonice CU ea (ca în PublicTestCase). */
    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;
        if (str_starts_with($uri, 'http://') || str_starts_with($uri, 'https://')) {
            return $uri;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($uri, '/');
    }
}
