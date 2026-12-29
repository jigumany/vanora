<?php

namespace App\Console\Commands;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

final class BootstrapPlatformAdministrator extends Command
{
    protected $signature = 'platform:bootstrap-admin {email} {--ticket=}';

    protected $description = 'Provision the first production administrator with existing verified identity and fresh MFA';

    public function handle(Google2FA $totp, RecordAuditEvent $audit): int
    {
        if (! app()->environment('production') || ! $this->input->isInteractive()) {
            $this->error('Use an interactive production console.');

            return self::FAILURE;
        }
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $ticket = trim((string) $this->option('ticket'));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || preg_match('/^[A-Z0-9][A-Z0-9._-]{2,63}$/i', $ticket) !== 1) {
            $this->error('Supply a valid existing account email and approval ticket.');

            return self::FAILURE;
        }
        if (! $this->confirm("Provision the first platform administrator {$email} under {$ticket}?", false)) {
            return self::FAILURE;
        }
        $code = (string) $this->secret('Current authenticator code');
        try {
            DB::transaction(function () use ($email, $ticket, $code, $totp, $audit): void {
                // Serialise against concurrent first-admin attempts and ordinary role grants.
                DB::statement('LOCK TABLE user_platform_roles IN EXCLUSIVE MODE');
                if (DB::table('user_platform_roles')->exists()) {
                    throw new RuntimeException('Platform administrators already exist. Use the normal two-person provisioning command.');
                }
                $user = User::query()->where('email', $email)->lockForUpdate()->first();
                if ($user === null || $user->getRawOriginal('status') !== 'active' || ! $user->hasVerifiedEmail()
                    || $user->two_factor_confirmed_at === null || $user->two_factor_secret === null) {
                    throw new RuntimeException('The account must be active, email-verified and enrolled through the real MFA confirmation flow.');
                }
                $counter = preg_match('/^\d{6}$/', $code) === 1
                    ? $totp->verifyKeyNewer($user->two_factor_secret, $code, (int) ($user->two_factor_last_timestamp ?? 0)) : false;
                if ($counter === false) {
                    throw new RuntimeException('Authenticator code is invalid, expired or already used.');
                }
                $role = AccessRole::query()->where('scope', 'platform')->where('key', 'platform.super_administrator')->firstOrFail();
                $user->forceFill(['two_factor_last_timestamp' => $counter])->save();
                DB::table('user_platform_roles')->insert(['user_id' => $user->getKey(), 'role_id' => $role->getKey(),
                    'assigned_by' => null, 'created_at' => now(), 'updated_at' => now()]);
                $audit->handle(null, $user->getKey(), 'platform.super_admin.initial_bootstrap', User::class, $user->public_id,
                    null, ['role' => $role->key, 'approval_ticket' => $ticket], null, 'Owner-authorised initial production bootstrap');
            });
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->info('Initial administrator provisioned. Platform requests still require session MFA.');

        return self::SUCCESS;
    }
}
