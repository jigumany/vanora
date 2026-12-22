<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\Security\MalwareScanner;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

final class PlatformConsoleController extends Controller
{
    public function overview(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $this->authorize($request, $permissions, 'platform.organisations.view');
        $today = now()->startOfDay();

        return response()->json(['data' => [
            'organisations' => DB::table('organisations')->count(),
            'pending_verification' => DB::table('organisations')->whereIn('verification_status', ['submitted', 'under_review', 'more_information_required'])->count(),
            'active_users' => DB::table('users')->where('status', 'active')->count(),
            'bookings_today' => DB::table('bookings')->where('created_at', '>=', $today)->count(),
            'failed_ai_analyses_30d' => DB::table('inventory_analysis_requests')->where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->count(),
            'quarantined_media' => DB::table('organisation_website_media')->where('scanner_status', '!=', 'clean')->count()
                + DB::table('compliance_documents')->where('scanner_status', '!=', 'clean')->count()
                + DB::table('quote_request_images')->where('security_status', '!=', 'scanner_approved')->count(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function users(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $this->authorize($request, $permissions, 'platform.users.view');
        $filters = $request->validate(['search' => ['sometimes', 'string', 'max:120'], 'status' => ['sometimes', 'in:active,suspended'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = DB::table('users as user')->select(['user.public_id as id', 'user.name', 'user.email', 'user.status', 'user.email_verified_at', 'user.created_at'])
            ->orderByDesc('user.created_at');
        if (isset($filters['search'])) {
            $search = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']).'%';
            $query->where(fn ($builder) => $builder->where('user.name', 'ilike', $search)->orWhere('user.email', 'ilike', $search));
        }
        if (isset($filters['status'])) {
            $query->where('user.status', $filters['status']);
        }

        return response()->json($query->paginate($filters['per_page'] ?? 30)->withQueryString())->header('Cache-Control', 'no-store, private');
    }

    public function memberships(Request $request, OperationalPermissions $permissions, string $organisation): JsonResponse
    {
        $this->authorize($request, $permissions, 'platform.organisations.view');
        $orgId = DB::table('organisations')->where('public_id', $organisation)->value('id') ?? abort(404);
        $members = DB::table('organisation_memberships as membership')
            ->join('users as user', 'user.id', '=', 'membership.user_id')
            ->join('access_roles as role', 'role.id', '=', 'membership.role_id')
            ->where('membership.organisation_id', $orgId)
            ->orderBy('user.name')
            ->get(['user.public_id as user_id', 'user.name', 'user.email', 'user.status as account_status', 'membership.public_id as membership_id', 'membership.status as membership_status', 'role.key as role']);

        return response()->json(['data' => $members])->header('Cache-Control', 'no-store, private');
    }

    public function bookings(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $this->authorize($request, $permissions, 'platform.bookings.view');
        $filters = $request->validate(['search' => ['sometimes', 'string', 'max:80'], 'status' => ['sometimes', 'string', 'max:32'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = DB::table('bookings as booking')->join('organisations as organisation', 'organisation.id', '=', 'booking.provider_organisation_id')
            ->orderByDesc('booking.created_at')
            ->select(['booking.public_id as id', 'booking.booking_reference', 'booking.status', 'booking.allocation_status', 'booking.fulfilment_status',
                'booking.payment_status', 'booking.currency', 'booking.total_minor', 'booking.created_at', 'organisation.public_id as organisation_id', 'organisation.name as organisation_name']);
        if (isset($filters['search'])) {
            $search = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']).'%';
            $query->where(fn ($builder) => $builder->where('booking.booking_reference', 'ilike', $search)->orWhere('organisation.name', 'ilike', $search));
        }
        if (isset($filters['status'])) {
            $query->where('booking.status', $filters['status']);
        }

        return response()->json($query->paginate($filters['per_page'] ?? 30)->withQueryString())->header('Cache-Control', 'no-store, private');
    }

    public function websites(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $this->authorize($request, $permissions, 'platform.websites.view');
        $websites = DB::table('organisation_website_settings as website')->join('organisations as organisation', 'organisation.id', '=', 'website.organisation_id')
            ->leftJoin('organisation_website_domains as domain', 'domain.organisation_id', '=', 'organisation.id')
            ->select(['organisation.public_id as organisation_id', 'organisation.name as organisation_name', 'organisation.status as organisation_status',
                'organisation.verification_status', 'website.status as website_status'])
            ->selectRaw('COUNT(domain.id) AS domain_count')
            ->groupBy('organisation.public_id', 'organisation.name', 'organisation.status', 'organisation.verification_status', 'website.status')
            ->orderBy('organisation.name')->paginate(30);

        return response()->json($websites)->header('Cache-Control', 'no-store, private');
    }

    public function system(Request $request, OperationalPermissions $permissions, MalwareScanner $scanner): JsonResponse
    {
        $this->authorize($request, $permissions, 'platform.operations.view');
        $db = 'unavailable';
        $redis = 'unavailable';
        try {
            DB::select('select 1');
            $db = 'ready';
        } catch (Throwable) {
        }
        try {
            Redis::connection()->ping();
            $redis = 'ready';
        } catch (Throwable) {
        }
        $scannerStatus = 'unavailable';
        try {
            $scannerStatus = $scanner->clean('Vanora dependency readiness probe.') ? 'ready' : 'unavailable';
        } catch (Throwable) {
        }
        $horizonStatus = 'unavailable';
        try {
            $masters = app(MasterSupervisorRepository::class)->all();
            if ($masters !== []) {
                $horizonStatus = collect($masters)->contains(fn ($master): bool => $master->status === 'paused')
                    ? 'paused' : 'running';
            }
        } catch (Throwable) {
        }
        $schedulerStatus = 'stale_or_unavailable';
        try {
            $schedulerHeartbeat = Cache::get('vanora:scheduler:last-heartbeat');
            if (is_numeric($schedulerHeartbeat) && (int) $schedulerHeartbeat >= now()->subMinutes(3)->timestamp) {
                $schedulerStatus = 'running';
            }
        } catch (Throwable) {
            $schedulerStatus = 'unavailable';
        }
        $failedJobs = null;
        $queuedJobs = null;
        $routingFailures = null;
        $failedOutboxEvents = null;
        $backupLatestStatus = 'unavailable';
        $backupLastSuccessAt = null;
        $backupAgeHours = null;
        try {
            $failedJobs = DB::table('failed_jobs')->count();
            $queuedJobs = DB::table('jobs')->count();
            $routingFailures = DB::table('quote_route_snapshots')
                ->where('status', 'manual_review_required')
                ->where('created_at', '>=', now()->subDays(30))
                ->whereRaw("assumptions->>'review_reason' = ?", ['ROUTING_PROVIDER_UNAVAILABLE'])
                ->count();
            $failedOutboxEvents = DB::table('outbox_events')->where('status', 'failed')->count();
            $backupLatestStatus = DB::table('platform_backup_runs')->orderByDesc('created_at')->orderByDesc('id')->value('status') ?: 'never_run';
            $backupLastSuccessAt = DB::table('platform_backup_runs')->where('status', 'success')->max('completed_at');
            $backupAgeHours = is_string($backupLastSuccessAt)
                ? (int) now()->diffInHours(Carbon::parse($backupLastSuccessAt)) : null;
        } catch (Throwable) {
            // Keep the protected dashboard available while a dependency is recovering.
        }

        return response()->json(['data' => [
            'database' => $db, 'redis' => $redis, 'horizon' => $horizonStatus,
            'scheduler' => $schedulerStatus, 'malware_scanner' => $scannerStatus,
            'failed_jobs' => $failedJobs, 'queued_jobs' => $queuedJobs,
            'routing_failures_30d' => $routingFailures, 'failed_outbox_events' => $failedOutboxEvents,
            'backup_latest_status' => $backupLatestStatus, 'backup_last_success_at' => $backupLastSuccessAt,
            'backup_age_hours' => $backupAgeHours,
            'ai_provider_configured' => config('intelligence.provider') === 'openai' && trim((string) config('intelligence.api_key')) !== '',
            'routing_provider_configured' => config('routing.provider') === 'mapbox' && trim((string) config('services.mapbox.access_token')) !== '',
            'mail_transport' => (string) config('mail.default'),
        ]])->header('Cache-Control', 'no-store, private');
    }

    private function authorize(Request $request, OperationalPermissions $permissions, string $permission): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $permissions->platform($user, $permission), 403);
    }
}
