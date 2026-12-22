<?php

namespace Database\Seeders;

use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class LocalDemoAccessSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || ! (bool) env('VANORA_SEED_OPERATIONAL_DEMO', false)) {
            throw new RuntimeException('Local demo account provisioning is restricted to the enabled local/testing demo seeder.');
        }

        $owner = $this->account('VANORA_DEMO_OWNER_EMAIL', 'VANORA_DEMO_OWNER_PASSWORD', 'Man with a Van Demo Owner', 'owner@manwithavan.test');
        $this->account('VANORA_DEMO_CUSTOMER_EMAIL', 'VANORA_DEMO_CUSTOMER_PASSWORD', 'Man with a Van Demo Customer', 'customer@manwithavan.test');

        DB::transaction(function () use ($owner): void {
            $organisation = Organisation::query()->where('slug', 'vanora-preston-demo')->lockForUpdate()->first();
            if ($organisation === null) {
                return;
            }
            $role = AccessRole::query()->where('key', 'organisation.owner')->where('scope', 'organisation')->firstOrFail();
            $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $owner->getKey())->lockForUpdate()->first();
            if ($membership === null) {
                $membership = new OrganisationMembership;
                $membership->forceFill([
                    'public_id' => (string) Str::ulid(),
                    'organisation_id' => $organisation->getKey(),
                    'user_id' => $owner->getKey(),
                    'role_id' => $role->getKey(),
                    'status' => 'active',
                    'joined_at' => now(),
                ])->save();
            } elseif ((int) $membership->role_id !== (int) $role->getKey() || $membership->status->value !== 'active') {
                throw new RuntimeException('The configured demo owner already has a different managed membership; refusing to overwrite it.');
            }
        });
    }

    private function account(string $emailKey, string $passwordKey, string $name, string $fallbackEmail): User
    {
        $email = mb_strtolower(trim((string) env($emailKey, $fallbackEmail)));
        $password = (string) env($passwordKey, '');
        if (! str_ends_with($email, '.test') || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($password) < 20) {
            throw new RuntimeException("Configure a .test address and a unique password of at least 20 characters for {$emailKey} and {$passwordKey} in the ignored local environment file.");
        }

        return DB::transaction(function () use ($email, $password, $name): User {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            if ($user === null) {
                $user = new User;
                $user->forceFill([
                    'public_id' => (string) Str::ulid(),
                    'name' => $name,
                    'first_name' => Str::of($name)->before(' ')->toString(),
                    'last_name' => Str::of($name)->after(' ')->toString(),
                    'email' => $email,
                    'password' => $password,
                ]);
                $user->save();
                $user->forceFill(['email_verified_at' => now(), 'status' => 'active'])->save();
            } elseif ($user->status->value !== 'active' || $user->email_verified_at === null) {
                throw new RuntimeException("The configured local account {$email} exists but is inactive or unverified; refusing to alter operator-managed state.");
            }

            return $user;
        });
    }
}
