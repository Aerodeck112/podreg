<?php

namespace Tests\Feature\Shop;

use App\Filament\Pages\Shop\ShopDashboard;
use App\Filament\Pages\Shop\Tiny22Checklist;
use App\Filament\Resources\Shop\BankAccounts\BankAccountResource;
use App\Filament\Resources\Shop\BankAccounts\Pages\ManageBankAccounts;
use App\Filament\Resources\Shop\Campaigns\Pages\ManageCampaigns;
use App\Filament\Resources\Shop\Exceptions\Pages\ManagePaymentExceptions;
use App\Filament\Resources\Shop\FxRules\Pages\ManageFxRules;
use App\Filament\Resources\Shop\Logistics\Pages\ManageLogisticsRequests;
use App\Filament\Resources\Shop\Orders\OrderResource;
use App\Filament\Resources\Shop\Orders\Pages\ListOrders;
use App\Filament\Resources\Shop\Orders\Pages\ViewOrder;
use App\Filament\Resources\Shop\Skus\Pages\EditSku;
use App\Filament\Resources\Shop\Skus\Pages\ListSkus;
use App\Filament\Resources\Shop\Terms\Pages\ManageTerms;
use App\Filament\Resources\Shop\Zones\Pages\ManageDeliveryZones;
use App\Models\AuditLog;
use App\Models\Shop\BankAccount;
use App\Models\Shop\Campaign;
use App\Models\Shop\DeliveryZone;
use App\Models\Shop\Payment;
use App\Models\Shop\TermsVersion;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** Zona „Magazin” din admin: pagini, drepturi pe roluri și acțiunile financiare. */
class FilamentShopTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_all_shop_pages_render_for_an_administrator(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 2]);
        $order = $this->placeOrder();
        $this->actingAs($this->admin);

        foreach ([ShopDashboard::class, Tiny22Checklist::class, ListOrders::class, ListSkus::class, ManageBankAccounts::class, ManageTerms::class, ManageDeliveryZones::class,
            ManageLogisticsRequests::class, ManagePaymentExceptions::class, ManageCampaigns::class, ManageFxRules::class] as $page) {
            Livewire::test($page)->assertOk();
        }
        Livewire::test(ViewOrder::class, ['record' => $order->id])->assertOk()
            ->assertSee($order->number)->assertSee('TEST BENEFICIAR SRL')->assertSee('Nicio încasare confirmată');
        Livewire::test(EditSku::class, ['record' => $this->sku->id])->assertOk();
        Livewire::test(Tiny22Checklist::class)->assertSee('23 din 23 puncte validate')->assertSee('Toate condițiile pentru comandă sunt îndeplinite');
        Livewire::test(ShopDashboard::class)->assertSee('NU este venit');
    }

    public function test_role_boundaries(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();

        // vânzări: văd comenzile, nu văd conturi bancare și nu pot confirma încasări
        $this->actingAs($this->sales);
        $this->assertTrue(OrderResource::canAccess());
        $this->assertFalse(BankAccountResource::canAccess());
        Livewire::test(ManageBankAccounts::class)->assertForbidden();
        Livewire::test(ListOrders::class)->assertOk()->assertTableActionHidden('confirmPayment', $order)->assertTableActionHidden('cancel', $order);

        // financiar: confirmă încasări, dar nu anulează și nu schimbă stări de producție
        $this->actingAs($this->finance);
        Livewire::test(ListOrders::class)->assertTableActionVisible('confirmPayment', $order)->assertTableActionHidden('cancel', $order);
        Livewire::test(ManageBankAccounts::class)->assertOk()->assertActionVisible('changeAccount');
        Livewire::test(Tiny22Checklist::class)->assertOk()->assertActionHidden('activate')->assertDontSee('Salvează ca „completat”');
    }

    public function test_finance_confirms_a_payment_from_the_statement_and_duplicates_are_refused(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 2]);
        $order = $this->placeOrder();
        $other = $this->placeOrder(['email' => 'altul@example.test']);
        $this->actingAs($this->finance);

        Livewire::test(ListOrders::class)
            ->callTableAction('confirmPayment', $order, data: ['amount' => '5000', 'booked_on' => now()->toDateString(), 'bank_reference' => 'EXTRAS-77'])
            ->assertHasNoTableActionErrors();
        $order->refresh();
        $this->assertSame(500000, $order->paid_minor);
        $this->assertSame(9500000, $order->balance()->minor);
        $this->assertSame('confirmed', $order->fulfillment_status);

        // sumă scrisă ambiguu → eroare de validare, nimic înregistrat
        Livewire::test(ListOrders::class)
            ->callTableAction('confirmPayment', $other, data: ['amount' => '5.000,00', 'booked_on' => now()->toDateString(), 'bank_reference' => 'EXTRAS-78'])
            ->assertHasTableActionErrors(['amount']);
        // aceeași referință bancară → refuz
        Livewire::test(ListOrders::class)
            ->callTableAction('confirmPayment', $other, data: ['amount' => '5000', 'booked_on' => now()->toDateString(), 'bank_reference' => 'EXTRAS-77']);
        $this->assertSame(0, $other->fresh()->paid_minor);
        $this->assertSame(1, Payment::count());

        // fișa comenzii arată registrul
        Livewire::test(ViewOrder::class, ['record' => $order->id])->assertSee('EXTRAS-77')->assertSee('Rest de plată')
            ->callAction('refund', data: ['amount' => '1000', 'booked_on' => now()->toDateString(), 'bank_reference' => 'EXTRAS-90', 'note' => 'test restituire']);
        $this->assertSame(400000, $order->fresh()->paid_minor);
    }

    public function test_bank_account_change_from_admin_requires_the_password(): void
    {
        $this->makeSellable();
        $this->actingAs($this->finance);
        $data = ['beneficiary' => 'ALT BENEFICIAR TEST', 'bank_name' => 'ALTĂ BANCĂ TEST', 'iban' => 'RO13 BBBB 1B31 0075 9384 0001', 'currency' => 'RON'];

        Livewire::test(ManageBankAccounts::class)->callAction('changeAccount', data: $data + ['current_password' => 'gresita']);
        $this->assertSame(1, BankAccount::count());

        Livewire::test(ManageBankAccounts::class)->callAction('changeAccount', data: $data + ['current_password' => 'parola-financiar'])->assertHasNoActionErrors();
        $this->assertSame(2, BankAccount::count());
        $this->assertSame('RO13BBBB1B31007593840001', BankAccount::where('is_active', true)->value('iban'));
        $this->assertSame(1, AuditLog::where('action', 'shop.bank_account.changed')->count());
    }

    public function test_checklist_page_completes_validates_and_blocks_activation(): void
    {
        $this->actingAs($this->admin);
        $item = $this->sku->checklist()->where('key', 'name')->first();

        Livewire::test(Tiny22Checklist::class)
            ->assertSee('0 din 23 puncte validate')->assertSee('Nu este publică')
            ->set('notes.'.$item->id, 'Denumire confirmată în fișa semnată (TEST)')
            ->call('saveNote', $item->id)
            ->call('validateItem', $item->id)
            ->assertSee('1 din 23 puncte validate')
            ->callAction('activate');
        $this->assertNotNull($item->fresh()->validated_at);
        $this->assertSame('draft', $this->sku->fresh()->status); // activarea a fost refuzată: lipsesc 22 de puncte

        // campania informativă cere toate datele de prezentare
        Livewire::test(Tiny22Checklist::class)->callAction('infoOn');
        $this->assertFalse($this->sku->fresh()->info_campaign_enabled);
        $this->validateChecklist('presentation');
        Livewire::test(Tiny22Checklist::class)->callAction('infoOn');
        $this->assertTrue($this->sku->fresh()->info_campaign_enabled);
    }

    public function test_sku_sheet_terms_zones_and_campaign_are_managed_from_admin(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(EditSku::class, ['record' => $this->sku->id])
            ->fillForm(['sheet.name' => 'Nume TEST', 'sheet.comes_with' => "Element A\nElement B", 'stock_qty' => 3, 'deposit_type' => 'fixed', 'deposit_fixed' => '5000', 'reservation_hours' => 48, 'payment_currency' => 'RON'])
            ->call('save')->assertHasNoFormErrors();
        $sku = $this->sku->fresh();
        $this->assertSame('Nume TEST', $sku->c('name', 'ro'));
        $this->assertSame(['Element A', 'Element B'], $sku->c('comes_with', 'ro'));
        $this->assertSame(500000, $sku->deposit_fixed_minor);
        $this->assertSame(3, $sku->stock_qty);
        $this->assertSame('draft', $sku->status);
        $this->assertArrayNotHasKey('intro', $sku->content['ro']); // ce nu e completat rămâne gol

        Livewire::test(ManageTerms::class)->callAction('create', data: ['code' => 'shop_terms', 'locale' => 'ro', 'title' => 'Termeni TEST', 'body' => 'Text TEST.'])->assertHasNoActionErrors();
        $terms = TermsVersion::first();
        $this->assertSame('draft', $terms->status);
        $this->assertSame(1, $terms->version);
        $this->assertNull(TermsVersion::current('shop_terms', 'ro'));
        Livewire::test(ManageTerms::class)->callTableAction('approve', $terms);
        $this->assertSame($terms->id, TermsVersion::current('shop_terms', 'ro')->id);

        Livewire::test(ManageDeliveryZones::class)->callAction('create', data: ['name' => 'Zonă TEST', 'country' => 'RO', 'currency' => 'RON', 'transport' => '1500', 'crane' => '', 'assembly' => '0', 'vat_mode' => 'included', 'is_served' => true, 'crane_required' => true, 'assembly_required' => true])->assertHasNoActionErrors();
        $zone = DeliveryZone::first();
        $this->assertSame(150000, $zone->transport_minor);
        $this->assertNull($zone->crane_minor);   // gol = necesită cotare
        $this->assertSame(0, $zone->assembly_minor); // 0 = confirmat zero
        $this->assertFalse($zone->is_active);
        Livewire::test(ManageDeliveryZones::class)->callTableAction('approve', $zone);
        $this->assertTrue($zone->fresh()->is_active);

        $campaign = Campaign::first();
        Livewire::test(ManageCampaigns::class)->callTableAction('edit', $campaign, data: ['is_enabled' => true, 'starts_at' => '2027-03-01 00:00:00', 'ends_at' => '2027-03-31 23:59:00', 'device' => 'all'])->assertHasNoTableActionErrors();
        $campaign->refresh();
        $this->assertTrue($campaign->is_enabled);
        $this->assertSame('2027-02-28 22:00', $campaign->starts_at->utc()->format('Y-m-d H:i')); // introdus în ora României, stocat în UTC
    }
}
