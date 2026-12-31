<?php

namespace App\Filament\Resources\Shop\Campaigns\Pages;

use App\Filament\Resources\Shop\Campaigns\CampaignResource;
use Filament\Resources\Pages\ManageRecords;

class ManageCampaigns extends ManageRecords
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
