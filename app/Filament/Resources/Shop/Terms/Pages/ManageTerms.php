<?php

namespace App\Filament\Resources\Shop\Terms\Pages;

use App\Filament\Resources\Shop\Terms\TermsVersionResource;
use App\Models\Shop\TermsVersion;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTerms extends ManageRecords
{
    protected static string $resource = TermsVersionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Versiune nouă (ciornă)')
                ->mutateDataUsing(function (array $data): array {
                    $data['version'] = (int) TermsVersion::where('code', $data['code'])->where('locale', $data['locale'])->max('version') + 1;
                    $data['status'] = 'draft';

                    return $data;
                }),
        ];
    }
}
