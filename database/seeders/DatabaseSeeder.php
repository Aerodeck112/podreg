<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Production-safe baseline only. Demo/pilot data: `php artisan db:seed --class=PilotSeeder` (local/staging). */
    public function run(): void
    {
        $this->call(BaselineSeeder::class);
        $this->call(CompanySeeder::class);
        $this->call(LegalPagesSeeder::class);
    }
}
