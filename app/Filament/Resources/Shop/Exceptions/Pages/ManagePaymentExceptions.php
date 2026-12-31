<?php

namespace App\Filament\Resources\Shop\Exceptions\Pages;

use App\Filament\Resources\Shop\Exceptions\PaymentExceptionResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentExceptions extends ManageRecords
{
    protected static string $resource = PaymentExceptionResource::class;
}
