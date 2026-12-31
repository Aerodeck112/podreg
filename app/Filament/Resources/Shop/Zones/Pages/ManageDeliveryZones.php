<?php

namespace App\Filament\Resources\Shop\Zones\Pages;

use App\Filament\Resources\Shop\Zones\DeliveryZoneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDeliveryZones extends ManageRecords
{
    protected static string $resource = DeliveryZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Zonă nouă')->mutateDataUsing(fn (array $data) => DeliveryZoneResource::toRecord($data))];
    }
}
