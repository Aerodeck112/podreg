<?php

namespace App\Filament\Resources\Shop\Logistics\Pages;

use App\Filament\Resources\Shop\Logistics\LogisticsRequestResource;
use Filament\Resources\Pages\ManageRecords;

class ManageLogisticsRequests extends ManageRecords
{
    protected static string $resource = LogisticsRequestResource::class;
}
