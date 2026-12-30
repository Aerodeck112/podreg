<?php

namespace App\Filament\Pages\Ops;

use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\PackageVerifier\PackageVerifier;
use App\Domain\Ops\Security\OpsAccess;
use App\Domain\Ops\Security\Reauth;
use App\Domain\Ops\Updater\UpdateFailed;
use App\Domain\Ops\Updater\UpdateRun;
use App\Domain\Ops\Updater\UpdateService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Admin → Actualizări → ZIP.
 * Acces: superadmin/admin, cu 2FA activ și parolă reconfirmată. Pachetul este verificat integral (semnătură, hash-uri,
 * căi, tipuri, mărime) înainte de orice modificare; la eșec se revine automat. Nimic din pachet nu este executat ca script.
 */
class Updates extends Page
{
    protected string $view = 'filament.ops.updates';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Actualizări';

    protected static ?string $title = 'Actualizări';

    protected static ?string $slug = 'actualizari';

    public static function canAccess(): bool
    {
        return OpsAccess::can('update');
    }

    public static function inboxDir(): string
    {
        return config('ops.update.workdir').'/inbox';
    }

    /** @return array<string, string> pachete urcate prin File Manager în storage/app/updates/inbox/ */
    public static function inboxFiles(): array
    {
        $out = [];
        foreach (glob(static::inboxDir().'/*.zip') ?: [] as $file) {
            $out[basename($file)] = basename($file).' ('.number_format(filesize($file) / 1048576, 1, ',', '.').' MB)';
        }

        return $out;
    }

    protected function getHeaderActions(): array
    {
        return [
            Reauth::protect(
                Action::make('apply')
                    ->label('Încarcă pachet ZIP')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->modalHeading('Actualizare din pachet ZIP semnat')
                    ->modalDescription('Pachetul este verificat complet înainte de orice modificare. În timpul actualizării site-ul intră în mentenanță câteva minute; se face automat backup, iar la eșec se revine la versiunea curentă.')
                    ->modalSubmitActionLabel('Verifică și aplică')
                    ->disabled(fn (): bool => ! OpsAccess::hasTwoFactor())
                    ->action(fn (array $data) => $this->runUpdate($data)),
                schema: [
                    FileUpload::make('package')
                        ->label('Pachet de actualizare (.zip)')
                        ->disk('local')->directory('ops-update-uploads')->visibility('private')
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/octet-stream'])
                        ->maxSize(12 * 1024)
                        ->storeFileNamesIn('package_name')
                        ->requiredWithout('inbox')
                        ->helperText('Până la 12 MB. Pachetele mai mari (cu dependențe) se urcă prin cPanel → File Manager în storage/app/updates/inbox/ și se aleg mai jos.'),
                    Select::make('inbox')
                        ->label('…sau un pachet urcat prin File Manager')
                        ->options(fn () => static::inboxFiles())
                        ->native(false)
                        ->visible(fn () => static::inboxFiles() !== []),
                    Toggle::make('verify_only')->label('Doar verifică pachetul (nu aplica nimic)'),
                ],
                context: 'update.apply',
            ),
        ];
    }

    /** @param array<string, mixed> $data */
    public function runUpdate(array $data): void
    {
        abort_unless(OpsAccess::can('update'), 403);
        abort_unless(OpsAccess::hasTwoFactor(), 403, 'Actualizările cer autentificare în doi pași activă.');
        abort_unless(Reauth::isFresh(), 403);

        $uploaded = null;
        if (! empty($data['inbox']) && isset(static::inboxFiles()[$data['inbox']])) {
            $path = static::inboxDir().'/'.basename((string) $data['inbox']);
            $name = basename($path);
        } else {
            $uploaded = is_array($data['package'] ?? null) ? (string) reset($data['package']) : (string) ($data['package'] ?? '');
            $path = Storage::disk('local')->path($uploaded);
            $name = (string) ($data['package_name'] ?? basename($path));
        }

        @set_time_limit(900);
        @ignore_user_abort(true);
        try {
            if (! empty($data['verify_only'])) {
                $lock = is_file(base_path('composer.lock')) ? hash_file('sha256', base_path('composer.lock')) : null;
                $p = PackageVerifier::fromConfig()->verify($path, (string) config('podreg.version'), null, $lock);
                Notification::make()->success()->title('Pachet valid')->body("Versiunea {$p->manifest->version}, ".count($p->manifest->files).' fișiere, semnătură corectă. Nu s-a modificat nimic.')->persistent()->send();

                return;
            }
            $journal = app(UpdateService::class)->apply($path, $name, auth()->id());
            Notification::make()->success()->title('Actualizare reușită')->body("{$journal['from_version']} → {$journal['to_version']}. Reîncarcă pagina.")->persistent()->send();
        } catch (PackageRejected $e) {
            Notification::make()->danger()->title('Pachet respins — nu s-a modificat nimic')->body($e->getMessage())->persistent()->send();
        } catch (UpdateFailed $e) {
            Notification::make()->danger()->title(match ($e->status) {
                'rolled_back' => 'Actualizare eșuată — s-a revenit automat la versiunea anterioară',
                'rollback_failed' => 'Actualizare eșuată, iar revenirea automată NU a reușit',
                default => 'Actualizarea nu a pornit',
            })->body($e->getMessage())->persistent()->send();
        } finally {
            if ($uploaded) {
                Storage::disk('local')->delete($uploaded);
            }
        }
    }

    protected function getViewData(): array
    {
        $key = base64_decode(trim((string) @file_get_contents((string) config('ops.update.public_key_file'))), true);
        $runs = collect();
        try {
            if (Schema::hasTable('update_runs')) {
                app(UpdateService::class)->syncFromDisk();
                $runs = UpdateRun::with('user')->latest('id')->limit(15)->get();
            }
        } catch (\Throwable) {
        }

        return [
            'version' => (string) config('podreg.version'),
            'fingerprint' => $key ? substr(hash('sha256', $key), 0, 32) : null,
            'hasTwoFactor' => OpsAccess::hasTwoFactor(),
            'runs' => $runs,
            'lastGood' => is_file($f = config('ops.update.workdir').'/last-good/info.json') ? json_decode((string) file_get_contents($f), true) : null,
            'inbox' => static::inboxDir(),
        ];
    }
}
