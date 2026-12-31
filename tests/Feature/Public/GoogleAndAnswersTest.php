<?php

namespace Tests\Feature\Public;

use App\Support\Settings;
use Database\Seeders\PublicFaqSeeder;
use Illuminate\Support\Facades\Blade;

class GoogleAndAnswersTest extends PublicTestCase
{
    public function test_security_policy_allows_the_tour_and_map_providers_but_no_google_until_configured(): void
    {
        $csp = (string) $this->get('/')->assertOk()->headers->get('Content-Security-Policy');
        foreach (['script-src', 'connect-src', 'frame-src'] as $d) {
            $this->assertMatchesRegularExpression('#'.$d.' [^;]*https://app\.cloudpano\.com#', $csp);
        }
        $this->assertMatchesRegularExpression('#img-src [^;]*https://tile\.openstreetmap\.org#', $csp);
        $this->assertStringNotContainsString('googletagmanager', $csp);
    }

    public function test_google_configuration_reaches_the_page_only_in_production_and_never_as_a_running_script(): void
    {
        config(['ops.install.enforce' => false]);
        Settings::set('analytics.ga4_id', 'G-TEST12345', 'google');
        Settings::set('google.site_verification', 'abcDEF_123-456xyz', 'google');
        $this->get('/')->assertDontSee('google-tags', false)->assertSee('<meta name="google-site-verification" content="abcDEF_123-456xyz">', false);

        $this->app['env'] = 'production';
        $r = $this->get('/')->assertOk()->assertSee('id="google-tags"', false)->assertSee('G-TEST12345')->assertDontSee('src="https://www.googletagmanager.com', false)->assertDontSee('data-marketing', false);
        $this->assertStringContainsString('https://www.googletagmanager.com', (string) $r->headers->get('Content-Security-Policy'));
        Settings::set('google.ads_id', 'AW-123456789', 'google');
        $r = $this->get('/')->assertSee('data-marketing', false)->assertSee('de publicitate');
        $this->assertStringContainsString('https://www.googleadservices.com', (string) $r->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('googletagmanager', (string) $this->get('/admin/login')->headers->get('Content-Security-Policy'));
    }

    public function test_private_order_page_never_loads_google(): void
    {
        $this->assertStringContainsString(':tracking="false"', (string) file_get_contents(resource_path('views/shop/order.blade.php')));
        $this->app['env'] = 'production';
        Settings::set('analytics.ga4_id', 'G-TEST12345', 'google');
        $render = fn (string $attr) => Blade::render('<x-layouts.public title="Test" '.$attr.'>x</x-layouts.public>');
        $this->assertStringContainsString('google-tags', $render(''));
        $this->assertStringNotContainsString('google-tags', $render(':tracking="false"'));
    }

    public function test_model_and_category_answers_match_the_visible_price(): void
    {
        $html = $this->get('/cabane-case-lemn/poiana-marului/')->assertOk()->assertSee('Cât costă Cabana Poiana Mărului?')->getContent();
        $faq = collect($this->jsonLd($html))->firstWhere('@type', 'FAQPage');
        $answer = $faq['mainEntity'][0]['acceptedAnswer']['text'];
        $this->assertStringContainsString('56.960', $answer);
        $this->assertStringContainsString('fără TVA', $answer);
        $this->assertStringContainsString($answer, html_entity_decode($html), 'marcajul repetă textul vizibil');
        $this->assertStringNotContainsString('375', $answer);
        $this->get('/cabane-case-lemn/')->assertOk();
    }

    public function test_general_questions_are_shown_on_the_process_page(): void
    {
        $this->get('/proces/')->assertOk()->assertDontSee('id="intrebari"', false);
        PublicFaqSeeder::load();
        $html = $this->get('/proces/')->assertOk()->assertSee('Ce înseamnă kit de automontaj?')->getContent();
        $this->assertCount(10, collect($this->jsonLd($html))->firstWhere('@type', 'FAQPage')['mainEntity']);
        $this->get('/contact/')->assertDontSee('Ce înseamnă kit de automontaj?');
    }
}
