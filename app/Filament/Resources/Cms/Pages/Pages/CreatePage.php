<?php

namespace App\Filament\Resources\Cms\Pages\Pages;

use App\Filament\Resources\Cms\Pages\PageResource;
use App\Filament\Support\ManagesCmsRecord;
use App\Models\Page;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreatePage extends CreateRecord
{
    use ManagesCmsRecord;

    protected static string $resource = PageResource::class;

    protected static ?string $title = 'Adaugă pagină';

    protected static bool $canCreateAnother = false;

    protected function cmsExtraSave(array $data): array
    {
        if (blank($data['code'] ?? null)) {
            $base = Str::limit(Str::slug((string) ($data['title']['ro'] ?? 'pagina')) ?: 'pagina', 70, '');
            $code = $base;
            $i = 2;
            while (Page::withTrashed()->where('code', $code)->exists()) {
                $code = $base.'-'.$i++;
            }
            $data['code'] = $code;
        }
        $data['status'] = 'draft';
        $data['published_locales'] = [];

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return PageResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
