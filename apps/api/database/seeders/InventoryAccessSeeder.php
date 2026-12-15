<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class InventoryAccessSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'platform.inventory.view' => 'View inventory catalogue',
            'platform.inventory.manage' => 'Manage inventory catalogue',
            'organisation.quote-requests.view' => 'View quote requests',
            'organisation.quote-requests.manage' => 'Manage quote request inventories',
        ];
        $ids = [];
        foreach ($permissions as $key => $description) {
            $ids[$key] = Permission::query()->firstOrCreate(['key' => $key], ['description' => $description])->getKey();
        }

        $platform = AccessRole::query()->whereIn('key', ['platform.super_administrator', 'platform.operations_administrator'])->get();
        foreach ($platform as $role) {
            $role->permissions()->syncWithoutDetaching([$ids['platform.inventory.view'], $ids['platform.inventory.manage']]);
        }

        $providerRoles = AccessRole::query()->whereIn('key', ['organisation.owner', 'organisation.administrator', 'organisation.dispatcher'])->get();
        foreach ($providerRoles as $role) {
            $role->permissions()->syncWithoutDetaching([$ids['organisation.quote-requests.view'], $ids['organisation.quote-requests.manage']]);
        }
    }
}
