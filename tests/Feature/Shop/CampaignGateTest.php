<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\CampaignGate;
use App\Domain\Shop\ShopReport;
use App\Models\Price;
use App\Models\Shop\Campaign;
use App\Models\Shop\ShopEvent;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;

/** Campania controlată din admin: interval (Europe/Bucharest), limbi, pagini, setarea tiny22.campaign_active, A/B. */
class CampaignGateTest extends ShopTestCase
{
    private function gate(): CampaignGate
    {
        return app(CampaignGate::class);
    }

    private function campaign(array $attrs = []): Campaign
    {
        $c = Campaign::where('code', 'tiny22')->first();
        $c->forceFill($attrs + ['is_enabled' => true, 'starts_at' => null, 'ends_at' => null])->save();

        return $c;
    }

    private function request(string $path, string $route = 'ro.catchall'): Request
    {
        $req = Request::create($path);
        $req->setRouteResolver(fn () => (new RoutingRoute('GET', '/{any}', []))->name($route));

        return $req;
    }

    public function test_campaign_is_off_by_default_and_while_the_sku_is_a_draft(): void
    {
        $this->assertFalse($this->gate()->isLive('ro'));
        $this->assertFalse((bool) setting('tiny22.campaign_active', false));
        // activată în admin, dar produsul e draft → tot oprită
        $this->campaign();
        $this->assertFalse($this->gate()->isLive('ro'));
        $this->assertNull($this->gate()->surface($this->request('/')));
        $this->assertSame('', trim(view('shop.partials.campaign')->render()));
        $this->assertSame('', trim(view('shop.partials.home-card')->render()));
    }

    public function test_interval_is_evaluated_in_bucharest_time_and_synced_to_the_setting(): void
    {
        $this->makeSellable();
        $tz = 'Europe/Bucharest';
        $this->campaign([
            'starts_at' => Carbon::parse('2027-03-01 00:00', $tz)->utc(),
            'ends_at' => Carbon::parse('2027-03-31 23:59', $tz)->utc(),
        ]);

        $this->travelTo(Carbon::parse('2027-02-28 23:30', $tz)); // 21:30 UTC, încă februarie la București
        $this->assertFalse($this->gate()->sync());
        $this->assertFalse((bool) app(Settings::class)->get('tiny22.campaign_active'));

        $this->travelTo(Carbon::parse('2027-03-01 00:10', $tz)); // 28 feb 22:10 UTC — la București a început
        $this->assertTrue($this->gate()->sync());
        $this->assertTrue((bool) app(Settings::class)->get('tiny22.campaign_active'));

        $this->travelTo(Carbon::parse('2027-04-01 00:05', $tz));
        $this->artisan('shop:housekeeping')->assertSuccessful(); // jobul periodic ține setarea la zi
        $this->assertFalse((bool) app(Settings::class)->get('tiny22.campaign_active'));
        $this->assertNull($this->gate()->surface($this->request('/')));
    }

    public function test_locale_and_page_rules(): void
    {
        $this->makeSellable();
        $this->campaign(['locales' => ['ro'], 'pages' => ['/', 'proiecte/*']]);
        $gate = $this->gate();

        $this->assertNotNull($gate->surface($this->request('/')));
        $this->assertNotNull($gate->surface($this->request('/proiecte/cabana-test/')));
        $this->assertNull($gate->surface($this->request('/contact/')));

        // limbă nepublicată / neinclusă
        app()->setLocale('en');
        $this->assertNull($gate->surface($this->request('/en/', 'en.home')));
        app()->setLocale('ro');

        // fără nicio suprafață activă nu se randază nimic
        $this->campaign(['show_popup' => false, 'show_mobile_cta' => false, 'ab_test_enabled' => false]);
        $this->assertNull($gate->surface($this->request('/')));
    }

    public function test_popup_markup_is_accessible_and_carries_no_unapproved_price(): void
    {
        $this->makeSellable(price: ['is_public' => false]);
        $this->campaign(['ab_test_enabled' => true, 'sources' => ['facebook'], 'device' => 'mobile']);
        $this->app->instance('request', $this->request('/'));
        $html = view('shop.partials.campaign')->render();

        foreach (['aria-labelledby="t22-title"', 'data-t22-close', 'aria-label="Închide"', 'data-t22-card', 'hidden', '/tiny-house-22/'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // rolul de dialog, capcana de focus și Escape sunt puse de script la deschidere (pe mobil e un panou compact, nemodal)
        $js = file_get_contents(public_path('shop-assets/campaign.js'));
        foreach (["'role', 'dialog'", "'aria-modal', 'true'", 'Escape', 'Tab', 'podreg_t22_closed', 'PodregSurfaces'] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }
        $this->assertStringNotContainsString('100.000', $html); // prețul nu e public → nu apare
        $this->assertStringNotContainsString('lei', $html);
        preg_match('/data-cfg="([^"]+)"/', $html, $m);
        $cfg = json_decode(html_entity_decode($m[1]), true);
        $this->assertTrue($cfg['ab']);
        $this->assertSame(['facebook'], $cfg['sources']);
        $this->assertSame('mobile', $cfg['device']);
        // fără urgență artificială
        foreach (['Ultimele', 'Grăbește', 'doar azi', 'Ofertă limitată'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_structured_data_only_with_an_approved_public_price(): void
    {
        $this->makeSellable();
        $html = $this->get('/tiny-house-22/')->assertOk()->getContent();
        $this->assertStringContainsString('application/ld+json', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $ld = json_decode($m[1], true);
        $this->assertSame('Product', $ld['@type']);
        $this->assertSame('100000.00', $ld['offers']['price']);
        $this->assertSame('RON', $ld['offers']['priceCurrency']);
        $this->assertArrayNotHasKey('aggregateRating', $ld);

        Price::query()->update(['is_public' => false]);
        $html = $this->get('/tiny-house-22/')->assertOk()->assertDontSee('100.000 lei')->getContent();
        $this->assertStringNotContainsString('application/ld+json', $html);
    }

    public function test_client_campaign_events_feed_the_ab_report_without_personal_data(): void
    {
        $this->makeSellable();
        foreach ([['campaign_impression', 'popup'], ['campaign_impression', 'popup'], ['campaign_click', 'popup'], ['campaign_impression', 'card'], ['campaign_close', 'popup']] as [$name, $variant]) {
            $this->postJson('/shop/track', ['name' => $name, 'variant' => $variant, 'surface' => $variant, 'locale' => 'ro'])->assertNoContent();
        }
        $this->postJson('/shop/track', ['name' => 'order_placed', 'variant' => 'popup'])->assertStatus(422); // evenimentele de comandă vin doar de pe server
        $this->postJson('/shop/track', ['name' => 'campaign_click', 'variant' => 'altceva'])->assertStatus(422);

        $this->assertSame(5, ShopEvent::count());
        $this->assertNull(ShopEvent::first()->order_id);
        $ab = app(ShopReport::class)->abTest();
        $this->assertSame(2, $ab['popup']['impressions']);
        $this->assertSame(1, $ab['popup']['clicks']);
        $this->assertSame(1, $ab['popup']['closes']);
        $this->assertSame(1, $ab['card']['impressions']);
        $this->assertSame(0, $ab['card']['clicks']);
    }
}
