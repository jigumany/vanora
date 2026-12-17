<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class Phase06PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'organisation.intelligence.manage' => 'Start and retry inventory recognition for organisation quote requests',
            'organisation.intelligence.review' => 'Review and correct inventory recognition suggestions',
            'platform.intelligence.view' => 'View aggregate inventory recognition operations and usage',
            'platform.intelligence.aliases.manage' => 'Manage catalogue recognition aliases',
        ];
        foreach ($permissions as $key => $description) {
            Permission::query()->updateOrCreate(['key' => $key], ['description' => $description]);
        }
        $roles = [
            'organisation.owner' => ['organisation.intelligence.manage', 'organisation.intelligence.review'],
            'organisation.administrator' => ['organisation.intelligence.manage', 'organisation.intelligence.review'],
            'organisation.dispatcher' => ['organisation.intelligence.manage', 'organisation.intelligence.review'],
            'platform.super_administrator' => ['platform.intelligence.view', 'platform.intelligence.aliases.manage'],
            'platform.operations_administrator' => ['platform.intelligence.view'],
        ];
        foreach ($roles as $key => $keys) {
            $role = AccessRole::query()->where('key', $key)->first();
            if ($role !== null) {
                $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('key', $keys)->pluck('id'));
            }
        }
    }
}
