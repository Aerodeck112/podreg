<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\BankAccountManager;
use App\Domain\Shop\ShopException;
use App\Models\AuditLog;
use App\Models\OutboxMessage;
use App\Models\Shop\BankAccount;

/** Contul bancar: modificare doar de către financiar, cu reautentificare, audit și alertă; comenzile existente păstrează snapshotul. */
class BankAccountTest extends ShopTestCase
{
    private const NEW_IBAN = 'RO13BBBB1B31007593840001'; // IBAN artificial, calculat doar pentru test

    private function data(array $over = []): array
    {
        return $over + ['beneficiary' => 'ALT BENEFICIAR TEST SRL', 'bank_name' => 'ALTĂ BANCĂ TEST', 'iban' => self::NEW_IBAN, 'currency' => 'RON'];
    }

    public function test_changing_the_bank_account_does_not_modify_existing_orders(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 2]);
        $old = $this->placeOrder();
        $oldIban = $old->bank_snapshot['iban'];
        $oldAccountId = $old->bank_account_id;

        $new = app(BankAccountManager::class)->change($this->finance, 'parola-financiar', $this->data());
        $this->assertSame(2, $new->version);
        $this->assertTrue($new->is_active);
        $this->assertFalse(BankAccount::find($oldAccountId)->is_active); // versiunea veche e păstrată, doar retrasă
        $this->assertNotNull(BankAccount::find($oldAccountId)->retired_at);

        // comanda existentă: aceleași instrucțiuni, în DB, în pagină și în PDF
        $old->refresh();
        $this->assertSame($oldIban, $old->bank_snapshot['iban']);
        $this->assertSame('TEST BENEFICIAR SRL', $old->bank_snapshot['beneficiary']);
        $this->assertSame($oldAccountId, $old->bank_account_id);
        $this->get($old->accessPath())->assertOk()->assertSee('TEST BENEFICIAR SRL')->assertSee('RO49 AAAA 1B31 0075 9384 0000')
            ->assertDontSee('ALT BENEFICIAR TEST SRL')->assertDontSee('RO13 BBBB');

        // comanda nouă primește contul nou
        $fresh = $this->placeOrder(['email' => 'nou@example.test']);
        $this->assertSame(self::NEW_IBAN, $fresh->bank_snapshot['iban']);
        $this->assertSame(2, $fresh->bank_snapshot['version']);
        $this->get($fresh->accessPath())->assertOk()->assertSee('ALT BENEFICIAR TEST SRL')->assertDontSee('RO49 AAAA');

        // audit (înainte/după) + alertă către responsabili
        $audit = AuditLog::where('action', 'shop.bank_account.changed')->first();
        $this->assertSame($this->finance->id, $audit->user_id);
        $this->assertSame($oldIban, $audit->before['iban']);
        $this->assertSame(self::NEW_IBAN, $audit->after['iban']);
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'order.bank_account_changed')->count());
    }

    public function test_change_requires_finance_role_reauthentication_and_a_valid_iban(): void
    {
        $this->makeSellable();
        $m = app(BankAccountManager::class);
        $cases = [
            'forbidden' => [$this->sales, 'parola-financiar', $this->data()],
            'reauth_failed' => [$this->finance, 'parola-gresita', $this->data()],
            'iban_invalid' => [$this->finance, 'parola-financiar', $this->data(['iban' => 'RO00BBBB1B31007593840001'])],
        ];
        foreach ($cases as $reason => [$user, $password, $data]) {
            try {
                $m->change($user, $password, $data);
                $this->fail('Modificarea trebuia refuzată: '.$reason);
            } catch (ShopException $e) {
                $this->assertSame($reason, $e->reason);
            }
        }
        $this->assertSame(1, BankAccount::count());
        $this->assertSame(0, AuditLog::where('action', 'shop.bank_account.changed')->count());
    }

    public function test_deactivating_the_only_account_switches_the_page_to_informative_mode(): void
    {
        $this->makeSellable();
        $this->get('/tiny-house-22/')->assertSee('Comandă acum');
        app(BankAccountManager::class)->deactivate(BankAccount::first(), $this->finance, 'parola-financiar');
        $this->get('/tiny-house-22/')->assertOk()->assertDontSee('Comandă acum')->assertSee('Cere informații');
        $this->assertSame(1, AuditLog::where('action', 'shop.bank_account.deactivated')->count());
    }
}
