<?php

namespace App\Filament\Resources\Shop\FxRules\Pages;

use App\Filament\Resources\Shop\FxRules\FxRuleResource;
use Filament\Resources\Pages\ManageRecords;

class ManageFxRules extends ManageRecords
{
    protected static string $resource = FxRuleResource::class;

    protected function getHeaderActions(): array
    {
        return FxRuleResource::headerActions();
    }
}
