<?php

namespace Tests\Feature\Ops;

use App\Models\CatalogItem;
use App\Models\Page;
use App\Models\Price;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstallContentTest extends TestCase
{
    use RefreshDatabase;

    /** Adresele publice sunt canonice cu bara finală, pe care clientul de test ar tăia-o. */
    protected function prepareUrlForRequest($uri)
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim((string) $uri, '/');
    }

    public function test_a_new_installation_gets_the_whole_site_once_and_never_overwrites_edits(): void
    {
        Storage::fake('public');
        $this->withoutVite();
        $this->seed();
        $this->assertSame(0, CatalogItem::count());

        $this->artisan('podreg:install-content')->assertSuccessful();

        foreach (['/', '/cabane-case-lemn/poiana-marului/', '/tiny-house-23/', '/termeni-si-conditii/'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/tiny-house-22/')->assertOk()->assertSee('14.000');
        $this->assertSame(26, Price::where('priceable_type', (new CatalogItem)->getMorphClass())->where('approval_status', 'approved')->count());

        $item = CatalogItem::where('code', '!=', '')->firstOrFail();
        $item->update(['title' => ['ro' => 'Titlu schimbat de om']]);
        $pages = Page::count();
        $this->artisan('podreg:install-content')->assertSuccessful();
        $this->assertSame('Titlu schimbat de om', $item->fresh()->t('title'));
        $this->assertSame($pages, Page::count());
    }
}
