<?php

namespace App\Filament\Pages\Ops;

use App\Domain\Ops\Backup\BackupService;
use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\OpsAccess;
use App\Domain\Ops\Security\Reauth;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;

/** Backup: listă, creare manuală, test de restaurare; descărcare doar pentru superadmin (cu parolă reconfirmată). */
class Backups extends Page
{
    protected string $view = 'filament.ops.backups';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Backup';

    protected static ?string $title = 'Backup și restaurare';

    protected static ?string $slug = 'backup';

    public static function canAccess(): bool
    {
        return OpsAccess::can('backup');
    }

    protected function getHeaderActions(): array
    {
        return [
            Reauth::protect(
                Action::make('create')
                    ->label('Creează backup acum')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->requiresConfirmation()
                    ->modalDescription('Se salvează baza de date și fișierele din storage. Poate dura câteva minute.')
                    ->action(function (): void {
                        abort_unless(OpsAccess::can('backup'), 403);
                        @set_time_limit(600);
                        $code = Artisan::call('ops:backup', ['--reason' => 'manual']);
                        $code === 0
                            ? Notification::make()->success()->title('Backup creat și verificat')->send()
                            : Notification::make()->danger()->title('Backup eșuat')->body(trim(Artisan::output()))->persistent()->send();
                    }),
                context: 'backup.create',
            ),
            Action::make('verify')
                ->label('Test de restaurare')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Cel mai nou backup este restaurat într-o bază temporară (baza reală nu este atinsă) și comparat.')
                ->action(function (BackupService $backups): void {
                    abort_unless(OpsAccess::can('backup'), 403);
                    $latest = $backups->list()[0] ?? null;
                    if (! $latest) {
                        Notification::make()->warning()->title('Nu există niciun backup')->send();

                        return;
                    }
                    try {
                        @set_time_limit(600);
                        $r = $backups->verifyByRestore($latest['path'].'/db.jsonl.gz');
                        Audit::log('backup.verified', null, null, ['id' => $latest['id']] + $r);
                        if (isset($r['note'])) {
                            // pe MySQL fără drept de a crea o bază temporară: doar integritatea a fost verificată
                            Notification::make()->warning()->title('Integritate verificată; restaurarea de probă NU a fost făcută')->body("{$r['tables']} tabele, {$r['rows']} rânduri. {$r['note']}")->persistent()->send();
                        } else {
                            Notification::make()->success()->title('Test de restaurare reușit')->body("{$r['mode']}: {$r['tables']} tabele, {$r['rows']} rânduri.")->persistent()->send();
                        }
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Testul de restaurare a eșuat')->body($e->getMessage())->persistent()->send();
                    }
                }),
            Reauth::protect(
                Action::make('unlockDownload')
                    ->label('Deblochează descărcarea')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->color('gray')
                    ->visible(fn (): bool => OpsAccess::can('backup_download') && ! Reauth::isFresh())
                    ->action(fn () => Notification::make()->success()->title('Parolă confirmată')->body('Linkurile de descărcare sunt active '.config('ops.security.reauth_minutes').' minute.')->send()),
                context: 'backup.download',
            ),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'backups' => app(BackupService::class)->list(),
            'canDownload' => OpsAccess::can('backup_download') && OpsAccess::hasTwoFactor(),
            'downloadUnlocked' => Reauth::isFresh(),
            'keep' => (int) config('ops.backup.keep'),
            'scheduleAt' => (string) config('ops.backup.schedule_at'),
            'lastOk' => setting('ops.backup.last_ok'),
            'lastError' => setting('ops.backup.last_error'),
        ];
    }
}
