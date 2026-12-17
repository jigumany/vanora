<?php

use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Actions\CreateBookingFromAcceptedQuotation;
use App\Domains\Depots\Actions\SaveDepot;
use App\Domains\Intelligence\Actions\StartInventoryAnalysis;
use App\Domains\Organisations\Actions\AcceptOrganisationInvitation;
use App\Domains\Organisations\Actions\ManageMembership;
use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\Quotation;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'vanora_test' || $app->environment('production')) {
    throw new RuntimeException('Concurrency workers require the isolated vanora_test database.');
}

if (($argv[1] ?? '') !== 'public') {
    throw new RuntimeException('Concurrency workers require the isolated vanora_test public schema.');
}
$operation = $argv[2] ?? '';

try {
    if ($operation === 'membership') {
        $organisation = Organisation::query()->findOrFail((int) $argv[3]);
        $actor = User::query()->findOrFail((int) $argv[4]);
        $target = OrganisationMembership::query()->findOrFail((int) $argv[5]);
        $app->make(ManageMembership::class)->handle($organisation, $actor, $target, 'suspend', null, null);
    } elseif ($operation === 'accept') {
        $user = User::query()->findOrFail((int) $argv[3]);
        $app->make(AcceptOrganisationInvitation::class)->handle($user, $argv[4], (string) getenv('VANORA_TEST_INVITATION_TOKEN'), null);
    } elseif ($operation === 'depot-primary') {
        $organisation = Organisation::query()->findOrFail((int) $argv[3]);
        $actor = User::query()->findOrFail((int) $argv[4]);
        $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $actor->getKey())->firstOrFail();
        fwrite(STDOUT, "ready\n");
        $app->make(SaveDepot::class)->handle(new TenantContext($organisation, $actor, $membership), ['is_primary' => true], $argv[5], null);
    } elseif ($operation === 'relay') {
        $app->make(Kernel::class)->call('vanora:outbox-relay', ['--limit' => 200]);
    } elseif ($operation === 'quotation-accept') {
        $quotation = Quotation::query()->findOrFail((int) $argv[3]);
        $app->make(AcceptQuotationRevision::class)
            ->handle($quotation, (int) $argv[4], null, true);
    } elseif ($operation === 'booking-create') {
        $quotation = Quotation::query()->findOrFail((int) $argv[3]);
        $app->make(CreateBookingFromAcceptedQuotation::class)->handle($quotation, null, true);
    } elseif ($operation === 'inventory-analysis-start') {
        $quote = QuoteRequest::query()->findOrFail((int) $argv[3]);
        $app->make(StartInventoryAnalysis::class)->handle($quote, 'concurrency-'.$argv[4]);
    } elseif ($operation === 'reservation-create') {
        DB::table('resource_reservations')->insert([
            'public_id' => (string) Str::ulid(),
            'organisation_id' => (int) $argv[3],
            'booking_id' => (int) $argv[4],
            'resource_type' => 'vehicle',
            'resource_role' => null,
            'resource_id' => (int) $argv[5],
            'physical_user_id' => null,
            'reservation_group' => (string) Str::ulid(),
            'starts_at' => $argv[7],
            'ends_at' => $argv[8],
            'status' => 'confirmed',
            'hold_expires_at' => null,
            'created_by' => (int) $argv[6],
            'confirmed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    fwrite(STDOUT, "success\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDOUT, class_basename($exception)."\n");
    exit(2);
}
