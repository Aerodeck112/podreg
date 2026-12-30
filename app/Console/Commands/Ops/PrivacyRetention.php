<?php

namespace App\Console\Commands\Ops;

use App\Domain\Ops\Privacy\PrivacyService;
use Illuminate\Console\Command;

class PrivacyRetention extends Command
{
    protected $signature = 'privacy:retention {--dry-run : doar numără, nu modifică nimic} {--force : rulează chiar dacă retenția nu este activată}';

    protected $description = 'Aplică politicile de retenție a datelor personale (oprit implicit până la validarea juridică)';

    public function handle(PrivacyService $privacy): int
    {
        $enabled = (bool) config('ops.privacy.retention_enabled') && (bool) setting('privacy.retention.enabled', false);
        $dry = (bool) $this->option('dry-run') || (! $enabled && ! $this->option('force'));
        if ($dry && ! $this->option('dry-run')) {
            $this->warn('Retenția nu este activată (OPS_RETENTION_ENABLED + setarea privacy.retention.enabled). Rulez doar simularea.');
        }
        $this->line('Politică: '.json_encode($privacy->policy()));
        $result = $privacy->applyRetention($dry);
        $this->table(['Operație', $dry ? 'Ar fi afectate' : 'Afectate'], array_map(fn ($k, $v) => [$k, $v], array_keys($result), $result));

        return self::SUCCESS;
    }
}
