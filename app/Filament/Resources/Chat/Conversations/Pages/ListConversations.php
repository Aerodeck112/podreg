<?php

namespace App\Filament\Resources\Chat\Conversations\Pages;

use App\Domain\Chat\ChatSettings;
use App\Filament\Resources\Chat\Conversations\ConversationResource;
use Filament\Resources\Pages\ListRecords;

class ListConversations extends ListRecords
{
    protected static string $resource = ConversationResource::class;

    public function getSubheading(): ?string
    {
        return 'Conversațiile sunt anonime și se șterg automat după '.(int) ChatSettings::get('retention_days', 90).' zile. Datele de contact apar mascate.';
    }
}
