<?php

namespace App\Filament\Resources\Crm\Outbox\Pages;

use App\Filament\Resources\Crm\Outbox\OutboxResource;
use App\Models\OutboxMessage;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOutbox extends ListRecords
{
    protected static string $resource = OutboxResource::class;

    protected static ?string $title = 'E-mailuri netrimise';

    public function getTabs(): array
    {
        return [
            'undelivered' => Tab::make('Netrimise')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['failed', 'dead']))
                ->badge(fn () => OutboxMessage::whereIn('status', ['failed', 'dead'])->count() ?: null)->badgeColor('danger'),
            'pending' => Tab::make('În coadă')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['pending', 'sending'])),
            'sent' => Tab::make('Trimise')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'sent')),
            'cancelled' => Tab::make('Anulate')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelled')),
            'all' => Tab::make('Toate'),
        ];
    }
}
