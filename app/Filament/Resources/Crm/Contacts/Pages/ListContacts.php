<?php

namespace App\Filament\Resources\Crm\Contacts\Pages;

use App\Filament\Resources\Crm\Contacts\ContactResource;
use Filament\Resources\Pages\ListRecords;

class ListContacts extends ListRecords
{
    protected static string $resource = ContactResource::class;
}
