<?php

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'vanora_e2e' || $app->environment('production')) {
    throw new RuntimeException('Browser fixtures require the isolated vanora_e2e database.');
}

// A pre-enrolled test identity exercises the existing platform gate. This is
// fixture setup, not an MFA enrollment implementation or production bypass.
$user = User::query()->firstOrNew(['email' => 'platform-browser@example.test']);
$user->forceFill([
    'name' => 'Platform Browser', 'first_name' => 'Platform', 'last_name' => 'Browser',
    'password' => 'Vanora browser fixture 2026!',
    'email_verified_at' => now(), 'two_factor_confirmed_at' => now(),
])->save();
$role = AccessRole::query()->where('key', 'platform.super_administrator')->firstOrFail();
$user->platformRoles()->syncWithoutDetaching([$role->getKey() => ['assigned_by' => $user->getKey()]]);
