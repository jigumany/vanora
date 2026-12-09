<?php

namespace App\Domains\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RevokeUserSessions
{
    public function handle(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->getKey())->delete();
        }

        $user->tokens()->delete();
    }
}
