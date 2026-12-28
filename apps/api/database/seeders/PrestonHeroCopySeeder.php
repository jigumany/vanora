<?php

namespace Database\Seeders;

use App\Models\Organisation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Updates only the approved hero sentence on the local Preston website. */
class PrestonHeroCopySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Preston hero copy can only be applied in local or testing environments.');
        }

        $organisation = Organisation::query()->where('slug', 'vanora-preston-demo')->first();
        if (! $organisation) {
            throw new RuntimeException('The local Preston preview tenant was not found.');
        }

        $approvedCopy = 'One sofa or a whole flat? From Preston to wherever you\'re going, we make moving your stuff simple.';
        $previousCopy = 'One sofa or a whole flat? From Preston to wherever you’re going, we make moving your belongings simple. Tell us what needs moving and we’ll review the route, access and available vehicle.';
        $settings = DB::table('organisation_website_settings')->where('organisation_id', $organisation->getKey())->first();

        if (! $settings || ! in_array($settings->supporting_text, [$previousCopy, $approvedCopy], true)) {
            throw new RuntimeException('Refusing to replace website copy that differs from the known local Preston hero sentence.');
        }

        DB::table('organisation_website_settings')->where('organisation_id', $organisation->getKey())->update([
            'supporting_text' => $approvedCopy,
            'updated_at' => now(),
        ]);
    }
}
