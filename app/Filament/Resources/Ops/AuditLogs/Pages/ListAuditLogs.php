<?php

namespace App\Filament\Resources\Ops\AuditLogs\Pages;

use App\Filament\Resources\Ops\AuditLogs\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;
}
