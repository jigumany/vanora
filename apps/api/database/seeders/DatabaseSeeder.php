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
        if (filled(config('vanora.super_admin.email'))) {
            $this->call(SuperAdminSeeder::class);
        }
        $this->call(OperationalCatalogueSeeder::class);
        $this->call(InventoryCatalogueSeeder::class);
        $this->call(InventoryAccessSeeder::class);
        $this->call(Phase04PermissionsSeeder::class);
        $this->call(PricingPermissionSeeder::class);
        $this->call(Phase05PermissionsSeeder::class);
        $this->call(Phase06PermissionsSeeder::class);
        $this->call(Phase08CrmPermissionsSeeder::class);
        $this->call(ComplianceDocumentTypeSeeder::class);
        if (config('vanora.seed_operational_demo')) {
            $this->call(LocalDemoAccessSeeder::class);
            $this->call(PrestonOperationsSeeder::class);
            $this->call(PrestonQuotationSeeder::class);
        }
    }
}
