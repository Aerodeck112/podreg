<?php

namespace App\Console\Commands;

use App\Models\CatalogItem;
use App\Support\Settings;
use Database\Seeders\CompanySeeder;
use Database\Seeders\LegalPagesSeeder;
use Database\Seeders\PublicFaqSeeder;
use Database\Seeders\Tiny22LaunchSeeder;
use Illuminate\Console\Command;

/**
 * Conținutul site-ului la prima instalare (fără SSH, apelat din install.php): modelele și paginile preluate de pe site,
 * termenii și politicile, Tiny House 22 m², indexul asistentului. Rulează o singură dată; reluabil dacă se întrerupe.
 * Nu atinge o bază care are deja modele: acolo conținutul se administrează din panou.
 */
class InstallContent extends Command
{
    private const MARKER = 'install.content_loaded_at';

    protected $signature = 'podreg:install-content';

    protected $description = 'Încarcă o singură dată conținutul site-ului într-o instalare nouă.';

    public function handle(): int
    {
        if (Settings::get(self::MARKER)) {
            $this->info('Conținutul a fost deja încărcat; nu se modifică nimic.');

            return self::SUCCESS;
        }
        $steps = [];
        if (! CatalogItem::query()->exists()) {
            $steps[] = ['podreg:import:load-snapshot', []];
        }
        foreach ([CompanySeeder::class, LegalPagesSeeder::class, PublicFaqSeeder::class, Tiny22LaunchSeeder::class] as $seeder) {
            $steps[] = ['db:seed', ['--class' => $seeder, '--force' => true]];
        }
        $steps[] = ['chat:reindex', []];

        foreach ($steps as [$command, $arguments]) {
            if ($this->call($command, $arguments) !== self::SUCCESS) {
                return self::FAILURE;
            }
        }
        Settings::set(self::MARKER, now()->toIso8601String(), 'install');

        return self::SUCCESS;
    }
}
