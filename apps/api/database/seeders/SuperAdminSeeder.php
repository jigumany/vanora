<?php

namespace Database\Seeders;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('SuperAdminSeeder is restricted to local and testing environments.');
        }

        $name = trim((string) config('vanora.super_admin.name'));
        $email = mb_strtolower(trim((string) config('vanora.super_admin.email')));
        $password = (string) config('vanora.super_admin.password');
        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || ! str_ends_with($email, '.test') || strlen($password) < 20) {
            throw new \RuntimeException('Configure VANORA_SUPER_ADMIN_NAME, a .test VANORA_SUPER_ADMIN_EMAIL, and a VANORA_SUPER_ADMIN_PASSWORD of at least 20 characters in the ignored local environment file.');
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $role = AccessRole::query()->where('key', 'platform.super_administrator')->where('scope', 'platform')->firstOrFail();
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            $created = $user === null;
            if ($created) {
                $user = User::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'name' => $name,
                    'first_name' => Str::of($name)->before(' ')->toString(),
                    'last_name' => Str::of($name)->after(' ')->toString(),
                    'email' => $email,
                    'password' => $password,
                    'status' => 'active',
                ]);
            }

            if ($user->getRawOriginal('status') !== 'active') {
                throw new \RuntimeException('The configured local super administrator is inactive; reactivate the account through the normal account controls.');
            }
            if (! $user->hasVerifiedEmail()) {
                // This explicitly configured .test identity is a local fixture;
                // real accounts still require the standard email-verification flow.
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $assigned = DB::table('user_platform_roles')->where('user_id', $user->getKey())->where('role_id', $role->getKey())->exists();
            if (! $assigned) {
                DB::table('user_platform_roles')->insert([
                    'user_id' => $user->getKey(), 'role_id' => $role->getKey(), 'assigned_by' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            if ($created || ! $assigned) {
                app(RecordAuditEvent::class)->handle(null, null, $created ? 'platform.super_admin.provisioned' : 'platform.super_admin.role_assigned', User::class, $user->public_id, null, ['role' => $role->key, 'created' => $created], null);
            }
        });
    }
}
