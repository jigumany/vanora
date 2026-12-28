<?php

namespace App\Http\Controllers\Api\V1\Organisations;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrganisationDashboardController extends Controller
{
    public function show(Request $request, string $organisation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);
        $organisationId = $context->organisation->getKey();
        $canRequests = $permissions->organisation($context->user, $context, 'organisation.quote-requests.view');
        $canQuotes = $permissions->organisation($context->user, $context, 'organisation.quotations.view');
        $canBookings = $permissions->organisation($context->user, $context, 'organisation.bookings.view');
        $canInvoices = $permissions->organisation($context->user, $context, 'organisation.invoices.view');
        $canCommunications = $permissions->organisation($context->user, $context, 'organisation.communications.view');

        $metrics = [];
        $activity = [];
        $pipeline = [];
        if ($permissions->organisation($context->user, $context, 'organisation.vehicles.view')) {
            $fleet = DB::table('vehicles')->where('organisation_id', $organisationId)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $metrics['vehicles_active'] = (int) ($fleet['active'] ?? 0);
            $metrics['vehicles_total'] = (int) $fleet->sum();
        }
        $attention = [];
        if ($canRequests) {
            $metrics['requests_to_review'] = DB::table('quote_requests')->where('provider_organisation_id', $organisationId)->whereIn('status', ['submitted', 'under_review'])->count();
            if ($metrics['requests_to_review'] > 0) {
                $attention[] = ['key' => 'requests_to_review', 'label' => 'Review new move requests', 'count' => $metrics['requests_to_review'], 'href' => '/app/quotations'];
            }
        }
        if ($canQuotes) {
            $quotes = DB::table('quotations')->where('provider_organisation_id', $organisationId);
            $pipeline = (clone $quotes)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $start = now('Europe/London')->startOfDay()->subDays(6);
            $days = (clone $quotes)->where('updated_at', '>=', $start->copy()->utc())
                ->whereIn('status', ['issued', 'accepted'])
                ->selectRaw("date(updated_at at time zone 'Europe/London') as day, status, count(*) as total")
                ->groupBy('day', 'status')->get()->groupBy('day');
            for ($i = 0; $i < 7; $i++) {
                $day = $start->copy()->addDays($i);
                $counts = $days->get($day->toDateString(), collect())->pluck('total', 'status');
                $activity[] = ['day' => $day->format('D'), 'issued' => (int) ($counts['issued'] ?? 0), 'accepted' => (int) ($counts['accepted'] ?? 0)];
            }
            $metrics['quotes_to_prepare'] = DB::table('quotations')->where('provider_organisation_id', $organisationId)->whereIn('status', ['draft', 'needs_review'])->count();
            $metrics['quotes_issued_30_days'] = DB::table('quotations')->where('provider_organisation_id', $organisationId)->where('status', 'issued')->where('updated_at', '>=', now()->subDays(30))->count();
            $metrics['quotes_accepted_30_days'] = DB::table('quotations')->where('provider_organisation_id', $organisationId)->where('status', 'accepted')->where('updated_at', '>=', now()->subDays(30))->count();
            if ($metrics['quotes_to_prepare'] > 0) {
                $attention[] = ['key' => 'quotes_to_prepare', 'label' => 'Prepare or review quotations', 'count' => $metrics['quotes_to_prepare'], 'href' => '/app/quotations'];
            }
        }
        if ($canBookings) {
            $bookings = DB::table('bookings')->where('provider_organisation_id', $organisationId);
            $metrics['bookings_to_confirm'] = (clone $bookings)->where('status', 'awaiting_confirmation')->count();
            $metrics['bookings_to_allocate'] = (clone $bookings)->where('status', 'confirmed')->where('allocation_status', '!=', 'allocated')->count();
            $metrics['upcoming_moves'] = (clone $bookings)->where('status', 'confirmed')->where(function ($query): void {
                $query->where('confirmed_start_at', '>=', now())->orWhere(fn ($requested) => $requested->whereNull('confirmed_start_at')->where('requested_start_at', '>=', now()));
            })->count();
            $metrics['completed_moves_30_days'] = (clone $bookings)->where('status', 'completed')->where('updated_at', '>=', now()->subDays(30))->count();
            if ($metrics['bookings_to_confirm'] > 0) {
                $attention[] = ['key' => 'bookings_to_confirm', 'label' => 'Confirm move schedules', 'count' => $metrics['bookings_to_confirm'], 'href' => '/app/bookings'];
            }
            if ($metrics['bookings_to_allocate'] > 0) {
                $attention[] = ['key' => 'bookings_to_allocate', 'label' => 'Allocate confirmed moves', 'count' => $metrics['bookings_to_allocate'], 'href' => '/app/bookings'];
            }
        }

        $outstanding = collect();
        if ($canInvoices) {
            $paid = DB::table('booking_financial_entries as financial')->selectRaw("financial.booking_id, sum(case when financial.kind = 'payment' then financial.amount_minor when financial.kind in ('refund_paid', 'correction') then -financial.amount_minor else 0 end) as paid_minor")
                ->where('financial.organisation_id', $organisationId)->where('financial.status', 'confirmed')->groupBy('financial.booking_id');
            $outstanding = DB::table('invoices')->leftJoinSub($paid, 'payments', fn ($join) => $join->on('payments.booking_id', '=', 'invoices.booking_id'))
                ->where('invoices.organisation_id', $organisationId)->whereRaw('invoices.total_minor > coalesce(payments.paid_minor, 0)')
                ->selectRaw('invoices.currency, count(*) as invoice_count, sum(invoices.total_minor - coalesce(payments.paid_minor, 0)) as balance_minor')
                ->groupBy('invoices.currency')->get()->map(fn (object $row): array => ['currency' => $row->currency, 'invoice_count' => (int) $row->invoice_count, 'balance_minor' => (int) $row->balance_minor])->values();
            $metrics['outstanding_invoice_count'] = (int) $outstanding->sum('invoice_count');
            if ($metrics['outstanding_invoice_count'] > 0) {
                $attention[] = ['key' => 'outstanding_invoices', 'label' => 'Review outstanding invoices', 'count' => $metrics['outstanding_invoice_count'], 'href' => '/app/invoices'];
            }
        }

        $recentQuotations = $canQuotes ? DB::table('quotations')->join('quote_requests', function ($join): void {
            $join->on('quote_requests.id', '=', 'quotations.quote_request_id')->on('quote_requests.provider_organisation_id', '=', 'quotations.provider_organisation_id');
        })->where('quotations.provider_organisation_id', $organisationId)->orderByDesc('quotations.created_at')->limit(6)->get(['quotations.public_id as id', 'quotations.quote_number', 'quotations.status', 'quotations.created_at', 'quote_requests.contact_name as customer_name']) : collect();
        $upcomingBookings = $canBookings ? DB::table('bookings')->join('quote_requests', function ($join): void {
            $join->on('quote_requests.id', '=', 'bookings.quote_request_id')->on('quote_requests.provider_organisation_id', '=', 'bookings.provider_organisation_id');
        })->where('bookings.provider_organisation_id', $organisationId)->where('bookings.status', 'confirmed')->where(function ($query): void {
            $query->where('bookings.confirmed_start_at', '>=', now())->orWhere(fn ($requested) => $requested->whereNull('bookings.confirmed_start_at')->where('bookings.requested_start_at', '>=', now()));
        })->orderByRaw('coalesce(bookings.confirmed_start_at, bookings.requested_start_at)')->limit(6)->get(['bookings.public_id as id', 'bookings.booking_reference as reference', 'bookings.status', 'bookings.allocation_status', 'bookings.confirmed_start_at as confirmed_start', 'bookings.requested_start_at as requested_start', 'quote_requests.contact_name as customer_name']) : collect();
        $unread = $canCommunications ? DB::table('crm_messages')->where('organisation_id', $organisationId)->where('direction', 'inbound')->whereNull('read_at')->count() : null;
        if (is_int($unread) && $unread > 0) {
            $attention[] = ['key' => 'unread_messages', 'label' => 'Reply to customer messages', 'count' => $unread, 'href' => '/app/inbox'];
        }

        return response()->json(['data' => [
            'metrics' => $metrics,
            'quotation_activity' => $activity,
            'quotation_pipeline' => $pipeline,
            'outstanding_by_currency' => $outstanding,
            'attention' => $attention,
            'recent_quotations' => $recentQuotations,
            'upcoming_bookings' => $upcomingBookings,
            'unread_messages' => $unread,
            'updated_at' => now()->toIso8601String(),
        ]])->header('Cache-Control', 'private, no-store');
    }
}
