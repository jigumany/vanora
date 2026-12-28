<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Documents\SimplePdf;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\QuoteRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class CrmWorkspaceController extends Controller
{
    public function customers(Request $request, string $organisation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.customers.view'), 403);
        $filters = $request->validate(['search' => ['sometimes', 'string', 'max:160'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $organisationId = $context->organisation->getKey();
        $quoteCounts = DB::table('quotations as related_quotation')->join('quote_requests as related_request', function ($join): void {
            $join->on('related_request.id', '=', 'related_quotation.quote_request_id')->on('related_request.provider_organisation_id', '=', 'related_quotation.provider_organisation_id');
        })->where('related_quotation.provider_organisation_id', $organisationId)
            ->selectRaw('lower(related_request.contact_email) as email, count(*) as quotation_count')->groupByRaw('lower(related_request.contact_email)');
        $bookingCounts = DB::table('bookings as related_booking')->join('quote_requests as related_request', function ($join): void {
            $join->on('related_request.id', '=', 'related_booking.quote_request_id')->on('related_request.provider_organisation_id', '=', 'related_booking.provider_organisation_id');
        })->where('related_booking.provider_organisation_id', $organisationId)
            ->selectRaw('lower(related_request.contact_email) as email, count(*) as booking_count')->groupByRaw('lower(related_request.contact_email)');
        $query = DB::table('quote_requests')->where('quote_requests.provider_organisation_id', $organisationId)
            ->leftJoinSub($quoteCounts, 'quote_counts', fn ($join) => $join->on('quote_counts.email', '=', DB::raw('lower(quote_requests.contact_email)')))
            ->leftJoinSub($bookingCounts, 'booking_counts', fn ($join) => $join->on('booking_counts.email', '=', DB::raw('lower(quote_requests.contact_email)')))
            ->selectRaw('min(quote_requests.public_id) as id, lower(quote_requests.contact_email) as email, max(quote_requests.contact_name) as name, max(quote_requests.contact_phone) as phone, max(quote_requests.created_at) as last_activity, max(quote_counts.quotation_count) as quotation_count, max(booking_counts.booking_count) as booking_count')
            ->groupByRaw('lower(quote_requests.contact_email)');
        if (isset($filters['search'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']).'%';
            $query->where(fn (Builder $builder) => $builder->where('contact_name', 'ilike', $term)->orWhere('contact_email', 'ilike', $term)->orWhere('contact_phone', 'ilike', $term));
        }
        $page = $query->orderByDesc('last_activity')->paginate($filters['per_page'] ?? 25);
        /** @var Collection<int, stdClass> $customerRows */
        $customerRows = collect($page->items());
        $rows = $customerRows->map(fn (stdClass $row): array => [
            'id' => $row->id,
            'name' => $row->name,
            'email' => $row->email,
            'phone' => $row->phone,
            'quotation_count' => (int) $row->quotation_count,
            'booking_count' => (int) $row->booking_count,
            'last_activity_at' => $row->last_activity,
        ])->values();

        return response()->json(['data' => $rows, 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]])->header('Cache-Control', 'private, no-store');
    }

    public function customer(Request $request, string $organisation, string $customer, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.customers.view'), 403);
        $identity = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $customer)->first(['contact_email']);
        abort_unless($identity !== null, 404);
        $email = Str::lower($identity->contact_email);
        $customer = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())->whereRaw('lower(contact_email) = ?', [$email])->min('public_id') ?? $customer;
        $requests = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())->whereRaw('lower(contact_email) = ?', [$email])->with(['transportService', 'items'])->orderByDesc('created_at')->limit(100)->get();
        $bookings = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->whereIn('quote_request_id', $requests->pluck('id'))->with(['contacts', 'stops', 'acceptance.revision.lineItems'])->orderByDesc('created_at')->limit(100)->get();
        $requestIds = $requests->pluck('id');
        $quotations = DB::table('quotations')->where('provider_organisation_id', $context->organisation->getKey())->whereIn('quote_request_id', $requestIds)->orderByDesc('created_at')->limit(100)->get(['public_id', 'quote_request_id', 'quote_number', 'status', 'latest_revision', 'created_at'])->map(fn (object $quotation): array => ['public_id' => $quotation->public_id, 'quote_request_id' => $requests->firstWhere('id', $quotation->quote_request_id)?->public_id, 'quote_number' => $quotation->quote_number, 'status' => $quotation->status, 'latest_revision' => $quotation->latest_revision, 'created_at' => $quotation->created_at]);
        $threads = DB::table('crm_conversations as conversations')->leftJoin('quote_requests as requests', function ($join): void {
            $join->on('requests.id', '=', 'conversations.quote_request_id')->on('requests.provider_organisation_id', '=', 'conversations.organisation_id');
        })->leftJoin('quotations', function ($join): void {
            $join->on('quotations.id', '=', 'conversations.quotation_id')->on('quotations.provider_organisation_id', '=', 'conversations.organisation_id');
        })->leftJoin('bookings', function ($join): void {
            $join->on('bookings.id', '=', 'conversations.booking_id')->on('bookings.provider_organisation_id', '=', 'conversations.organisation_id');
        })->where('conversations.organisation_id', $context->organisation->getKey())->where('conversations.customer_key', $this->customerKey($context->organisation->getKey(), $email))->orderByDesc('conversations.last_message_at')->limit(100)->get(['conversations.id', 'conversations.public_id', 'conversations.channel', 'conversations.subject', 'conversations.last_message_at', 'requests.public_id as quote_request_id', 'quotations.public_id as quotation_id', 'bookings.public_id as booking_id']);
        $threadMessages = DB::table('crm_messages')->where('organisation_id', $context->organisation->getKey())->whereIn('conversation_id', $threads->pluck('id'))->orderByDesc('created_at')->get()->unique('conversation_id')->keyBy('conversation_id');
        $relatedInvoices = Invoice::query()->where('organisation_id', $context->organisation->getKey())->whereIn('booking_id', $bookings->pluck('id'))->with(['booking', 'lines'])->orderByDesc('issued_at')->get();
        $invoicePaymentRows = DB::table('booking_financial_entries')->where('organisation_id', $context->organisation->getKey())->whereIn('booking_id', $relatedInvoices->pluck('booking_id'))->whereIn('kind', ['payment', 'refund_paid', 'refund_obligation', 'correction'])->orderBy('occurred_at')->get(['booking_id', 'public_id', 'kind', 'status', 'amount_minor', 'currency', 'method', 'external_reference', 'reason', 'occurred_at'])->groupBy('booking_id');

        return response()->json(['data' => [
            'id' => $customer, 'name' => $requests->first()?->contact_name, 'email' => $email, 'phone' => $requests->first()?->contact_phone,
            'quotations' => $quotations, 'quote_requests' => $requests->map(fn (QuoteRequest $item): array => ['id' => $item->public_id, 'status' => $item->status, 'service' => $item->transportService?->name, 'created_at' => $item->created_at, 'journey' => $item->journey, 'items' => $item->items]),
            'bookings' => $bookings->map(fn (Booking $booking): array => ['id' => $booking->public_id, 'reference' => $booking->booking_reference, 'status' => $booking->status, 'payment_status' => $booking->payment_status, 'total_minor' => $booking->current_total_minor, 'currency' => $booking->currency, 'created_at' => $booking->created_at]),
            'invoices' => $relatedInvoices->map(function (Invoice $invoice) use ($invoicePaymentRows): array {
                $payments = $invoicePaymentRows->get($invoice->booking_id, collect());
                $net = (int) $payments->where('kind', 'payment')->where('status', 'confirmed')->sum('amount_minor') - (int) $payments->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor') - (int) $payments->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');

                return $this->invoiceView($invoice, max(0, $net), $payments->all());
            }),
            'communications' => $threads->map(fn (object $thread): array => ['id' => $thread->public_id, 'channel' => $thread->channel, 'subject' => $thread->subject, 'quote_request_id' => $thread->quote_request_id, 'quotation_id' => $thread->quotation_id, 'booking_id' => $thread->booking_id, 'last_message' => $threadMessages->has($thread->id) ? $this->messageView($threadMessages->get($thread->id)) : null, 'last_message_at' => $thread->last_message_at]),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function invoices(Request $request, string $organisation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.invoices.view'), 403);
        $filters = $request->validate(['search' => ['sometimes', 'string', 'max:160'], 'status' => ['sometimes', 'in:issued,paid,partially_paid,overdue'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = Invoice::query()->where('organisation_id', $context->organisation->getKey())->with(['booking.quoteRequest', 'lines'])->orderByDesc('issued_at');
        if (isset($filters['status'])) {
            $netPaid = "(select coalesce(sum(case when financial.kind = 'payment' then financial.amount_minor when financial.kind in ('refund_paid', 'correction') then -financial.amount_minor else 0 end), 0) from booking_financial_entries as financial where financial.organisation_id = invoices.organisation_id and financial.booking_id = invoices.booking_id and financial.status = 'confirmed')";
            match ($filters['status']) {
                'paid' => $query->whereRaw($netPaid.' >= invoices.total_minor'),
                'partially_paid' => $query->whereRaw($netPaid.' > 0 and '.$netPaid.' < invoices.total_minor'),
                'overdue' => $query->whereNotNull('due_at')->where('due_at', '<', now())->whereRaw($netPaid.' < invoices.total_minor'),
                default => $query->whereRaw($netPaid.' = 0'),
            };
        }
        if (isset($filters['search'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']).'%';
            $query->where(fn ($q) => $q->where('invoice_number', 'ilike', $term)->orWhereHas('booking', fn ($b) => $b->where('booking_reference', 'ilike', $term)->orWhereHas('quoteRequest', fn ($r) => $r->where('contact_name', 'ilike', $term)->orWhere('contact_email', 'ilike', $term))));
        }
        $page = $query->paginate($filters['per_page'] ?? 25);
        $ids = $page->getCollection()->pluck('booking_id');
        $paidByBooking = DB::table('booking_financial_entries')->where('organisation_id', $context->organisation->getKey())->whereIn('booking_id', $ids)->where('status', 'confirmed')->selectRaw("booking_id, sum(case when kind = 'payment' then amount_minor when kind in ('refund_paid', 'correction') then -amount_minor else 0 end) as paid_minor")->groupBy('booking_id')->pluck('paid_minor', 'booking_id');
        $paymentRows = DB::table('booking_financial_entries')->where('organisation_id', $context->organisation->getKey())->whereIn('booking_id', $ids)->whereIn('kind', ['payment', 'refund_paid', 'refund_obligation', 'correction'])->orderBy('occurred_at')->get(['booking_id', 'public_id', 'kind', 'status', 'amount_minor', 'currency', 'method', 'external_reference', 'reason', 'occurred_at'])->groupBy('booking_id');
        $items = $page->getCollection()->map(fn (Invoice $invoice): array => $this->invoiceView($invoice, (int) ($paidByBooking[$invoice->booking_id] ?? 0), $paymentRows->get($invoice->booking_id, collect())->all()))->values();

        return response()->json(['data' => $items, 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]])->header('Cache-Control', 'private, no-store');
    }

    public function issueInvoice(Request $request, string $organisation, string $booking, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.invoices.manage'), 403);
        $invoice = DB::transaction(function () use ($context, $booking): Invoice {
            $record = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->lockForUpdate()->with(['quoteRequest', 'acceptance.revision.lineItems'])->firstOrFail();
            abort_if($record->status === 'cancelled' || $record->acceptance === null, 422, 'Only an active accepted booking can be invoiced.');
            $existing = Invoice::query()->where('organisation_id', $context->organisation->getKey())->where('booking_id', $record->getKey())->first();
            if ($existing !== null) {
                return $existing->load(['booking.quoteRequest', 'lines']);
            }

            DB::table('organisations')->where('id', $context->organisation->getKey())->lockForUpdate()->first();
            $number = Invoice::query()->where('organisation_id', $context->organisation->getKey())->count() + 1;
            $revision = $record->acceptance->revision;
            $invoice = Invoice::query()->create([
                'organisation_id' => $context->organisation->getKey(), 'booking_id' => $record->getKey(),
                'invoice_number' => 'INV-'.strtoupper(substr($context->organisation->slug, 0, 20)).'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT),
                'status' => 'issued', 'currency' => $record->acceptance->currency, 'subtotal_minor' => $revision->subtotal_minor,
                'tax_minor' => $revision->tax_minor, 'total_minor' => $record->acceptance->accepted_amount_minor,
                'customer_snapshot' => ['name' => $record->quoteRequest->contact_name, 'email' => $record->quoteRequest->contact_email, 'phone' => $record->quoteRequest->contact_phone],
                'booking_snapshot' => ['booking_reference' => $record->booking_reference, 'booking_id' => $record->public_id, 'quotation_revision' => $revision->revision_number, 'commercial_snapshot' => $record->snapshot],
                'issued_at' => now(), 'due_at' => null,
            ]);
            foreach ($revision->lineItems as $line) {
                $invoice->lines()->create(['position' => $line->position, 'description' => $line->description, 'quantity' => $line->quantity, 'unit_amount_minor' => $line->unit_rate_minor, 'total_minor' => $line->total_minor]);
            }
            if ($revision->lineItems->isEmpty()) {
                $invoice->lines()->create(['position' => 1, 'description' => 'Transport service · accepted booking '.$record->booking_reference, 'quantity' => 1, 'unit_amount_minor' => $record->acceptance->accepted_amount_minor, 'total_minor' => $record->acceptance->accepted_amount_minor]);
            }

            return $invoice->load(['booking.quoteRequest', 'lines']);
        }, 3);

        $entries = DB::table('booking_financial_entries')->where('organisation_id', $context->organisation->getKey())->where('booking_id', $invoice->booking_id)->whereIn('kind', ['payment', 'refund_paid', 'refund_obligation', 'correction'])->orderBy('occurred_at')->get(['public_id', 'kind', 'status', 'amount_minor', 'currency', 'method', 'external_reference', 'reason', 'occurred_at']);
        $paid = (int) $entries->where('kind', 'payment')->where('status', 'confirmed')->sum('amount_minor') - (int) $entries->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor') - (int) $entries->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');

        return response()->json(['data' => $this->invoiceView($invoice, max(0, $paid), $entries->all())], $invoice->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }

    public function invoice(Request $request, string $organisation, string $invoice, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.invoices.view'), 403);
        $entry = Invoice::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $invoice)->with(['booking.quoteRequest', 'lines'])->firstOrFail();
        $entries = DB::table('booking_financial_entries')->where('organisation_id', $context->organisation->getKey())->where('booking_id', $entry->booking_id)->whereIn('kind', ['payment', 'refund_paid', 'refund_obligation', 'correction'])->orderBy('occurred_at')->get(['public_id', 'kind', 'status', 'amount_minor', 'currency', 'method', 'external_reference', 'reason', 'occurred_at']);
        $paid = (int) $entries->where('kind', 'payment')->where('status', 'confirmed')->sum('amount_minor') - (int) $entries->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor') - (int) $entries->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');

        return response()->json(['data' => $this->invoiceView($entry, max(0, $paid), $entries->all())])->header('Cache-Control', 'private, no-store');
    }

    public function invoiceDocument(Request $request, string $organisation, string $invoice, OperationalPermissions $permissions, SimplePdf $pdf): mixed
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.invoices.view'), 403);
        $entry = Invoice::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $invoice)->with(['lines'])->firstOrFail();
        $lines = ['Invoice: '.$entry->invoice_number, 'Issued: '.$entry->issued_at->toDateString(), 'Customer: '.$entry->customer_snapshot['name'], 'Email: '.$entry->customer_snapshot['email'], 'Booking: '.$entry->booking_snapshot['booking_reference']];
        foreach ($entry->lines as $line) {
            $lines[] = $line->description.' — '.strtoupper($entry->currency).' '.number_format($line->total_minor / 100, 2);
        }
        $lines[] = 'Total: '.strtoupper($entry->currency).' '.number_format($entry->total_minor / 100, 2);

        return response($pdf->render($entry->invoice_number, $lines), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.str_replace('"', '', $entry->invoice_number).'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function conversations(Request $request, string $organisation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.communications.view'), 403);
        $filters = $request->validate(['customer_email' => ['sometimes', 'email', 'max:254'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = DB::table('crm_conversations as conversations')->leftJoin('quote_requests as requests', function ($join): void {
            $join->on('requests.id', '=', 'conversations.quote_request_id')->on('requests.provider_organisation_id', '=', 'conversations.organisation_id');
        })->leftJoin('quotations', function ($join): void {
            $join->on('quotations.id', '=', 'conversations.quotation_id')->on('quotations.provider_organisation_id', '=', 'conversations.organisation_id');
        })->leftJoin('bookings', function ($join): void {
            $join->on('bookings.id', '=', 'conversations.booking_id')->on('bookings.provider_organisation_id', '=', 'conversations.organisation_id');
        })->where('conversations.organisation_id', $context->organisation->getKey());
        if (isset($filters['customer_email'])) {
            $query->where('conversations.customer_email', Str::lower($filters['customer_email']));
        }
        $rows = $query->orderByDesc('conversations.last_message_at')->paginate(min(max($request->integer('per_page', 30), 1), 100), ['conversations.id', 'conversations.public_id', 'conversations.customer_name', 'conversations.customer_email', 'conversations.channel', 'conversations.subject', 'conversations.last_message_at', 'requests.public_id as quote_request_id', 'quotations.public_id as quotation_id', 'bookings.public_id as booking_id']);
        $ids = collect($rows->items())->pluck('id');
        $messages = DB::table('crm_messages')->where('organisation_id', $context->organisation->getKey())->whereIn('conversation_id', $ids)->orderByDesc('created_at')->get()->unique('conversation_id')->keyBy('conversation_id');
        /** @var Collection<int, stdClass> $conversationRows */
        $conversationRows = collect($rows->items());
        $items = $conversationRows->map(fn (stdClass $thread): array => ['public_id' => $thread->public_id, 'customer_name' => $thread->customer_name, 'customer_email' => $thread->customer_email, 'channel' => $thread->channel, 'subject' => $thread->subject, 'quote_request_id' => $thread->quote_request_id, 'quotation_id' => $thread->quotation_id, 'booking_id' => $thread->booking_id, 'last_message_at' => $thread->last_message_at, 'latest_message' => $messages->has($thread->id) ? $this->messageView($messages->get($thread->id)) : null])->values();

        return response()->json(['data' => $items, 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()], 'integrations' => ['email' => config('mail.default') !== 'log', 'whatsapp' => false]])->header('Cache-Control', 'private, no-store');
    }

    public function createConversation(Request $request, string $organisation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.communications.manage'), 403);
        $data = $request->validate(['customer_email' => ['required', 'email', 'max:254'], 'quote_request_id' => ['nullable', 'string', 'size:26'], 'quotation_id' => ['nullable', 'string', 'size:26'], 'booking_id' => ['nullable', 'string', 'size:26'], 'channel' => ['required', 'in:email,whatsapp'], 'subject' => ['nullable', 'string', 'max:200']]);
        $email = Str::lower($data['customer_email']);
        $source = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())->whereRaw('lower(contact_email) = ?', [$email])->when($data['quote_request_id'] ?? null, fn ($q, $id) => $q->where('public_id', $id))->orderByDesc('id')->firstOrFail();
        $quotation = isset($data['quotation_id']) ? DB::table('quotations')->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $data['quotation_id'])->where('quote_request_id', $source->getKey())->first() : null;
        abort_if(isset($data['quotation_id']) && $quotation === null, 404);
        $booking = isset($data['booking_id']) ? Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $data['booking_id'])->where('quote_request_id', $source->getKey())->firstOrFail() : null;
        $id = DB::table('crm_conversations')->where('organisation_id', $context->organisation->getKey())->where('customer_key', $this->customerKey($context->organisation->getKey(), $email))->where('channel', $data['channel'])->when($source->getKey(), fn ($q, $id) => $q->where('quote_request_id', $id))->value('public_id');
        if (is_string($id)) {
            return response()->json(['data' => $this->conversationView($context->organisation->getKey(), $id)], 200)->header('Cache-Control', 'private, no-store');
        }
        $conversationId = (string) Str::ulid();
        DB::table('crm_conversations')->insert(['public_id' => $conversationId, 'organisation_id' => $context->organisation->getKey(), 'customer_key' => $this->customerKey($context->organisation->getKey(), $email), 'customer_name' => $source->contact_name, 'customer_email' => $email, 'channel' => $data['channel'], 'subject' => $data['subject'] ?? null, 'quote_request_id' => $source->getKey(), 'quotation_id' => $quotation?->id, 'booking_id' => $booking?->getKey(), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['data' => $this->conversationView($context->organisation->getKey(), $conversationId)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function messages(Request $request, string $organisation, string $conversation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.communications.view'), 403);
        $thread = DB::table('crm_conversations')->where('organisation_id', $context->organisation->getKey())->where('public_id', $conversation)->first();
        abort_unless($thread !== null, 404);

        $messages = DB::table('crm_messages')->where('organisation_id', $context->organisation->getKey())->where('conversation_id', $thread->id)->orderBy('created_at')->get();

        return response()->json(['data' => $messages->map(fn (object $message): array => $this->messageView($message))->values()])->header('Cache-Control', 'private, no-store');
    }

    public function createMessage(Request $request, string $organisation, string $conversation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.communications.manage'), 403);
        $data = $request->validate(['kind' => ['required', 'in:draft,note,email,whatsapp'], 'subject' => ['nullable', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000']]);
        $thread = DB::table('crm_conversations')->where('organisation_id', $context->organisation->getKey())->where('public_id', $conversation)->first();
        abort_unless($thread !== null, 404);
        if ($data['kind'] === 'whatsapp') {
            $status = 'not_configured';
        } elseif ($data['kind'] === 'email') {
            $status = config('mail.default') === 'log' ? 'not_configured' : 'queued';
        } elseif ($data['kind'] === 'note') {
            $status = 'internal';
        } else {
            $status = 'draft';
        }
        $messageId = (string) Str::ulid();
        DB::transaction(function () use ($context, $thread, $data, $status, $messageId): void {
            DB::table('crm_messages')->insert(['public_id' => $messageId, 'organisation_id' => $context->organisation->getKey(), 'conversation_id' => $thread->id, 'author_user_id' => $context->user->getKey(), 'kind' => $data['kind'], 'direction' => 'outbound', 'delivery_status' => $status, 'subject' => $data['subject'] ?? null, 'body' => $data['body'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('crm_conversations')->where('organisation_id', $context->organisation->getKey())->where('id', $thread->id)->update(['last_message_at' => now(), 'updated_at' => now()]);
            if ($data['kind'] === 'email' && $status === 'queued') {
                DB::table('outbox_events')->insert(['id' => (string) Str::ulid(), 'event_type' => 'crm.message.email-requested.v1', 'aggregate_type' => 'crm_message', 'aggregate_id' => $messageId, 'organisation_id' => $context->organisation->getKey(), 'payload_version' => 1, 'payload' => json_encode(['message_id' => $messageId], JSON_THROW_ON_ERROR), 'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $message = DB::table('crm_messages')->where('organisation_id', $context->organisation->getKey())->where('public_id', $messageId)->first();

        return response()->json(['data' => $this->messageView($message)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function markConversationRead(Request $request, string $organisation, string $conversation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.communications.manage'), 403);
        $thread = DB::table('crm_conversations')->where('organisation_id', $context->organisation->getKey())->where('public_id', $conversation)->first();
        abort_unless($thread !== null, 404);
        DB::table('crm_messages')->where('organisation_id', $context->organisation->getKey())->where('conversation_id', $thread->id)->where('direction', 'inbound')->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['data' => ['read' => true]]);
    }

    private function context(Request $request): TenantContext
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);

        return $context;
    }

    private function customerKey(int $organisationId, string $email): string
    {
        return hash_hmac('sha256', $organisationId.'|'.Str::lower($email), (string) config('app.key'));
    }

    /** @return array<string,mixed> */
    private function messageView(object $message): array
    {
        return ['public_id' => $message->public_id, 'kind' => $message->kind, 'direction' => $message->direction,
            'delivery_status' => $message->delivery_status, 'subject' => $message->subject, 'body' => $message->body,
            'read_at' => $message->read_at, 'sent_at' => $message->sent_at, 'created_at' => $message->created_at];
    }

    /** @return array<string,mixed>|null */
    private function conversationView(int $organisationId, string $publicId): ?array
    {
        $thread = DB::table('crm_conversations as conversations')->leftJoin('quote_requests as requests', function ($join): void {
            $join->on('requests.id', '=', 'conversations.quote_request_id')->on('requests.provider_organisation_id', '=', 'conversations.organisation_id');
        })->leftJoin('quotations', function ($join): void {
            $join->on('quotations.id', '=', 'conversations.quotation_id')->on('quotations.provider_organisation_id', '=', 'conversations.organisation_id');
        })->leftJoin('bookings', function ($join): void {
            $join->on('bookings.id', '=', 'conversations.booking_id')->on('bookings.provider_organisation_id', '=', 'conversations.organisation_id');
        })->where('conversations.organisation_id', $organisationId)->where('conversations.public_id', $publicId)->first(['conversations.public_id', 'conversations.customer_name', 'conversations.customer_email', 'conversations.channel', 'conversations.subject', 'conversations.last_message_at', 'requests.public_id as quote_request_id', 'quotations.public_id as quotation_id', 'bookings.public_id as booking_id']);

        return $thread === null ? null : (array) $thread;
    }

    /** @return array<string,mixed> */
    private function invoiceView(Invoice $invoice, int $paid, array $payments = []): array
    {
        $netPaid = max(0, $paid);
        $status = $netPaid >= $invoice->total_minor ? 'paid' : ($invoice->due_at !== null && $invoice->due_at->isPast() ? 'overdue' : ($netPaid > 0 ? 'partially_paid' : $invoice->status));

        return ['id' => $invoice->public_id, 'invoice_number' => $invoice->invoice_number, 'status' => $status, 'currency' => $invoice->currency,
            'subtotal_minor' => $invoice->subtotal_minor, 'tax_minor' => $invoice->tax_minor, 'total_minor' => $invoice->total_minor,
            'paid_minor' => $netPaid, 'balance_minor' => max(0, $invoice->total_minor - $netPaid), 'issued_at' => $invoice->issued_at, 'due_at' => $invoice->due_at,
            'customer' => $invoice->customer_snapshot, 'booking' => ['id' => $invoice->booking->public_id, 'reference' => $invoice->booking->booking_reference, 'status' => $invoice->booking->status], 'lines' => $invoice->lines, 'payments' => $payments];
    }
}
