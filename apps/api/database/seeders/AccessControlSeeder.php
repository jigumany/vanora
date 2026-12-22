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
            'organisation.services.view' => 'View organisation transport services',
            'organisation.services.manage' => 'Configure organisation transport services',
            'organisation.depots.view' => 'View organisation depots',
            'organisation.depots.manage' => 'Manage organisation depots',
            'organisation.service-areas.view' => 'View geographical service areas',
            'organisation.service-areas.manage' => 'Manage geographical service areas',
            'organisation.vehicles.view' => 'View organisation vehicles',
            'organisation.vehicles.manage' => 'Manage organisation vehicles',
            'organisation.workforce.view' => 'View workforce profiles',
            'organisation.workforce.manage' => 'Manage workforce profiles and driver authorisations',
            'organisation.availability.view' => 'View operating schedules and exceptions',
            'organisation.availability.manage' => 'Manage operating schedules and exceptions',
            'organisation.compliance.view' => 'View compliance document metadata',
            'organisation.compliance.upload' => 'Upload compliance documents',
            'organisation.compliance.review' => 'Review compliance documents',
            'organisation.compliance.download' => 'Download private compliance documents',
            'organisation.compliance.requirements.manage' => 'Configure required compliance documents',
            'organisation.eligibility.view' => 'Check operational eligibility',
            'organisation.quote-requests.view' => 'View quote requests received by the organisation',
            'organisation.quote-requests.manage' => 'Manage quote request inventories',
            'organisation.profile.view' => 'View organisation profile',
            'organisation.profile.update' => 'Update organisation profile',
            'organisation.members.view' => 'View organisation members',
            'organisation.members.invite' => 'Invite organisation members',
            'organisation.members.update' => 'Update organisation member roles and status',
            'organisation.members.revoke' => 'Revoke organisation memberships',
            'organisation.ownership.transfer' => 'Transfer organisation ownership',
            'organisation.settings.view' => 'View organisation settings',
            'organisation.settings.update' => 'Update organisation settings',
            'organisation.website.view' => 'View organisation public website settings and domains',
            'organisation.website.update' => 'Manage organisation public website settings and verified domains',
            'organisation.audit.view' => 'View organisation audit events',
            'organisation.verification.submit' => 'Submit organisation for review',
        ];
        $platform = [
            'platform.services.manage' => 'Manage transport service catalogue',
            'platform.vehicle-types.manage' => 'Manage vehicle type catalogue',
            'platform.equipment-types.manage' => 'Manage equipment catalogue',
            'platform.compliance.review' => 'Review compliance documents across organisations',
            'platform.compliance.manage' => 'Manage compliance document categories',
            'platform.organisations.view' => 'View organisations in platform administration',
            'platform.organisations.review' => 'Review organisation applications',
            'platform.organisations.approve' => 'Approve organisation applications',
            'platform.organisations.suspend' => 'Suspend and reactivate organisations',
            'platform.audit.view' => 'View platform audit events',
            'platform.users.view' => 'View limited platform user account details',
            'platform.users.manage' => 'Suspend or reactivate platform user accounts',
            'platform.bookings.view' => 'View booking operations across platform tenants',
            'platform.websites.view' => 'View tenant website publication status',
            'platform.operations.view' => 'View platform service and queue health summaries',
        ];
        foreach ($org + $platform as $key => $description) {
            Permission::query()->updateOrCreate(['key' => $key], ['description' => $description]);
        }

        $organisationRoles = [
            'owner' => array_keys($org),
            'administrator' => array_diff(array_keys($org), ['organisation.ownership.transfer']),
            'dispatcher' => ['organisation.profile.view', 'organisation.members.view', 'organisation.settings.view', 'organisation.services.view', 'organisation.depots.view', 'organisation.service-areas.view', 'organisation.vehicles.view', 'organisation.quote-requests.view', 'organisation.quote-requests.manage', 'organisation.workforce.view', 'organisation.availability.view', 'organisation.compliance.view', 'organisation.eligibility.view'],
            'driver' => ['organisation.profile.view'],
            'finance' => ['organisation.profile.view', 'organisation.settings.view'],
            'viewer' => ['organisation.profile.view', 'organisation.members.view', 'organisation.settings.view', 'organisation.services.view', 'organisation.depots.view', 'organisation.service-areas.view', 'organisation.vehicles.view', 'organisation.quote-requests.view', 'organisation.workforce.view', 'organisation.availability.view', 'organisation.compliance.view'],
        ];
        foreach ($organisationRoles as $name => $permissions) {
            $role = AccessRole::query()->updateOrCreate(['key' => "organisation.$name"], ['scope' => 'organisation', 'label' => ucfirst($name)]);
            $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id'));
        }
        $platformRoles = [
            'super_administrator' => array_keys($platform),
            'operations_administrator' => ['platform.organisations.view', 'platform.organisations.review', 'platform.organisations.suspend', 'platform.services.manage', 'platform.vehicle-types.manage', 'platform.equipment-types.manage'],
            'compliance_officer' => ['platform.organisations.view', 'platform.organisations.review', 'platform.organisations.approve', 'platform.audit.view', 'platform.compliance.review', 'platform.compliance.manage'],
            'customer_support' => ['platform.organisations.view'],
            'finance_administrator' => ['platform.organisations.view', 'platform.audit.view'],
        ];
        foreach ($platformRoles as $name => $permissions) {
            $role = AccessRole::query()->updateOrCreate(['key' => "platform.$name"], ['scope' => 'platform', 'label' => str($name)->replace('_', ' ')->title()->toString()]);
            $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id'));
        }
    }
}
