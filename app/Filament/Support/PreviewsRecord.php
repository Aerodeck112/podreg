<?php

namespace App\Filament\Support;

use App\Http\Controllers\Cms\PreviewController;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Illuminate\Contracts\Support\Htmlable;

/** Phone / desktop preview page (iframe to the signed draft-preview route) for any CMS resource. */
trait PreviewsRecord
{
    use InteractsWithRecord;

    public string $locale = 'ro';

    public string $device = 'desktop';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(Cms::canView(), 403);
        $this->locale = Cms::defaultLocale();
    }

    public function getView(): string
    {
        return 'filament.cms.preview-page';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Previzualizare: '.($this->getRecord()->t('title', 'ro') ?: '(fără titlu)');
    }

    /** @return array<string, string> */
    public function locales(): array
    {
        return Cms::locales();
    }

    public function setLocale(string $locale): void
    {
        if (isset(Cms::locales()[$locale])) {
            $this->locale = $locale;
        }
    }

    public function previewUrl(): string
    {
        return PreviewController::url($this->getRecord(), $this->locale);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label(Cms::canEdit() ? 'Înapoi la editare' : 'Înapoi')->icon('heroicon-o-arrow-left')->color('gray')
                ->url(fn () => static::getResource()::getUrl('edit', ['record' => $this->getRecord()])),
            Action::make('open')->label('Deschide în filă nouă')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => $this->previewUrl(), shouldOpenInNewTab: true),
        ];
    }
}
