<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\Platform\Actions\AssignPlatformRole;
use App\Domains\Platform\Actions\ChangeUserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AssignPlatformRoleRequest;
use App\Http\Requests\Platform\ChangeUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PlatformAccessController extends Controller
{
    public function assign(AssignPlatformRoleRequest $request, AssignPlatformRole $assign, string $userId): UserResource
    {
        abort_unless($request->user() instanceof User && app(OperationalPermissions::class)->platform($request->user(), 'platform.users.manage'), Response::HTTP_FORBIDDEN);
        $user = $assign->handle($request->user(), $userId, $request->validated('role'), $request->attributes->get('request_id'));

        return new UserResource($user);
    }

    public function revoke(Request $request, AssignPlatformRole $assign, string $userId, string $role): UserResource
    {
        abort_unless($request->user() instanceof User && app(OperationalPermissions::class)->platform($request->user(), 'platform.users.manage'), Response::HTTP_FORBIDDEN);
        $user = $assign->revoke($request->user(), $userId, $role, $request->attributes->get('request_id'));

        return new UserResource($user);
    }

    public function suspend(ChangeUserStatusRequest $request, ChangeUserStatus $change, string $userId): UserResource
    {
        abort_unless($request->user() instanceof User && app(OperationalPermissions::class)->platform($request->user(), 'platform.users.manage'), Response::HTTP_FORBIDDEN);

        return new UserResource($change->suspend($request->user(), $userId, $request->validated('reason'), $request->attributes->get('request_id')));
    }

    public function reactivate(ChangeUserStatusRequest $request, ChangeUserStatus $change, string $userId): UserResource
    {
        abort_unless($request->user() instanceof User && app(OperationalPermissions::class)->platform($request->user(), 'platform.users.manage'), Response::HTTP_FORBIDDEN);

        return new UserResource($change->reactivate($request->user(), $userId, $request->validated('reason'), $request->attributes->get('request_id')));
    }
}
