<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class Phase05PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'organisation.bookings.view' => 'View provider bookings',
            'organisation.bookings.manage' => 'Manage provider bookings and scheduling',
            'organisation.dispatch.view' => 'View dispatch allocations',
            'organisation.dispatch.manage' => 'Allocate and reassign transport resources',
            'organisation.fulfilment.manage' => 'Manage transport fulfilment exceptions',
            'organisation.payments.view' => 'View booking payment records',
            'organisation.payments.manage' => 'Record booking payments and corrections',
        ];
        foreach ($permissions as $key => $description) {
            Permission::query()->updateOrCreate(['key' => $key], ['description' => $description]);
        }
        $grants = [
            'organisation.owner' => array_keys($permissions),
            'organisation.administrator' => array_keys($permissions),
            'organisation.dispatcher' => ['organisation.bookings.view', 'organisation.bookings.manage', 'organisation.dispatch.view', 'organisation.dispatch.manage', 'organisation.fulfilment.manage'],
            'organisation.finance' => ['organisation.bookings.view', 'organisation.payments.view', 'organisation.payments.manage'],
        ];
        foreach ($grants as $role => $keys) {
            $entry = AccessRole::query()->where('key', $role)->first();
            if ($entry !== null) {
                $entry->permissions()->syncWithoutDetaching(Permission::query()->whereIn('key', $keys)->pluck('id'));
            }
        }
    }
}
