<?php

use App\Domains\AccessControl\TenantContext;
use App\Domains\Depots\Actions\SaveDepot;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\Depot;
use App\Models\OrganisationMembership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('serializes two primary-depot changes waiting concurrently on the organisation lock', function (): void {
    $this->seed(AccessControlSeeder::class);
    $suffix = Str::lower(Str::random(12));
    $actor = User::factory()->create();
    $organisation = app(RegisterOrganisation::class)->handle($actor, ['name' => 'Depot Race '.$suffix, 'slug' => 'depot-race-'.$suffix, 'type' => 'transport_company'], null);
    $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->firstOrFail();
    $context = new TenantContext($organisation, $actor, $membership);
    $data = ['name' => 'Base', 'address_line_1' => '1 Example Street', 'city' => 'Preston', 'postcode' => 'PR1 1AA'];
    $first = app(SaveDepot::class)->handle($context, $data, null, null);
    $second = app(SaveDepot::class)->handle($context, $data, null, null);

    DB::beginTransaction();
    try {
        DB::table('organisations')->where('id', $organisation->getKey())->lockForUpdate()->first();
        $processes = [
            concurrencyWorker(['depot-primary', (string) $organisation->getKey(), (string) $actor->getKey(), $first->public_id]),
            concurrencyWorker(['depot-primary', (string) $organisation->getKey(), (string) $actor->getKey(), $second->public_id]),
        ];
        $deadline = microtime(true) + 15;
        do {
            $ready = collect($processes)->every(fn ($process) => str_contains($process->output(), 'ready'));
            if (! $ready) {
                usleep(20_000);
            }
        } while (! $ready && microtime(true) < $deadline);
    } finally {
        DB::commit();
    }
    $results = waitForChildren($processes);
    expect($ready)->toBeTrue()->and(collect($results)->every(fn ($result) => $result->successful()))->toBeTrue()
        ->and(Depot::query()->where('organisation_id', $organisation->getKey())->where('is_primary', true)->count())->toBe(1);
});
