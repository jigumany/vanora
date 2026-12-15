<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class PricingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permission = Permission::query()->updateOrCreate(['key' => 'organisation.pricing.manage'], ['description' => 'Manage organisation pricing and rate cards']);
        AccessRole::query()->whereIn('key', ['organisation.owner', 'organisation.administrator'])->each(fn (AccessRole $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
    }
}
