<?php

namespace App\Filament\Pages\Ops;

use App\Domain\Ops\Health\HealthChecker;
use App\Domain\Ops\Security\OpsAccess;
use App\Domain\Ops\Support\PhpCli;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Stare sistem: versiune, PHP, extensii, spațiu, cron (heartbeat), coadă/outbox, permisiuni. */
class SystemStatus extends Page
{
    protected string $view = 'filament.ops.system-status';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Stare sistem';

    protected static ?string $title = 'Stare sistem';

    protected static ?string $slug = 'stare-sistem';

    public static function canAccess(): bool
    {
        return OpsAccess::can('system');
    }

    protected function getViewData(): array
    {
        $checks = app(HealthChecker::class)->run();
        $v = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
        $php = PhpCli::detect() ?? "/opt/cpanel/ea-php{$v}/root/usr/bin/php";

        return [
            'checks' => $checks,
            'ok' => HealthChecker::passes($checks),
            'warnings' => count(array_filter($checks, fn ($c) => ! $c['ok'] && ! $c['critical'])),
            'version' => (string) config('podreg.version'),
            'cronLine' => "* * * * * {$php} ".base_path('artisan').' schedule:run >> /dev/null 2>&1',
            'webCron' => (bool) config('ops.cron.web_cron_enabled'),
            'environment' => app()->environment(),
            'extensions' => HealthChecker::requiredExtensions(),
        ];
    }
}
