<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class Phase08CrmPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'organisation.customers.view' => 'View tenant customer history',
            'organisation.invoices.view' => 'View tenant invoices and balances',
            'organisation.invoices.manage' => 'Issue invoices from accepted bookings',
            'organisation.communications.view' => 'View tenant customer conversations',
            'organisation.communications.manage' => 'Create drafts, internal notes and email delivery requests',
        ];

        foreach ($permissions as $key => $description) {
            Permission::query()->updateOrCreate(['key' => $key], ['description' => $description]);
        }

        $grants = [
            'organisation.owner' => array_keys($permissions),
            'organisation.administrator' => array_keys($permissions),
            'organisation.finance' => ['organisation.customers.view', 'organisation.invoices.view', 'organisation.invoices.manage', 'organisation.communications.view'],
            'organisation.dispatcher' => ['organisation.customers.view', 'organisation.communications.view', 'organisation.communications.manage'],
        ];

        foreach ($grants as $roleKey => $keys) {
            $role = AccessRole::query()->where('key', $roleKey)->first();
            if ($role !== null) {
                $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('key', $keys)->pluck('id'));
            }
        }
    }
}
