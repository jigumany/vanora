<?php

namespace App\Console\Commands;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Domains\Platform\Actions\PrivilegedOperationApprovalRejected;
use App\Domains\Platform\Actions\VerifyPrivilegedOperationApprovals;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ResetPlatformMfa extends Command
{
    protected $signature = 'platform:mfa-reset {email} {--operator=} {--approver=} {--ticket=}';

    protected $description = 'Reset an existing user MFA factor through an audited, two-person production recovery procedure';

    public function handle(RevokeUserSessions $sessions, VerifyPrivilegedOperationApprovals $approvals): int
    {
        if (! app()->environment('production') || ! $this->input->isInteractive()) {
            $this->error('This recovery command is available only in an interactive production console.');

            return self::FAILURE;
        }
        $operator = mb_strtolower(trim((string) $this->option('operator')));
        $approver = mb_strtolower(trim((string) $this->option('approver')));
        $ticket = trim((string) $this->option('ticket'));
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (filter_var($operator, FILTER_VALIDATE_EMAIL) === false || filter_var($approver, FILTER_VALIDATE_EMAIL) === false
            || hash_equals($operator, $approver) || preg_match('/^[A-Z0-9][A-Z0-9._-]{2,63}$/i', $ticket) !== 1) {
            $this->error('Provide distinct --operator and --approver email identities and an approved --ticket reference.');

            return self::FAILURE;
        }
        if (in_array($email, [$operator, $approver], true)) {
            $this->error('The account being recovered cannot approve its own MFA reset.');

            return self::FAILURE;
        }
        if (! $this->confirm("Reset MFA for {$email}? This signs out every session. Confirm only after identity checks and independent approval {$ticket}.", false)) {

            return self::FAILURE;
        }

        $operatorCode = (string) $this->secret("Current authenticator code for operator {$operator}");
        $approverCode = (string) $this->secret("Current authenticator code for approver {$approver}");

        try {
            DB::transaction(function () use ($operator, $approver, $ticket, $sessions, $approvals, $operatorCode, $approverCode, $email): void {
                $locked = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                if ($locked === null || ! $locked->hasVerifiedEmail() || $locked->two_factor_confirmed_at === null || $locked->two_factor_secret === null) {
                    throw new PrivilegedOperationApprovalRejected('The target must be an existing, verified account with an enrolled authenticator.');
                }
                $approvedBy = $approvals->handle($operator, $operatorCode, $approver, $approverCode, $email);
                $before = ['mfa_enabled' => true];
                $locked->forceFill([
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                    'two_factor_last_timestamp' => null,
                    'two_factor_version' => (int) $locked->two_factor_version + 1,
                ])->save();
                $sessions->handle($locked);
                app(RecordAuditEvent::class)->handle(null, null, 'account.mfa.operator_reset', User::class, $locked->public_id,
                    $before, ['mfa_enabled' => false], null, 'Two-person verified account recovery', ['operator_identity' => $approvedBy['operator'], 'approver_identity' => $approvedBy['approver'], 'approval_ticket' => $ticket]);
            }, 3);
        } catch (PrivilegedOperationApprovalRejected $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info('MFA has been reset; all sessions were revoked. The verified user must sign in and complete a fresh authenticator enrollment before privileged access resumes.');

        return self::SUCCESS;
    }
}
