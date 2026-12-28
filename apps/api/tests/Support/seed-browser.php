<?php

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'vanora_e2e' || $app->environment('production')) {
    throw new RuntimeException('Browser fixtures require the isolated vanora_e2e database.');
}

// A pre-enrolled test identity exercises the existing platform gate. This is
// fixture setup, not an MFA enrollment implementation or production bypass.
$user = User::query()->firstOrNew(['email' => 'platform-browser@example.test']);
$user->forceFill([
    'name' => 'Platform Browser', 'first_name' => 'Platform', 'last_name' => 'Browser',
    'password' => 'Vanora browser fixture 2026!',
    'email_verified_at' => now(), 'two_factor_confirmed_at' => now(),
    'two_factor_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'two_factor_recovery_codes' => [],
    'two_factor_last_timestamp' => null, 'two_factor_version' => 1,
])->save();
$role = AccessRole::query()->where('key', 'platform.super_administrator')->firstOrFail();
$user->platformRoles()->syncWithoutDetaching([$role->getKey() => ['assigned_by' => $user->getKey()]]);

// Stable local Man with a Van preview tenant used only by isolated browser journeys.
$previewId = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
DB::table('organisations')->updateOrInsert(['public_id' => $previewId], [
    'name' => 'Man with a Van', 'slug' => 'man-with-a-van-preston', 'type' => 'transport_company',
    'contact_email' => 'mtibayi@gmail.com', 'contact_phone' => '07383 719954', 'country_code' => 'GB',
    'timezone' => 'Europe/London', 'currency' => 'GBP', 'status' => 'active', 'verification_status' => 'approved',
    'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
]);
$previewOrganisationId = (int) DB::table('organisations')->where('public_id', $previewId)->value('id');
DB::table('organisation_website_settings')->updateOrInsert(['organisation_id' => $previewOrganisationId], [
    'brand_name' => 'Man with a Van', 'service_area_label' => 'Preston & Lancashire', 'tagline' => 'Local moves. Made easy.',
    'headline' => null, 'supporting_text' => 'One sofa or a whole flat? From Preston to wherever you\'re going, we make moving your stuff simple.',
    'brand_palette' => 'mva_blue_lime', 'contact_email' => 'mtibayi@gmail.com', 'contact_phone' => '07383 719954',
    'whatsapp_phone' => '07383 719954', 'opening_hours' => json_encode(['24 hours a day, seven days a week, subject to booking availability'], JSON_THROW_ON_ERROR),
    'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
]);
$previewService = DB::table('transport_services')->where('code', 'man-with-a-van')->first();
if ($previewService !== null) {
    $serviceKeys = ['organisation_id' => $previewOrganisationId, 'transport_service_id' => $previewService->id];
    $serviceAttributes = ['is_enabled' => true, 'website_visible' => true, 'website_title' => 'Careful home moves',
        'website_display_order' => 1, 'public_description' => 'A thoughtful local and long-distance moving service.', 'updated_at' => now()];
    $existingService = DB::table('organisation_services')->where($serviceKeys)->first(['id']);
    if ($existingService) {
        DB::table('organisation_services')->where('id', $existingService->id)->update($serviceAttributes);
    } else {
        DB::table('organisation_services')->insert($serviceKeys + $serviceAttributes + [
            'public_id' => (string) Str::ulid(), 'created_at' => now(),
        ]);
    }
}
DB::table('service_areas')->updateOrInsert(['public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAW'], [
    'organisation_id' => $previewOrganisationId, 'name' => 'Preston', 'coverage_type' => 'postcode', 'purpose' => 'both',
    'radius_metres' => null, 'postcode_pattern' => 'PR1', 'polygon' => null, 'is_active' => true,
    'created_at' => now(), 'updated_at' => now(),
]);

// A second, deliberately distinct local preview tenant proves exact hostname
// resolution and response isolation without adding any production domain.
$secondPreviewId = '01ARZ3NDEKTSV4RRFFQ69G5FAX';
DB::table('organisations')->updateOrInsert(['public_id' => $secondPreviewId], [
    'name' => 'North Test Removals', 'slug' => 'north-test-removals', 'type' => 'transport_company',
    'contact_email' => 'north@example.test', 'contact_phone' => null, 'country_code' => 'GB',
    'timezone' => 'Europe/London', 'currency' => 'GBP', 'status' => 'active', 'verification_status' => 'approved',
    'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
]);
$secondPreviewOrganisationId = (int) DB::table('organisations')->where('public_id', $secondPreviewId)->value('id');
DB::table('organisation_website_settings')->updateOrInsert(['organisation_id' => $secondPreviewOrganisationId], [
    'brand_name' => 'North Test Removals', 'service_area_label' => 'Greater Manchester', 'tagline' => 'A different local team.',
    'headline' => 'Moves made easy in the North.', 'supporting_text' => 'A tenant-isolation preview fixture.',
    'brand_palette' => 'forest_sun', 'contact_email' => 'north@example.test', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
]);
if ($previewService !== null) {
    $secondServiceKeys = ['organisation_id' => $secondPreviewOrganisationId, 'transport_service_id' => $previewService->id];
    DB::table('organisation_services')->updateOrInsert($secondServiceKeys, [
        'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAZ',
        'is_enabled' => true, 'website_visible' => true, 'website_title' => 'Northside student moves',
        'website_display_order' => 1, 'public_description' => 'A separate tenant service fixture.', 'updated_at' => now(),
    ]);
}
DB::table('service_areas')->updateOrInsert(['public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAY'], [
    'organisation_id' => $secondPreviewOrganisationId, 'name' => 'Wigan', 'coverage_type' => 'postcode', 'purpose' => 'both',
    'radius_metres' => null, 'postcode_pattern' => 'WN1', 'polygon' => null, 'is_active' => true,
    'created_at' => now(), 'updated_at' => now(),
]);
