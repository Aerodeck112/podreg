<?php

namespace App\Filament\Resources\Chat\Unanswered\Pages;

use App\Filament\Resources\Chat\Unanswered\UnansweredResource;
use Filament\Resources\Pages\ListRecords;

class ListUnanswered extends ListRecords
{
    protected static string $resource = UnansweredResource::class;
}
