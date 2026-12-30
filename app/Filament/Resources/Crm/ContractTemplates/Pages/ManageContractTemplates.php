<?php

namespace App\Filament\Resources\Crm\ContractTemplates\Pages;

use App\Domain\Offers\Contracts\ContractService;
use App\Domain\Offers\Contracts\ContractVariables;
use App\Filament\Resources\Crm\ContractTemplates\ContractTemplateResource;
use App\Filament\Resources\Crm\Support\Crm;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageContractTemplates extends ManageRecords
{
    protected static string $resource = ContractTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('variables')->label('Variabile disponibile')->icon('heroicon-o-variable')->color('gray')
                ->modalHeading('Variabile pe care le poți folosi în șablon')->modalSubmitAction(false)->modalCancelActionLabel('Închide')
                ->modalContent(fn () => view('filament.crm.contract-variables', ['variables' => ContractVariables::ALLOWED])),
            Action::make('upload')->label('Încarcă șablon DOCX')->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => Gate::allows('offers.edit'))
                ->schema([
                    TextInput::make('name')->label('Nume')->required()->maxLength(190),
                    Select::make('locale')->label('Limbă')->options(Crm::LOCALES)->default('ro')->required(),
                    FileUpload::make('file')->label('Fișier DOCX')->required()->storeFiles(false)->maxSize(10240)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.wordprocessingml.document']),
                ])
                ->action(function (array $data) {
                    $file = is_array($data['file']) ? reset($data['file']) : $data['file'];
                    try {
                        $t = app(ContractService::class)->storeTemplate($file, $data['name'], $data['locale']);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Șablonul nu a fost încărcat')->body(collect($e->errors())->flatten()->implode(' '))->danger()->send();

                        return;
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Fișierul nu a putut fi citit ca DOCX')->danger()->send();

                        return;
                    }
                    $unknown = (array) $t->unknown_variables;
                    Notification::make()->title('Șablon încărcat: '.count((array) $t->variables).' variabile găsite')
                        ->body($unknown ? 'Variabile necunoscute (rămân neînlocuite): '.implode(', ', array_map(fn ($v) => '${'.$v.'}', $unknown)) : 'Toate variabilele sunt recunoscute.')
                        ->{$unknown ? 'warning' : 'success'}()->persistent((bool) $unknown)->send();
                }),
        ];
    }
}
