<?php

use App\Domains\AccessControl\TenantContext;
use App\Domains\Depots\Actions\SaveDepot;
use App\Domains\Organisations\Actions\AcceptOrganisationInvitation;
use App\Domains\Organisations\Actions\ManageMembership;
use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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
    }

    fwrite(STDOUT, "success\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDOUT, class_basename($exception)."\n");
    exit(2);
}
