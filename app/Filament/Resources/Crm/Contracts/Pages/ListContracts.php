<?php

namespace App\Filament\Resources\Crm\Contracts\Pages;

use App\Domain\Offers\Contracts\ContractService;
use App\Domain\Offers\MoneyInput;
use App\Domain\Offers\OfferEditor;
use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Models\Lead;
use App\Models\Offer;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ListContracts extends ListRecords
{
    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('received')->label('Înregistrează contract primit (PDF)')->icon('heroicon-o-inbox-arrow-down')
                ->visible(fn () => Gate::allows('offers.edit'))
                ->modalDescription('Pentru contracte semnate în afara aplicației. PDF-ul se arhivează privat; sumele le introduci manual, din document.')
                ->schema([
                    Select::make('lead_id')->label('Cerere')->required()->searchable()->live()
                        ->getSearchResultsUsing(fn (string $search) => Lead::whereNull('quarantine')->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%"))->limit(20)->get()->mapWithKeys(fn ($l) => [$l->id => "{$l->reference} — {$l->name}"])->all())
                        ->getOptionLabelUsing(fn ($value) => ($l = Lead::find($value)) ? "{$l->reference} — {$l->name}" : null),
                    Select::make('offer_id')->label('Ofertă (opțional)')
                        ->options(fn (Get $get) => $get('lead_id') ? Offer::where('lead_id', $get('lead_id'))->orderByDesc('id')->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->number} v{$o->version_no}"])->all() : []),
                    TextInput::make('number')->label('Numărul contractului')->maxLength(40)->unique('contracts', 'number')->helperText('Lasă gol pentru numerotare automată.'),
                    Select::make('currency')->label('Monedă')->options(OfferEditor::CURRENCIES)->default('EUR')->required(),
                    TextInput::make('total')->label('Total contract')->regex(MoneyInput::PATTERN)->helperText(MoneyInput::HELP),
                    TextInput::make('advance')->label('Avans')->regex(MoneyInput::PATTERN),
                    FileUpload::make('file')->label('PDF semnat')->required()->storeFiles(false)->acceptedFileTypes(['application/pdf'])->maxSize(20480),
                ])
                ->action(function (array $data) {
                    $file = is_array($data['file']) ? reset($data['file']) : $data['file'];
                    try {
                        $c = app(ContractService::class)->registerReceived(Lead::findOrFail($data['lead_id']), $file, ! empty($data['offer_id']) ? Offer::find($data['offer_id']) : null, array_filter([
                            'number' => $data['number'] ?: null, 'currency' => $data['currency'],
                            'total_minor' => MoneyInput::toMinor($data['total'] ?? null, 'total'), 'advance_minor' => MoneyInput::toMinor($data['advance'] ?? null, 'advance'),
                        ], fn ($v) => $v !== null));
                        Notification::make()->title("Contractul {$c->number} a fost înregistrat")->success()->send();
                    } catch (ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->implode(' '))->danger()->send();
                    }
                }),
        ];
    }
}
