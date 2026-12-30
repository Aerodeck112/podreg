<?php

namespace App\Filament\Resources\Cms\Pages\Pages;

use App\Filament\Resources\Cms\Pages\PageResource;
use App\Filament\Support\PreviewsRecord;
use Filament\Resources\Pages\Page;

class PreviewPage extends Page
{
    use PreviewsRecord;

    protected static string $resource = PageResource::class;
}
