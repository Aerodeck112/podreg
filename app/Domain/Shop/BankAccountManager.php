<?php

namespace App\Domain\Shop;

use App\Domain\Outbox\Outbox;
use App\Models\Shop\BankAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Schimbarea contului bancar: reautentificare (parola curentă), versiune nouă, AuditLog și alertă către
 * administratori și financiar. Comenzile existente păstrează snapshot-ul lor — nimic nu se modifică retroactiv.
 */
class BankAccountManager
{
    public function __construct(private Outbox $outbox) {}

    /** @param array{beneficiary:string,bank_name:string,iban:string,swift?:?string,currency:string} $data  @throws ShopException */
    public function change(User $user, string $password, array $data): BankAccount
    {
        $this->authorize($user, $password);
        $iban = BankAccount::normalizeIban($data['iban']);
        if (! BankAccount::ibanIsValid($iban)) {
            throw new ShopException('iban_invalid', __('IBAN-ul nu este valid (cifra de control nu corespunde).'));
        }
        $currency = strtoupper($data['currency']);

        return DB::transaction(function () use ($user, $data, $iban, $currency) {
            $current = BankAccount::where('currency', $currency)->where('is_active', true)->lockForUpdate()->orderByDesc('version')->first();
            $version = (int) BankAccount::where('currency', $currency)->max('version') + 1;
            BankAccount::where('currency', $currency)->where('is_active', true)->update(['is_active' => false, 'retired_at' => now()]);
            $new = BankAccount::create([
                'version' => $version, 'replaces_id' => $current?->id, 'beneficiary' => trim($data['beneficiary']), 'bank_name' => trim($data['bank_name']),
                'iban' => $iban, 'swift' => ($data['swift'] ?? null) ?: null, 'currency' => $currency, 'is_active' => true,
                'created_by' => $user->id, 'approved_by' => $user->id, 'approved_at' => now(),
            ]);
            Audit::log('shop.bank_account.changed', $new, $current?->snapshot(), $new->snapshot(), $user->id);
            $this->alert($new, $user, 'changed');

            return $new;
        });
    }

    /** @throws ShopException */
    public function deactivate(BankAccount $account, User $user, string $password): void
    {
        $this->authorize($user, $password);
        DB::transaction(function () use ($account, $user) {
            $account->forceFill(['is_active' => false, 'retired_at' => now()])->save();
            Audit::log('shop.bank_account.deactivated', $account, $account->snapshot(), null, $user->id);
            $this->alert($account, $user, 'deactivated');
        });
    }

    private function authorize(User $user, string $password): void
    {
        if (! $user->allows('finance.bank_accounts')) {
            throw new ShopException('forbidden', __('Nu ai dreptul să modifici conturile bancare.'));
        }
        if (! Hash::check($password, $user->password)) {
            Audit::log('shop.bank_account.reauth_failed', null, null, null, $user->id);
            throw new ShopException('reauth_failed', __('Parola nu este corectă. Schimbarea contului bancar cere reautentificare.'));
        }
    }

    private function alert(BankAccount $account, User $by, string $what): void
    {
        foreach (OrderPlacer::financeRecipients() as $to) {
            $this->outbox->queue('order.bank_account_changed', $to, [
                'bank_account_id' => $account->id, 'what' => $what, 'by' => $by->name, 'reference' => $account->currency.' v'.$account->version,
                'iban_masked' => substr($account->iban, 0, 4).' … '.substr($account->iban, -4),
            ], $account, 'ro', "bank:{$account->id}:{$what}:{$to}");
        }
    }
}
