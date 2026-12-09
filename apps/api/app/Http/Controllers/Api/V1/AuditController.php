<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\AccessControl\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditEventResource;
use App\Models\AuditEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditController extends Controller
{
    public function organisation(Request $request): JsonResponse
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('auditView', [$context->organisation, $context->membership]);
        $events = AuditEvent::query()->leftJoin('users', 'users.id', '=', 'audit_events.actor_id')
            ->where('audit_events.organisation_id', $context->organisation->getKey())
            ->orderByDesc('audit_events.recorded_at')->orderByDesc('audit_events.id')->paginate(50, [
                'audit_events.*', 'users.public_id as actor_public_id',
            ]);

        return AuditEventResource::collection($events)->response();
    }

    public function platform(Request $request): JsonResponse
    {
        Gate::authorize('platform.audit.view');
        $events = AuditEvent::query()->leftJoin('users', 'users.id', '=', 'audit_events.actor_id')
            ->orderByDesc('audit_events.recorded_at')->orderByDesc('audit_events.id')->paginate(50, [
                'audit_events.*', 'users.public_id as actor_public_id',
            ]);

        return AuditEventResource::collection($events)->response();
    }
}
