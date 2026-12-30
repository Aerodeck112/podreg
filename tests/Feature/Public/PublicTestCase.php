<?php

namespace Tests\Feature\Public;

use App\Http\Requests\Public\LeadRequest;
use App\Models\CatalogItem;
use App\View\ItemPresenter;
use App\View\Nav;
use Database\Seeders\PilotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class PublicTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PilotSeeder::class);
        ItemPresenter::flush();
        Nav::flush();
    }

    /** Laravel's test client trims the trailing slash; public URLs are canonical WITH it, so keep the URI exactly as written. */
    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;
        if (Str::startsWith($uri, ['http://', 'https://'])) {
            return $uri;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($uri, '/');
    }

    protected function item(string $code): CatalogItem
    {
        return CatalogItem::where('code', $code)->firstOrFail();
    }

    protected function leadPayload(array $overrides = []): array
    {
        return $overrides + [
            'form' => 'contact',
            'name' => 'Ion Test',
            'email' => 'ion.test@example.test',
            'phone' => '0700 000 000',
            'message' => 'Aș vrea detalii despre o cabană.',
            'privacy' => '1',
            'idempotency_key' => (string) Str::uuid(),
            '_t' => LeadRequest::token(time() - 30),
            'locale' => 'ro',
        ];
    }

    /** @return array<int,array<string,mixed>> */
    protected function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $nodes = [];
        foreach ($m[1] as $raw) {
            $decoded = json_decode($raw, true);
            $this->assertNotNull($decoded, 'JSON-LD invalid: '.json_last_error_msg());
            $nodes[] = $decoded;
        }

        return $nodes;
    }
}
