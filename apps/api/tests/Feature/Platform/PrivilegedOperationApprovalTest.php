<?php

use App\Domains\Platform\Actions\PrivilegedOperationApprovalRejected;
use App\Domains\Platform\Actions\VerifyPrivilegedOperationApprovals;
use App\Models\AccessRole;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/** @return array{User, string} */
function enrolledPlatformOperator(string $email, bool $superAdministrator = true): array
{
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->create([
        'email' => $email,
        'email_verified_at' => now(),
        'status' => 'active',
        'two_factor_secret' => $secret,
        'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => [],
    ]);

    if ($superAdministrator) {
        $role = AccessRole::query()->where('key', 'platform.super_administrator')->firstOrFail();
        $user->platformRoles()->attach($role->getKey());
    }

    return [$user, $secret];
}

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
});

it('requires two distinct active super administrators and consumes both fresh MFA codes once', function (): void {
    [$operator, $operatorSecret] = enrolledPlatformOperator('operator@example.test');
    [$approver, $approverSecret] = enrolledPlatformOperator('approver@example.test');
    $target = User::factory()->create(['email' => 'target@example.test']);
    $action = app(VerifyPrivilegedOperationApprovals::class);
    $operatorCode = app(Google2FA::class)->getCurrentOtp($operatorSecret);
    $approverCode = app(Google2FA::class)->getCurrentOtp($approverSecret);

    expect($action->handle($operator->email, $operatorCode, $approver->email, $approverCode, $target->email))
        ->toBe(['operator' => 'operator@example.test', 'approver' => 'approver@example.test'])
        ->and($operator->fresh()->two_factor_last_timestamp)->not->toBeNull()
        ->and($approver->fresh()->two_factor_last_timestamp)->not->toBeNull();

    expect(fn () => $action->handle($operator->email, $operatorCode, $approver->email, $approverCode, $target->email))
        ->toThrow(PrivilegedOperationApprovalRejected::class);
});

it('rejects unprivileged approvers and rolls back the other operator code consumption', function (): void {
    [$operator, $operatorSecret] = enrolledPlatformOperator('operator@example.test');
    [$approver, $approverSecret] = enrolledPlatformOperator('approver@example.test', false);
    $target = User::factory()->create(['email' => 'target@example.test']);

    expect(fn () => app(VerifyPrivilegedOperationApprovals::class)->handle(
        $operator->email,
        app(Google2FA::class)->getCurrentOtp($operatorSecret),
        $approver->email,
        app(Google2FA::class)->getCurrentOtp($approverSecret),
        $target->email,
    ))->toThrow(PrivilegedOperationApprovalRejected::class);

    expect($operator->fresh()->two_factor_last_timestamp)->toBeNull()
        ->and(DB::table('user_platform_roles')->where('user_id', $approver->getKey())->exists())->toBeFalse();
});

it('does not permit the target account to approve its own privileged change', function (): void {
    [$operator, $operatorSecret] = enrolledPlatformOperator('operator@example.test');
    [$target, $targetSecret] = enrolledPlatformOperator('target@example.test');

    expect(fn () => app(VerifyPrivilegedOperationApprovals::class)->handle(
        $target->email,
        app(Google2FA::class)->getCurrentOtp($targetSecret),
        $operator->email,
        app(Google2FA::class)->getCurrentOtp($operatorSecret),
        $target->email,
    ))->toThrow(PrivilegedOperationApprovalRejected::class);

    expect($target->fresh()->two_factor_last_timestamp)->toBeNull()
        ->and($operator->fresh()->two_factor_last_timestamp)->toBeNull();
});
