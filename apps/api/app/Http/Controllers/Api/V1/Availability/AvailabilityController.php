<?php

namespace App\Http\Controllers\Api\V1\Availability;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Availability\CheckAvailability;
use App\Domains\Availability\ResolveResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Availability\AvailabilityCheckRequest;
use App\Http\Requests\Availability\AvailabilityExceptionRequest;
use App\Http\Requests\Availability\WorkingIntervalRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AvailabilityController extends Controller
{
    public function schedules(Request $request, ResolveResource $resolve, OperationalPermissions $permissions, string $organisation, string $resourceType, string $resource): mixed
    {
        $context = $this->context($request);
        $this->authorizePermission($permissions, $context, 'organisation.availability.view');
        $target = $resolve->handle($context, $resourceType, $resource);

        return response()->json(DB::table('working_intervals')->where('organisation_id', $context->organisation->getKey())
            ->where('resource_type', $resourceType)->where('resource_id', $target['id'])->orderBy('weekday')->orderBy('starts_at_local')
            ->paginate(30, ['public_id as id', 'public_id', 'weekday', 'starts_at_local', 'ends_at_local', 'overnight', 'timezone', 'effective_from', 'effective_until', 'is_active', 'created_at', 'updated_at']));
    }

    public function saveSchedule(WorkingIntervalRequest $request, ResolveResource $resolve, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $resourceType, string $resource, ?string $schedule = null): mixed
    {
        $context = $this->context($request);
        $this->authorizePermission($permissions, $context, 'organisation.availability.manage');
        $target = $resolve->handle($context, $resourceType, $resource);
        $data = $request->validated();
        if (($data['overnight'] && $data['ends_at_local'] >= $data['starts_at_local'])
            || (! $data['overnight'] && $data['ends_at_local'] <= $data['starts_at_local'])) {
            throw ValidationException::withMessages(['ends_at_local' => 'Set overnight when the interval crosses midnight.']);
        }
        $id = $schedule ?? (string) Str::ulid();
        $row = DB::transaction(function () use ($context, $resourceType, $target, $schedule, $id, $data, $audit, $request): object {
            $scope = DB::table('working_intervals')->where('organisation_id', $context->organisation->getKey())
                ->where('resource_type', $resourceType)->where('resource_id', $target['id']);
            $before = $schedule === null ? null : (array) ((clone $scope)->where('public_id', $schedule)->lockForUpdate()->first() ?? abort(404));
            $fields = [
                'weekday' => $data['weekday'], 'starts_at_local' => $data['starts_at_local'], 'ends_at_local' => $data['ends_at_local'],
                'overnight' => $data['overnight'], 'timezone' => $data['timezone'] ?? $target['timezone'],
                'effective_from' => $data['effective_from'] ?? null, 'effective_until' => $data['effective_until'] ?? null,
                'is_active' => $data['is_active'] ?? true, 'updated_at' => now(),
            ];
            if ($schedule === null) {
                DB::table('working_intervals')->insert($fields + ['public_id' => $id, 'organisation_id' => $context->organisation->getKey(),
                    'resource_type' => $resourceType, 'resource_id' => $target['id'], 'created_at' => now()]);
            } else {
                (clone $scope)->where('public_id', $schedule)->update($fields);
            }
            $after = (array) ((clone $scope)->where('public_id', $id)->first() ?? abort(404));
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), $schedule === null ? 'availability.schedule.created' : 'availability.schedule.updated', 'working_interval', $id, $before, $after, $request->attributes->get('request_id'));

            return (object) $after;
        });

        return response()->json(['data' => $row], $schedule === null ? 201 : 200);
    }

    public function exceptions(Request $request, ResolveResource $resolve, OperationalPermissions $permissions, string $organisation, string $resourceType, string $resource): mixed
    {
        $context = $this->context($request);
        $this->authorizePermission($permissions, $context, 'organisation.availability.view');
        $target = $resolve->handle($context, $resourceType, $resource);

        return response()->json(DB::table('availability_exceptions')->where('organisation_id', $context->organisation->getKey())
            ->where('resource_type', $resourceType)->where('resource_id', $target['id'])->orderByDesc('starts_at')
            ->paginate(30, ['public_id as id', 'public_id', 'kind', 'reason', 'starts_at', 'ends_at', 'created_at', 'updated_at']));
    }

    public function addException(AvailabilityExceptionRequest $request, ResolveResource $resolve, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $resourceType, string $resource): mixed
    {
        $context = $this->context($request);
        $this->authorizePermission($permissions, $context, 'organisation.availability.manage');
        $target = $resolve->handle($context, $resourceType, $resource);
        $data = $request->validated();
        $id = (string) Str::ulid();
        $row = DB::transaction(function () use ($context, $resourceType, $target, $data, $id, $request, $audit): object {
            DB::table('availability_exceptions')->insert(['public_id' => $id, 'organisation_id' => $context->organisation->getKey(),
                'resource_type' => $resourceType, 'resource_id' => $target['id'], 'kind' => $data['kind'], 'reason' => $data['reason'],
                'starts_at' => CarbonImmutable::parse($data['starts_at'])->utc(), 'ends_at' => CarbonImmutable::parse($data['ends_at'])->utc(),
                'created_at' => now(), 'updated_at' => now()]);
            $after = (array) (DB::table('availability_exceptions')->where('public_id', $id)->first() ?? abort(404));
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'availability.exception.created', 'availability_exception', $id, null, $after, $request->attributes->get('request_id'));

            return (object) $after;
        });

        return response()->json(['data' => $row], 201);
    }

    public function removeException(Request $request, ResolveResource $resolve, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $resourceType, string $resource, string $exception): mixed
    {
        $context = $this->context($request);
        $this->authorizePermission($permissions, $context, 'organisation.availability.manage');
        $target = $resolve->handle($context, $resourceType, $resource);
        DB::transaction(function () use ($context, $resourceType, $target, $exception, $request, $audit): void {
            $scope = DB::table('availability_exceptions')->where('organisation_id', $context->organisation->getKey())
                ->where('resource_type', $resourceType)->where('resource_id', $target['id'])->where('public_id', $exception);
            $before = (array) ((clone $scope)->lockForUpdate()->first() ?? abort(404));
            (clone $scope)->delete();
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'availability.exception.removed', 'availability_exception', $exception, $before, null, $request->attributes->get('request_id'));
        });

        return response()->noContent();
    }

    public function check(AvailabilityCheckRequest $request, ResolveResource $resolve, OperationalPermissions $permissions, CheckAvailability $check, string $organisation, string $resourceType, string $resource): mixed
    {
        $context = $this->context($request);
        $this->authorizePermission($permissions, $context, 'organisation.availability.view');
        $target = $resolve->handle($context, $resourceType, $resource);
        $data = $request->validated();
        $windowStart = CarbonImmutable::parse($data['starts_at'])->utc();
        $windowEnd = CarbonImmutable::parse($data['ends_at'])->utc();
        if ($windowEnd->getTimestamp() - $windowStart->getTimestamp() > 14 * 86400) {
            throw ValidationException::withMessages(['ends_at' => 'Availability checks are limited to fourteen days.']);
        }

        return response()->json($check->handle($context->organisation->getKey(), $resourceType, $target['id'], $windowStart, $windowEnd));
    }

    private function context(Request $request): TenantContext
    {
        return $request->attributes->get(TenantContext::class);
    }

    private function authorizePermission(OperationalPermissions $permissions, TenantContext $context, string $permission): void
    {
        abort_unless($permissions->organisation($context->user, $context, $permission), 403);
    }
}
