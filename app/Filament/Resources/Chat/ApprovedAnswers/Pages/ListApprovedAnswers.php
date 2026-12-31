<?php

namespace App\Filament\Resources\Chat\ApprovedAnswers\Pages;

use App\Filament\Resources\Chat\ApprovedAnswers\ApprovedAnswerResource;
use Filament\Resources\Pages\ListRecords;

class ListApprovedAnswers extends ListRecords
{
    protected static string $resource = ApprovedAnswerResource::class;

    protected function getHeaderActions(): array
    {
        return ApprovedAnswerResource::headerActions();
    }
}
