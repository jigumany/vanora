<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domains\Platform\Actions\AssignPlatformRole;
use App\Domains\Platform\Actions\ChangeUserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AssignPlatformRoleRequest;
use App\Http\Requests\Platform\ChangeUserStatusRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PlatformAccessController extends Controller
{
    public function assign(AssignPlatformRoleRequest $request, AssignPlatformRole $assign, string $userId): UserResource
    {
        Gate::authorize('platform.access.manage');
        $user = $assign->handle($request->user(), $userId, $request->validated('role'), $request->attributes->get('request_id'));

        return new UserResource($user);
    }

    public function revoke(Request $request, AssignPlatformRole $assign, string $userId, string $role): UserResource
    {
        Gate::authorize('platform.access.manage');
        $user = $assign->revoke($request->user(), $userId, $role, $request->attributes->get('request_id'));

        return new UserResource($user);
    }

    public function suspend(ChangeUserStatusRequest $request, ChangeUserStatus $change, string $userId): UserResource
    {
        Gate::authorize('platform.access.manage');

        return new UserResource($change->suspend($request->user(), $userId, $request->validated('reason'), $request->attributes->get('request_id')));
    }

    public function reactivate(ChangeUserStatusRequest $request, ChangeUserStatus $change, string $userId): UserResource
    {
        Gate::authorize('platform.access.manage');

        return new UserResource($change->reactivate($request->user(), $userId, $request->validated('reason'), $request->attributes->get('request_id')));
    }
}
