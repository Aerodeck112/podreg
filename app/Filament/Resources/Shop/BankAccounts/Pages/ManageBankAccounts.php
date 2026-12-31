<?php

namespace App\Filament\Resources\Shop\BankAccounts\Pages;

use App\Filament\Resources\Shop\BankAccounts\BankAccountResource;
use Filament\Resources\Pages\ManageRecords;

class ManageBankAccounts extends ManageRecords
{
    protected static string $resource = BankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [BankAccountResource::changeAction()];
    }
}
