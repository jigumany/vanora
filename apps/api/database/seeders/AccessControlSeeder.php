<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $org = [
            'organisation.profile.view' => 'View organisation profile',
            'organisation.profile.update' => 'Update organisation profile',
            'organisation.members.view' => 'View organisation members',
            'organisation.members.invite' => 'Invite organisation members',
            'organisation.members.update' => 'Update organisation member roles and status',
            'organisation.members.revoke' => 'Revoke organisation memberships',
            'organisation.ownership.transfer' => 'Transfer organisation ownership',
            'organisation.settings.view' => 'View organisation settings',
            'organisation.settings.update' => 'Update organisation settings',
            'organisation.audit.view' => 'View organisation audit events',
            'organisation.verification.submit' => 'Submit organisation for review',
        ];
        $platform = [
            'platform.organisations.view' => 'View organisations in platform administration',
            'platform.organisations.review' => 'Review organisation applications',
            'platform.organisations.approve' => 'Approve organisation applications',
            'platform.organisations.suspend' => 'Suspend and reactivate organisations',
            'platform.audit.view' => 'View platform audit events',
        ];
        foreach ($org + $platform as $key => $description) {
            Permission::query()->updateOrCreate(['key' => $key], ['description' => $description]);
        }

        $organisationRoles = [
            'owner' => array_keys($org),
            'administrator' => array_diff(array_keys($org), ['organisation.ownership.transfer']),
            'dispatcher' => ['organisation.profile.view', 'organisation.members.view', 'organisation.settings.view'],
            'driver' => ['organisation.profile.view'],
            'finance' => ['organisation.profile.view', 'organisation.settings.view'],
            'viewer' => ['organisation.profile.view', 'organisation.members.view', 'organisation.settings.view'],
        ];
        foreach ($organisationRoles as $name => $permissions) {
            $role = AccessRole::query()->updateOrCreate(['key' => "organisation.$name"], ['scope' => 'organisation', 'label' => ucfirst($name)]);
            $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id'));
        }
        $platformRoles = [
            'super_administrator' => array_keys($platform),
            'operations_administrator' => ['platform.organisations.view', 'platform.organisations.review', 'platform.organisations.suspend'],
            'compliance_officer' => ['platform.organisations.view', 'platform.organisations.review', 'platform.organisations.approve', 'platform.audit.view'],
            'customer_support' => ['platform.organisations.view'],
            'finance_administrator' => ['platform.organisations.view', 'platform.audit.view'],
        ];
        foreach ($platformRoles as $name => $permissions) {
            $role = AccessRole::query()->updateOrCreate(['key' => "platform.$name"], ['scope' => 'platform', 'label' => str($name)->replace('_', ' ')->title()->toString()]);
            $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id'));
        }
    }
}
