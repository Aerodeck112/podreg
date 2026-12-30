<?php

namespace App\Filament\Support;

use App\Domain\Cms\Publisher;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** "Publică" / "Retrage" header actions shared by models, pages and categories. */
final class PublishActions
{
    /**
     * @param  Closure(): Model  $record
     * @param  (Closure(list<string>): list<string>)|null  $warnings  non-blocking checklist items still open
     */
    public static function publish(Closure $record, ?Closure $warnings = null): Action
    {
        return Action::make('publish')
            ->label(fn () => $record()->status === 'published' ? 'Limbi publicate' : 'Publică')
            ->icon('heroicon-o-globe-alt')
            ->color('success')
            ->visible(fn () => Cms::canPublish() && ! (method_exists($record(), 'trashed') && $record()->trashed()))
            ->modalHeading('Publică pe site')
            ->modalDescription('Alege limbile în care apare. O limbă cu traducere incompletă nu poate fi publicată.')
            ->modalSubmitActionLabel('Publică')
            ->fillForm(fn () => ['locales' => $record()->status === 'published' && $record()->published_locales ? $record()->published_locales : [Cms::defaultLocale()]])
            ->schema(fn () => [
                CheckboxList::make('locales')->label('Limbi')->required()
                    ->options(Cms::locales())
                    ->descriptions(function () use ($record) {
                        $publisher = app(Publisher::class);
                        $out = [];
                        foreach (array_keys(Cms::locales()) as $locale) {
                            $missing = $publisher->missing($record(), $locale);
                            $out[$locale] = $missing ? 'Incomplet — lipsește: '.implode(', ', $missing) : 'Complet';
                        }

                        return $out;
                    }),
            ])
            ->action(function (array $data, Action $action) use ($record, $warnings) {
                try {
                    app(Publisher::class)->publish($record(), $data['locales'] ?? [], Cms::user());
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Nu s-a publicat')->body(implode(' ', $e->validator->errors()->all()))->persistent()->send();
                    $action->halt();
                }
                $open = $warnings ? $warnings($data['locales']) : [];
                $n = Notification::make()->success()->title('Publicat în '.implode(', ', array_map('strtoupper', $record()->published_locales)));
                if ($open) {
                    $n->warning()->body('De completat în continuare: '.implode('; ', $open).'.')->persistent();
                }
                $n->send();
            });
    }

    /** @param  Closure(): Model  $record */
    public static function unpublish(Closure $record): Action
    {
        return Action::make('unpublish')
            ->label('Retrage de pe site')
            ->icon('heroicon-o-eye-slash')
            ->color('gray')
            ->visible(fn () => Cms::canPublish() && $record()->status === 'published')
            ->requiresConfirmation()
            ->modalHeading('Retragi de pe site?')
            ->modalDescription('Pagina devine ciornă și nu mai este vizibilă public. Conținutul rămâne neschimbat.')
            ->action(function () use ($record) {
                app(Publisher::class)->unpublish($record(), Cms::user());
                Notification::make()->success()->title('Retras de pe site')->send();
            });
    }
}
