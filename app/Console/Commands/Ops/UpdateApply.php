<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\PackageVerifier\PackageVerifier;
use App\Domain\Ops\Updater\UpdateFailed;
use App\Domain\Ops\Updater\UpdateService;
use Illuminate\Console\Command;

class UpdateApply extends Command
{
    protected $signature = 'ops:update-apply {zip : pachetul de actualizare (ZIP semnat)}
        {--verify-only : doar verifică pachetul, fără a aplica nimic}
        {--simulate-failure= : switch|migrate|health — defect injectat pentru testul de rollback (ignorat în producție)}';

    protected $description = 'Aplică un pachet de actualizare semnat (aceeași procedură ca Admin → Actualizări), cu rollback automat';

    public function handle(UpdateService $service): int
    {
        $zip = (string) $this->argument('zip');
        if (! is_file($zip)) {
            $this->error('Fișier inexistent.');

            return self::FAILURE;
        }
        try {
            if ($this->option('verify-only')) {
                $lock = is_file(base_path('composer.lock')) ? hash_file('sha256', base_path('composer.lock')) : null;
                $p = PackageVerifier::fromConfig()->verify($zip, (string) config('podreg.version'), null, $lock);
                $this->info("Pachet VALID: {$p->manifest->type} {$p->manifest->version}, ".count($p->manifest->files).' fișiere, semnătură corectă.');

                return self::SUCCESS;
            }
            $journal = $service->apply($zip, basename($zip), null, $this->option('simulate-failure') ?: null, function (string $step, bool $ok, string $msg): void {
                $this->line(sprintf('  [%s] %-16s %s', $ok ? 'ok' : '!!', $step, $msg));
            });
            $this->info("Actualizare reușită: {$journal['from_version']} → {$journal['to_version']}.");

            return self::SUCCESS;
        } catch (PackageRejected $e) {
            $this->error("PACHET RESPINS [{$e->reason}]: {$e->getMessage()}");

            return 2;
        } catch (UpdateFailed $e) {
            $this->error("ACTUALIZARE EȘUATĂ [{$e->status}]: {$e->getMessage()}");

            return $e->status === 'rolled_back' ? 3 : ($e->status === 'rollback_failed' ? 4 : 1);
        }
    }
}
