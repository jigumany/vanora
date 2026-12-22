<?php

namespace App\Console\Commands;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Platform\Actions\PrivilegedOperationApprovalRejected;
use App\Domains\Platform\Actions\VerifyPrivilegedOperationApprovals;
use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class GrantPlatformAdministrator extends Command
{
    protected $signature = 'platform:grant-super-admin {email} {--operator=} {--approver=} {--ticket=}';

    protected $description = 'Grant the platform super administrator role to an existing verified, MFA-enrolled user after an approved production identity check';

    public function handle(VerifyPrivilegedOperationApprovals $approvals): int
    {
        if (! app()->environment('production') || ! $this->input->isInteractive()) {
            $this->error('This audited provisioning command is available only in an interactive production console.');

            return self::FAILURE;
        }
        $operator = mb_strtolower(trim((string) $this->option('operator')));
        $approver = mb_strtolower(trim((string) $this->option('approver')));
        $ticket = trim((string) $this->option('ticket'));
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (filter_var($operator, FILTER_VALIDATE_EMAIL) === false || filter_var($approver, FILTER_VALIDATE_EMAIL) === false
            || hash_equals($operator, $approver) || in_array($email, [$operator, $approver], true)
            || preg_match('/^[A-Z0-9][A-Z0-9._-]{2,63}$/i', $ticket) !== 1) {
            $this->error('Provide distinct --operator and --approver emails, a different target account, and a --ticket approval reference.');

            return self::FAILURE;
        }

        if (! $this->confirm("Grant platform super administrator to {$email} under approval {$ticket}?", false)) {
            return self::FAILURE;
        }

        $operatorCode = (string) $this->secret("Current authenticator code for operator {$operator}");
        $approverCode = (string) $this->secret("Current authenticator code for approver {$approver}");
        try {
            $changed = DB::transaction(function () use ($operator, $approver, $ticket, $operatorCode, $approverCode, $approvals, $email): bool {
                $locked = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                if ($locked === null || ! $locked->hasVerifiedEmail() || $locked->two_factor_confirmed_at === null
                    || $locked->two_factor_secret === null || $locked->getRawOriginal('status') !== 'active') {
                    throw new PrivilegedOperationApprovalRejected('The target must already be active, email-verified and enrolled through the real MFA confirmation flow. No user or password was created.');
                }
                $role = AccessRole::query()->where('scope', 'platform')->where('key', 'platform.super_administrator')->firstOrFail();
                $exists = DB::table('user_platform_roles')->where('user_id', $locked->getKey())->where('role_id', $role->getKey())->exists();
                if ($exists) {
                    return false;
                }
                $approvedBy = $approvals->handle($operator, $operatorCode, $approver, $approverCode, $email);
                DB::table('user_platform_roles')->insert([
                    'user_id' => $locked->getKey(), 'role_id' => $role->getKey(), 'assigned_by' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                app(RecordAuditEvent::class)->handle(null, null, 'platform.super_admin.production_provisioned', User::class, $locked->public_id,
                    null, ['role' => $role->key, 'operator_identity' => $approvedBy['operator'], 'approver_identity' => $approvedBy['approver'], 'approval_ticket' => $ticket], null, 'Approved production administrator provisioning');

                return true;
            }, 3);
        } catch (PrivilegedOperationApprovalRejected $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info($changed ? 'Production administrator role provisioning completed. Credentials were not created or changed.' : 'The target already has the platform super administrator role. No change was made.');

        return self::SUCCESS;
    }
}
