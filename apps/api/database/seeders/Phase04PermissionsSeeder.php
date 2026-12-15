<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class Phase04PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'platform.inventory.view' => 'View the global inventory catalogue',
            'platform.inventory.manage' => 'Manage the global inventory catalogue',
            'organisation.pricing.view' => 'View organisation rate cards and pricing',
            'organisation.pricing.manage' => 'Manage draft organisation rate cards',
            'organisation.pricing.publish' => 'Publish and retire organisation rate versions',
            'organisation.quotations.view' => 'View organisation quotations',
            'organisation.quotations.create' => 'Create organisation quotations',
            'organisation.quotations.calculate' => 'Calculate organisation quotations',
            'organisation.quotations.issue' => 'Issue organisation quotations',
            'organisation.quotations.revise' => 'Revise issued quotations',
            'organisation.quotations.override' => 'Apply reasoned manual pricing adjustments',
            'organisation.quotations.withdraw' => 'Withdraw issued quotations',
        ];

        foreach ($permissions as $key => $description) {
            Permission::query()->updateOrCreate(['key' => $key], ['description' => $description]);
        }

        $roles = AccessRole::query()->whereIn('key', [
            'organisation.owner', 'organisation.administrator', 'organisation.dispatcher', 'organisation.finance',
            'platform.super_administrator', 'platform.operations_administrator',
        ])->get()->keyBy('key');
        $rolePermissions = [
            'organisation.owner' => ['organisation.pricing.view', 'organisation.pricing.manage', 'organisation.pricing.publish', 'organisation.quotations.view', 'organisation.quotations.create', 'organisation.quotations.calculate', 'organisation.quotations.issue', 'organisation.quotations.revise', 'organisation.quotations.override', 'organisation.quotations.withdraw'],
            'organisation.administrator' => ['organisation.pricing.view', 'organisation.pricing.manage', 'organisation.pricing.publish', 'organisation.quotations.view', 'organisation.quotations.create', 'organisation.quotations.calculate', 'organisation.quotations.issue', 'organisation.quotations.revise', 'organisation.quotations.override', 'organisation.quotations.withdraw'],
            'organisation.dispatcher' => ['organisation.quotations.view', 'organisation.quotations.create', 'organisation.quotations.calculate'],
            'organisation.finance' => ['organisation.pricing.view', 'organisation.quotations.view'],
            'platform.super_administrator' => ['platform.inventory.view', 'platform.inventory.manage'],
            'platform.operations_administrator' => ['platform.inventory.view', 'platform.inventory.manage'],
        ];
        foreach ($rolePermissions as $roleKey => $keys) {
            $role = $roles->get($roleKey);
            if ($role) {
                $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('key', $keys)->pluck('id'));
            }
        }
    }
}
