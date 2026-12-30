<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\CartService;
use App\Domain\Shop\DeliveryResolver;
use App\Domain\Shop\OrderPlacer;
use App\Domain\Shop\SkuChecklist;
use App\Domain\Shop\SkuPricing;
use App\Domain\Shop\SkuReadiness;
use App\Models\Price;
use App\Models\Shop\BankAccount;
use App\Models\Shop\Cart;
use App\Models\Shop\DeliveryZone;
use App\Models\Shop\Order;
use App\Models\Shop\Sku;
use App\Models\Shop\TermsVersion;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\BaselineSeeder;
use Database\Seeders\Tiny22DraftSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bază comună pentru testele magazinului. TOATE cifrele sunt DATE DE TEST artificiale
 * (exemplul din mandat: total 100.000 RON, avans 5.000 RON) — nu descriu produsul real.
 */
abstract class ShopTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $finance;

    protected User $sales;

    protected Sku $sku;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Settings::flush();
        $this->seed(BaselineSeeder::class);
        $this->seed(Tiny22DraftSeeder::class);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'password' => 'parola-admin'])->fresh();
        $this->finance = User::factory()->create(['role' => 'finance', 'password' => 'parola-financiar'])->fresh();
        $this->sales = User::factory()->create(['role' => 'sales'])->fresh();
        Settings::set('crm.notification_emails', ['vanzari@podreg.test'], 'crm');
        $this->sku = Sku::tiny22();
    }

    /** URL-urile publice au bara finală canonică; clientul de test al Laravel o taie implicit. */
    protected function prepareUrlForRequest($uri)
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $url = parent::prepareUrlForRequest($uri);
        if ($path !== '/' && str_ends_with($path, '/') && ! str_contains($url, '?')) {
            $url .= '/';
        }

        return $url;
    }

    /** Clientul de test nu are „cookie jar”: păstrăm cookie-ul coșului între cereri, ca un browser. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === CartService::COOKIE) {
                $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
            }
        }

        return $response;
    }

    protected function forgetBrowser(): void
    {
        $this->unencryptedCookies = [];
        $this->defaultCookies = [];
        $this->flushSession();
        $this->app->forgetInstance(CartService::class);
    }

    /** SKU complet configurat cu DATE DE TEST: 100.000 RON TVA inclus, avans fix 5.000 RON, stoc 1, zonă RO cu costuri 0. */
    protected function makeSellable(array $sku = [], array $price = [], bool $bank = true, bool $terms = true, bool $zone = true, bool $activate = true): Sku
    {
        $this->sku->forceFill(array_merge([
            'content' => ['ro' => ['name' => 'Casa de 22 m² TEST']],
            'stock_qty' => 1, 'deposit_type' => 'fixed', 'deposit_fixed_minor' => 500000, 'allow_full_payment' => true,
            'payment_currency' => null, 'reservation_hours' => 72,
        ], $sku))->save();
        if ($price !== ['none' => true]) {
            $this->price($price);
        }
        if ($bank) {
            BankAccount::create(['version' => 1, 'beneficiary' => 'TEST BENEFICIAR SRL', 'bank_name' => 'BANCA TEST', 'iban' => 'RO49AAAA1B31007593840000',
                'currency' => $this->sku->payment_currency ?: ($price['currency'] ?? 'RON'), 'is_active' => true, 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        }
        if ($terms) {
            TermsVersion::create(['code' => 'shop_terms', 'version' => 1, 'locale' => 'ro', 'title' => 'Termeni TEST', 'body' => 'Text de test.', 'status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        }
        if ($zone) {
            $this->zone();
        }
        $this->validateChecklist();
        if ($activate) {
            app(SkuReadiness::class)->setInfoCampaign($this->sku, $this->admin, true);
            $blockers = app(SkuReadiness::class)->transferBlockers($this->sku->fresh(), 'ro', true);
            if ($blockers === [] || (array_keys($blockers) === ['out_of_stock'] && $this->sku->stock_qty !== null)) {
                app(SkuReadiness::class)->activate($this->sku->fresh(), $this->admin);
            } else {
                // teste de blocaj: SKU forțat „active” ca să demonstrăm că fiecare condiție lipsă oprește singură transferul
                $this->sku->forceFill(['status' => 'active'])->save();
            }
        }

        return $this->sku = $this->sku->fresh();
    }

    protected function price(array $over = []): Price
    {
        return Price::create(array_merge([
            'priceable_type' => $this->sku->getMorphClass(), 'priceable_id' => $this->sku->id, 'kind' => 'base', 'version' => 1,
            'amount_minor' => 10000000, 'currency' => 'RON', 'basis' => 'fixed', 'vat_mode' => 'included', 'vat_rate_bp' => null,
            'is_public' => true, 'approval_status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now(), 'source' => 'DATĂ DE TEST',
        ], $over));
    }

    protected function zone(array $over = []): DeliveryZone
    {
        return DeliveryZone::create(array_merge([
            'sku_id' => $this->sku->id, 'name' => 'TEST RO', 'country' => 'RO', 'postal_prefix' => null,
            'transport_minor' => 0, 'crane_minor' => 0, 'assembly_minor' => 0, 'currency' => 'RON', 'vat_mode' => 'included', 'vat_rate_bp' => null,
            'is_active' => true, 'approved_by' => $this->admin->id, 'approved_at' => now(),
        ], $over));
    }

    protected function validateChecklist(?string $group = null): void
    {
        $c = app(SkuChecklist::class);
        foreach ($this->sku->checklist()->when($group, fn ($q) => $q->where('group', $group))->get() as $item) {
            $c->complete($item, $this->admin, 'TEST');
            $c->validate($item, $this->admin);
        }
    }

    protected function cart(string $access = 'ok', string $ground = 'ready', ?string $postal = '547535'): Cart
    {
        $cart = Cart::create(['token_hash' => hash('sha256', bin2hex(random_bytes(20))), 'status' => 'open', 'locale' => 'ro', 'last_activity_at' => now()]);
        app(DeliveryResolver::class)->check($this->sku, 'RO', 'Răstolița', $postal, $access, $ground, $cart);
        app(CartService::class)->add($cart, $this->sku, 1, null);

        return $cart->fresh();
    }

    protected function checkoutData(Cart $cart, array $over = []): array
    {
        $totals = app(SkuPricing::class)->totals($this->sku->fresh(), 1, $cart->deliveryCheck);

        return array_replace_recursive([
            'customer_type' => 'person', 'name' => 'Ana Test', 'email' => 'ana@example.test', 'phone' => '0752 000 000',
            'billing' => ['street' => 'Str. Test 1', 'city' => 'Brașov', 'county' => 'Brașov', 'postal_code' => '500001', 'country' => 'RO'],
            'site' => ['address' => 'Teren test nr. 5', 'locality' => 'Răstolița', 'postal_code' => '547535', 'country' => 'RO'],
            'payment_choice' => 'deposit', 'terms_version_id' => TermsVersion::current('shop_terms', 'ro')?->id, 'price_hash' => $totals->priceHash,
        ], $over);
    }

    protected function placeOrder(array $over = [], ?string $key = null): Order
    {
        $cart = $this->cart();

        return app(OrderPlacer::class)->place($cart, $this->checkoutData($cart, $over), 'ro', $key);
    }
}
