<?php

namespace App\Domains\Platform\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

final class VerifyPrivilegedOperationApprovals
{
    /**
     * Consume two distinct, fresh MFA assertions from active super administrators.
     * Call inside the protected operation's transaction so failed changes do not
     * consume valid codes without recording the corresponding operation.
     *
     * @return array{operator: string, approver: string}
     */
    public function handle(
        string $operatorEmail,
        string $operatorCode,
        string $approverEmail,
        string $approverCode,
        string $targetEmail,
    ): array {
        $operatorEmail = mb_strtolower(trim($operatorEmail));
        $approverEmail = mb_strtolower(trim($approverEmail));
        $targetEmail = mb_strtolower(trim($targetEmail));

        if ($operatorEmail === $approverEmail || in_array($targetEmail, [$operatorEmail, $approverEmail], true)) {
            throw new PrivilegedOperationApprovalRejected('Two distinct operators must approve a change for another account.');
        }

        if (preg_match('/^\d{6}$/', $operatorCode) !== 1 || preg_match('/^\d{6}$/', $approverCode) !== 1) {
            throw new PrivilegedOperationApprovalRejected('Both operators must provide a current authenticator code.');
        }

        return DB::transaction(function () use ($operatorEmail, $operatorCode, $approverEmail, $approverCode): array {
            $users = User::query()
                ->whereRaw('LOWER(email) IN (?, ?)', [$operatorEmail, $approverEmail])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (User $user): string => mb_strtolower($user->email));

            if ($users->count() !== 2) {
                throw new PrivilegedOperationApprovalRejected('Both approving operators must be active, enrolled platform super administrators.');
            }

            $totp = app(Google2FA::class);
            foreach ([$operatorEmail => $operatorCode, $approverEmail => $approverCode] as $email => $code) {
                /** @var User|null $user */
                $user = $users->get($email);
                if ($user === null || $user->getRawOriginal('status') !== 'active' || ! $user->hasVerifiedEmail()
                    || $user->two_factor_confirmed_at === null || $user->two_factor_secret === null
                    || ! $user->platformRoles()->where('key', 'platform.super_administrator')->exists()) {
                    throw new PrivilegedOperationApprovalRejected('Both approving operators must be active, enrolled platform super administrators.');
                }

                $counter = $totp->verifyKeyNewer($user->two_factor_secret, $code, (int) ($user->two_factor_last_timestamp ?? 0));
                if ($counter === false) {
                    throw new PrivilegedOperationApprovalRejected('An operator authenticator code is invalid, expired or already used.');
                }

                $user->forceFill(['two_factor_last_timestamp' => $counter])->save();
            }

            return ['operator' => $operatorEmail, 'approver' => $approverEmail];
        }, 3);
    }
}
