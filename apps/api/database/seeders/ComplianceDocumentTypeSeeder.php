<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComplianceDocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'operator-insurance' => ['Operator insurance', 'organisation'],
            'vehicle-insurance' => ['Vehicle insurance', 'vehicle'],
            'vehicle-mot' => ['Vehicle MOT', 'vehicle'],
            'driving-licence' => ['Driving licence', 'workforce'],
        ] as $code => [$name, $subject]) {
            if (! DB::table('compliance_document_types')->where('code', $code)->exists()) {
                DB::table('compliance_document_types')->insert(['public_id' => (string) Str::ulid(), 'code' => $code,
                    'name' => $name, 'applies_to' => $subject, 'is_required' => true, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (['dispatcher', 'viewer'] as $roleKey) {
            $role = DB::table('access_roles')->where('key', 'organisation.'.$roleKey)->value('id');
            $permission = DB::table('permissions')->where('key', 'organisation.compliance.view')->value('id');
            if ($role && $permission) {
                DB::table('access_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }
        }
    }
}
