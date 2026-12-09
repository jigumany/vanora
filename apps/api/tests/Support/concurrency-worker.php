<?php

use App\Domains\Organisations\Actions\AcceptOrganisationInvitation;
use App\Domains\Organisations\Actions\ManageMembership;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    if ($argv[1] === 'membership') {
        $organisation = Organisation::query()->findOrFail((int) $argv[2]);
        $actor = User::query()->findOrFail((int) $argv[3]);
        $target = OrganisationMembership::query()->findOrFail((int) $argv[4]);
        $app->make(ManageMembership::class)->handle($organisation, $actor, $target, 'suspend', null, null);
    } elseif ($argv[1] === 'accept') {
        $user = User::query()->findOrFail((int) $argv[2]);
        $app->make(AcceptOrganisationInvitation::class)->handle($user, $argv[3], (string) getenv('VANORA_TEST_INVITATION_TOKEN'), null);
    } elseif ($argv[1] === 'relay') {
        $app->make(Kernel::class)->call('vanora:outbox-relay', ['--limit' => 1]);
    }

    fwrite(STDOUT, "success\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDOUT, class_basename($exception)."\n");
    exit(2);
}
