<?php

namespace Tests\Feature\Shop;

use Database\Seeders\Tiny22LaunchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Tiny22SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_product_page_is_listed_in_the_romanian_sitemap_with_trailing_slash(): void
    {
        $this->seed();
        $this->assertStringNotContainsString('tiny-house-22', $this->get('/sitemap-ro.xml')->assertOk()->getContent());

        $this->seed(Tiny22LaunchSeeder::class);
        $this->assertMatchesRegularExpression('#<loc>[^<]+/tiny-house-22/</loc>#', $this->get('/sitemap-ro.xml')->assertOk()->getContent());
    }
}
