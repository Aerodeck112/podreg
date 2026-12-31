<?php

use App\Domain\Chat\ChatServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\CmsServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\OpsServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    CmsServiceProvider::class,
    OpsServiceProvider::class,
    ChatServiceProvider::class,
];
