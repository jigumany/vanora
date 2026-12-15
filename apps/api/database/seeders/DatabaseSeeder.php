<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->call(AccessControlSeeder::class);
        $this->call(OperationalCatalogueSeeder::class);
        $this->call(ComplianceDocumentTypeSeeder::class);
        if (config('vanora.seed_operational_demo')) {
            $this->call(PrestonOperationsSeeder::class);
        }
    }
}
