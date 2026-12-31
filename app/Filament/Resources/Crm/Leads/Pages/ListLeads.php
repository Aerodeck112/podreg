<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Pages\Crm\Kanban;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Lead;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kanban')->label('Vedere Kanban')->icon('heroicon-o-view-columns')->color('gray')->url(fn () => Kanban::getUrl()),
            Action::make('export')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => Gate::allows('export.leads'))
                ->url(fn () => route('crm.files.export.leads', array_filter([
                    'status' => is_string($s = $this->tableFilters['status']['values'][0] ?? null) && count($this->tableFilters['status']['values'] ?? []) === 1 ? $s : null,
                    'source' => $this->tableFilters['source']['value'] ?? null,
                    'assigned_to' => $this->tableFilters['assigned_to']['value'] ?? null,
                    'locale' => $this->tableFilters['locale']['value'] ?? null,
                    'country' => $this->tableFilters['country']['value'] ?? null,
                    'catalog_item_id' => $this->tableFilters['catalog_item_id']['value'] ?? null,
                    'quarantine' => $this->activeTab === 'spam' ? 1 : null,
                ])), shouldOpenInNewTab: true),
            CreateAction::make()->label('Cerere nouă'),
        ];
    }

    public function getTabs(): array
    {
        $clean = fn (Builder $query) => $query->whereNull('quarantine');

        return [
            'active' => Tab::make('Active')->modifyQueryUsing(fn (Builder $query) => $clean($query)->whereNotIn('status', ['won', 'lost'])),
            'new' => Tab::make('Noi')->modifyQueryUsing(fn (Builder $query) => $clean($query)->where('status', 'new'))
                ->badge(fn () => Lead::whereNull('quarantine')->where('status', 'new')->count() ?: null),
            'unassigned' => Tab::make('Fără responsabil')->modifyQueryUsing(fn (Builder $query) => $clean($query)->whereNull('assigned_to')->whereNotIn('status', ['won', 'lost']))
                ->badge(fn () => Lead::whereNull('quarantine')->whereNull('assigned_to')->whereNotIn('status', ['won', 'lost'])->count() ?: null)->badgeColor('danger'),
            'closed' => Tab::make('Închise')->modifyQueryUsing(fn (Builder $query) => $clean($query)->whereIn('status', ['won', 'lost'])),
            'all' => Tab::make('Toate')->modifyQueryUsing($clean),
            'spam' => Tab::make('Carantină spam')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('quarantine'))
                ->badge(fn () => Lead::whereNotNull('quarantine')->count() ?: null)->badgeColor('warning'),
        ];
    }
}
