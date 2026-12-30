<?php

namespace App\Filament\Resources\Cms\Banners\Pages;

use App\Filament\Resources\Cms\Banners\BannerResource;
use Filament\Resources\Pages\ManageRecords;

class ManageBanners extends ManageRecords
{
    protected static string $resource = BannerResource::class;

    protected function getHeaderActions(): array
    {
        return BannerResource::headerActions();
    }
}
